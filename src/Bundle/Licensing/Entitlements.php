<?php

declare(strict_types=1);

/*
 * This file is part of SolidWorx Platform project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidWorx\Platform\LicensingBundle;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\LicensingBundle\Client\LicenseResponse;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\LicensingBundle\Token\Claims;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Answers "is this entitlement granted?" from the cached token, refreshing it lazily once `rfa` passes.
 */
final class Entitlements implements ResetInterface
{
    private const string BACKOFF = 'solidworx_licensing_backoff';

    private const int BACKOFF_TTL = 900;

    private const float LAZY_TIMEOUT = 3.0;

    private bool $resolved = false;

    private ?Claims $claims = null;

    public function __construct(
        private readonly LicenseStore $store,
        private readonly LicenseRefresher $refresher,
        private readonly TokenVerifier $verifier,
        private readonly ClockInterface $clock,
        private readonly CacheInterface $cacheApp,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Never throws: on any failure the cached token decides.
     */
    public function has(string $entitlement): bool
    {
        try {
            return $this->claims()?->grants($entitlement, $this->clock->now()->getTimestamp()) ?? false;
        } catch (Throwable $throwable) {
            $this->fail($throwable);

            return false;
        }
    }

    /**
     * Whether a subject-scoped product (`<entitlement>@<subject>` in the token) is owned for this subject.
     */
    public function hasFor(string $entitlement, string $subject): bool
    {
        return $subject !== '' && $this->has($entitlement . '@' . $subject);
    }

    /**
     * Live key statuses for the billing screen (response is null when there are no keys or the service is down).
     *
     * @return array{response: ?LicenseResponse, pending: list<PendingPurchase>}
     */
    public function status(): array
    {
        $response = null;

        // No keys: nothing to ask, and nothing failed (backing off here would hide a key restored next).
        if ($this->store->load()->keys !== [] && ! $this->backingOff()) {
            try {
                $response = $this->refresher->verify();
            } catch (Throwable $throwable) {
                $this->fail($throwable);
            }

            if (! $response instanceof LicenseResponse) {
                $this->backOff();
            }
        }

        // The token may have changed; decide again on the next has().
        $this->reset();

        return [
            'response' => $response,
            'pending' => $this->store->load()->pending,
        ];
    }

    public function reset(): void
    {
        $this->resolved = false;
        $this->claims = null;
    }

    private function claims(): ?Claims
    {
        if ($this->resolved) {
            return $this->claims;
        }

        $this->resolved = true;

        try {
            $state = $this->store->load();
            $this->claims = $state->token === null ? null : $this->verifier->verify($state->token);

            // No keys: nothing to refresh with, and no failure to back off from.
            if (
                $state->keys !== []
                && (! $this->claims instanceof Claims || $this->claims->needsRefresh($this->clock->now()->getTimestamp()))
                && ! $this->backingOff()
            ) {
                $this->refresh();
            }
        } catch (Throwable $throwable) {
            $this->fail($throwable);
        }

        return $this->claims;
    }

    private function refresh(): void
    {
        try {
            $response = $this->refresher->verify(self::LAZY_TIMEOUT);
        } catch (Throwable $throwable) {
            $this->fail($throwable);
            $response = null;
        }

        $claims = $response instanceof LicenseResponse ? $this->verifier->verify($response->token) : null;

        // Unreachable, or a token this install cannot verify: either way, do not ask again on every request.
        if (! $claims instanceof Claims) {
            $this->backOff();

            return;
        }

        $this->claims = $claims;
    }

    private function backOff(): void
    {
        $this->cacheApp->get(self::BACKOFF, static function (ItemInterface $item): bool {
            $item->expiresAfter(self::BACKOFF_TTL);

            return true;
        });
    }

    private function backingOff(): bool
    {
        return $this->cacheApp->get(self::BACKOFF, static function (ItemInterface $item, bool &$save): bool {
            $save = false;

            return false;
        });
    }

    private function fail(Throwable $e): void
    {
        // Exception messages from this bundle carry no keys, tokens or secrets.
        $this->logger->warning('Licensing check failed: {class}: {message}', [
            'class' => $e::class,
            'message' => $e->getMessage(),
        ]);
    }
}
