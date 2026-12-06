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
use SensitiveParameter;
use SolidWorx\Platform\LicensingBundle\Client\Exception\InvalidRequest;
use SolidWorx\Platform\LicensingBundle\Client\Exception\LicensingException;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotFound;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotPaid;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotReady;
use SolidWorx\Platform\LicensingBundle\Client\Exception\ProviderError;
use SolidWorx\Platform\LicensingBundle\Client\LicenseResponse;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\LicensingBundle\Token\Claims;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Component\Routing\RequestContext;
use function array_filter;
use function array_find;
use function array_map;
use function array_search;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function intdiv;
use function min;
use function sprintf;
use function strlen;
use function substr;
use function trim;

/**
 * Talks to the licensing service and keeps the store in step (SPEC.md "Scheduled job and lazy refresh").
 */
final readonly class LicenseRefresher
{
    private const int MAX_KEYS = 100;

    private const int NOT_PAID_TTL = 7 * 86400;

    /**
     * Statuses for which the spec says "remove the key".
     */
    private const array DROPPED = ['invalid', 'wrong_app', 'revoked'];

    /**
     * Statuses under which a restored key is worth keeping.
     */
    private const array ACCEPTED = ['active', 'inactive', 'activation_limit', 'retry_later'];

    public function __construct(
        private LicenseStore $store,
        private LicensingClient $client,
        private TokenVerifier $verifier,
        private ClockInterface $clock,
        private RequestContext $requestContext,
        private string $appName,
        private LoggerInterface $logger = new NullLogger(),
        private ?SubjectResolver $subjects = null,
    ) {
    }

    /**
     * Null when there are no keys or the service is unavailable (the cached token is kept).
     */
    public function verify(float $timeout = 5.0): ?LicenseResponse
    {
        $keys = $this->normalise($this->store->load()->keys);

        if ($keys === []) {
            return null;
        }

        try {
            return $this->send($keys, $keys, $timeout);
        } catch (ProviderError) {
            return null;
        }
    }

    public function hasRoomForKey(): bool
    {
        return count($this->normalise($this->store->load()->keys)) < self::MAX_KEYS;
    }

    public function claim(PendingPurchase $pending): ?LicenseResponse
    {
        try {
            $response = $this->client->claim($pending->sessionId, $pending->claimSecret);
        } catch (NotFound) {
            $this->dropPending($pending);

            return null;
        } catch (NotPaid) {
            if ($this->clock->now()->getTimestamp() - $pending->createdAt > self::NOT_PAID_TTL) {
                $this->dropPending($pending);
            }

            return null;
        } catch (NotReady | ProviderError) {
            return null;
        }

        $new = [];
        foreach ($response->keys as $status) {
            if ($status->key !== null) {
                $new[] = trim($status->key);
            }
        }

        $token = $this->verifiedToken($response);

        // The claim token covers only the purchased keys: it must not replace one that grants the other stored keys.
        $this->store->update(static fn (LicenseState $s): LicenseState => $s
            ->withKeys(array_values(array_unique([...$s->keys, ...$new])))
            ->withToken($s->token ?? $token)
            ->withPending(self::without($s->pending, $pending)));

        // A full verify issues a token over every stored key, the purchased ones included. If it fails, the stored
        // token stays until the next scheduled verify.
        try {
            $this->verify();
        } catch (LicensingException $licensingException) {
            $this->logger->warning('Verifying after claiming a license purchase failed: {message}', [
                'message' => $licensingException->getMessage(),
            ]);
        }

        return $response;
    }

    public function claimAllPending(): void
    {
        foreach ($this->store->load()->pending as $pending) {
            try {
                $this->claim($pending);
            } catch (LicensingException $e) {
                $this->logger->warning('Claiming a pending license purchase failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Restores a purchase from a license key. Throws InvalidRequest (key not stored) if the service rejects it.
     */
    public function addKey(#[SensitiveParameter] string $key): LicenseResponse
    {
        $key = trim($key);
        $existing = $this->normalise($this->store->load()->keys);

        if ($key === '') {
            throw new InvalidRequest('License key is empty.');
        }

        if (! $this->hasRoomForKey()) {
            throw new InvalidRequest(sprintf('At most %d license keys can be stored.', self::MAX_KEYS));
        }

        $keys = $this->normalise([...$existing, $key]);
        $response = $this->send($keys, $existing, 5.0, $key, $this->subjects?->current());
        $status = $response->keys[(int) array_search($key, $keys, strict: true)]->status ?? 'invalid';

        if (! in_array($status, self::ACCEPTED, strict: true)) {
            throw new InvalidRequest(sprintf('License key was not accepted (%s).', $status));
        }

        // Accepted, but the stale-write guard in send() dropped it because the stored keys changed meanwhile.
        if (! in_array($key, $this->normalise($this->store->load()->keys), strict: true)) {
            throw new ProviderError('License keys changed while adding the key; try again.');
        }

        return $response;
    }

    /**
     * Deactivates this install on the key with the given prefix and forgets the key.
     */
    public function removeKey(string $keyPrefix): void
    {
        $key = array_find($this->store->load()->keys, fn ($stored): bool => $this->prefix(trim($stored)) === $keyPrefix);
        if ($key === null) {
            throw new NotFound('No stored license key has that prefix.');
        }

        try {
            $this->client->deactivate(trim($key));
        } catch (NotFound) {
            // Already deactivated on this install.
        }

        // With no keys left nothing can refresh the token, so it must not keep granting until `exp`.
        $this->store->update(static function (LicenseState $s) use ($key): LicenseState {
            $s = $s->withKeys(array_values(array_filter($s->keys, static fn (string $k): bool => $k !== $key)));

            return $s->keys === [] ? $s->withToken(token: null) : $s;
        });

        try {
            $this->verify();
        } catch (LicensingException $licensingException) {
            // The key is gone either way; the next scheduled run refreshes the token.
            $this->logger->warning('Verifying after removing a license key failed: {message}', [
                'message' => $licensingException->getMessage(),
            ]);
        }
    }

    /**
     * Sends `$keys` to verify, stores the token, drops rejected keys and (if accepted) stores `$newKey`.
     *
     * The write is skipped when the stored keys no longer match `$basis` (they changed while the request was in
     * flight, e.g. a key was removed): the response describes a key set that no longer exists.
     *
     * @param list<string> $keys  normalised, as sent
     * @param list<string> $basis normalised stored keys the request was built from
     */
    private function send(#[SensitiveParameter] array $keys, array $basis, float $timeout, #[SensitiveParameter] ?string $newKey = null, ?string $subject = null): LicenseResponse
    {
        $response = $this->client->verify($keys, $this->name(), $timeout, $subject);

        // keys[] follows the order of the keys sent.
        $drop = [];
        $addNew = false;
        foreach ($response->keys as $i => $status) {
            if (! isset($keys[$i])) {
                continue;
            }

            if (in_array($status->status, self::DROPPED, strict: true)) {
                $drop[] = $keys[$i];
            }

            if ($keys[$i] === $newKey && in_array($status->status, self::ACCEPTED, strict: true)) {
                $addNew = true;
            }
        }

        $token = $this->verifiedToken($response);

        $this->store->update(function (LicenseState $s) use ($basis, $token, $drop, $addNew, $newKey): LicenseState {
            if ($this->normalise($s->keys) !== $basis) {
                $this->logger->info('License keys changed during verification; discarding the stale result.');

                return $s;
            }

            $keys = array_values(array_filter($s->keys, static fn (string $k): bool => ! in_array(trim($k), $drop, strict: true)));

            if ($addNew && ! in_array($newKey, $keys, strict: true)) {
                $keys[] = (string) $newKey;
            }

            // Every key was rejected: nothing can refresh the stored token, so it must not keep granting until `exp`.
            if ($keys === []) {
                return $s->withKeys([])->withToken($token);
            }

            return $s->withKeys($keys)->withToken($token ?? $s->token);
        });

        return $response;
    }

    /**
     * The response's token if it verifies, else null: a token this install cannot verify (unknown kid, rotated key,
     * other install) must not replace one that still grants.
     */
    private function verifiedToken(LicenseResponse $response): ?string
    {
        if ($this->verifier->verify($response->token) instanceof Claims) {
            return $response->token;
        }

        $this->logger->warning('The licensing service returned a token that does not verify; keeping the stored one.');

        return null;
    }

    /**
     * Trimmed, non-blank, unique, at most 100 (the spec's limit).
     *
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private function normalise(#[SensitiveParameter] array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map(trim(...), $keys), static fn (string $k): bool => $k !== '')));

        if (count($keys) > self::MAX_KEYS) {
            $this->logger->warning('{count} license keys are stored; only the first {max} are verified.', [
                'count' => count($keys),
                'max' => self::MAX_KEYS,
            ]);

            $keys = array_slice($keys, 0, self::MAX_KEYS);
        }

        return $keys;
    }

    private function name(): string
    {
        $host = $this->requestContext->getHost();

        return $host === '' ? $this->appName : sprintf('%s (%s)', $this->appName, $host);
    }

    /**
     * SPEC.md `key_prefix`: the first min(8, len/3) characters.
     */
    private function prefix(#[SensitiveParameter] string $key): string
    {
        return substr($key, 0, min(8, intdiv(strlen($key), 3)));
    }

    /**
     * @param list<PendingPurchase> $pending
     *
     * @return list<PendingPurchase>
     */
    private static function without(array $pending, PendingPurchase $drop): array
    {
        return array_values(array_filter($pending, static fn (PendingPurchase $p): bool => $p->sessionId !== $drop->sessionId));
    }

    private function dropPending(PendingPurchase $pending): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending(self::without($s->pending, $pending)));
    }
}
