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

namespace SolidWorx\Platform\LicensingBundle\Store;

use const JSON_THROW_ON_ERROR;
use Closure;
use JsonException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SensitiveParameter;
use Symfony\Bundle\FrameworkBundle\Secrets\AbstractVault;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Service\ResetInterface;
use function array_filter;
use function array_is_list;
use function array_map;
use function basename;
use function function_exists;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function md5;
use function opcache_invalidate;
use function rtrim;
use function substr;

/**
 * Keeps license keys, the entitlement token and pending purchases in the secrets vault.
 *
 * Reads go straight to the vault (not `%env()%`) so a long-lived worker sees runtime writes;
 * the per-request memo is cleared on `kernel.reset`.
 */
final class LicenseStore implements ResetInterface
{
    private const string KEYS = 'SOLIDWORX_LICENSING_KEYS';

    private const string TOKEN = 'SOLIDWORX_LICENSING_TOKEN';

    private const string PENDING = 'SOLIDWORX_LICENSING_PENDING';

    private ?LicenseState $state = null;

    private readonly Closure $invalidate;

    /**
     * @param (Closure(string): void)|null $invalidate drops a vault file from the opcode cache
     */
    public function __construct(
        private readonly AbstractVault $vault,
        private readonly LockFactory $lockFactory,
        private readonly string $vaultDirectory,
        private readonly LoggerInterface $logger = new NullLogger(),
        ?Closure $invalidate = null,
    ) {
        $this->invalidate = $invalidate ?? static function (string $file): void {
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($file, force: true);
            }
        };
    }

    public function load(): LicenseState
    {
        return $this->state ??= $this->read();
    }

    /**
     * @param callable(LicenseState): LicenseState $fn
     */
    public function update(callable $fn): LicenseState
    {
        $lock = $this->lockFactory->createLock('solidworx_licensing_store');
        $lock->acquire(blocking: true);

        try {
            $fresh = $this->read();
            $current = $this->encode($fresh);
            $state = $fn($fresh);
            $next = $this->encode($state);

            $changed = [];
            foreach ($next as $name => $value) {
                if ($value === $current[$name]) {
                    continue;
                }

                if ($changed === []) {
                    $this->vault->generateKeys();
                }

                $value === null ? $this->vault->remove($name) : $this->vault->seal($name, $value);
                $changed[] = $name;
            }

            if ($changed !== []) {
                foreach ([...array_map($this->secretFile(...), $changed), $this->secretFile('list')] as $file) {
                    ($this->invalidate)($file);
                }
            }

            return $this->state = $state;
        } finally {
            $lock->release();
        }
    }

    public function reset(): void
    {
        $this->state = null;
    }

    private function read(): LicenseState
    {
        return $this->decode([
            self::KEYS => $this->vault->reveal(self::KEYS),
            self::TOKEN => $this->vault->reveal(self::TOKEN),
            self::PENDING => $this->vault->reveal(self::PENDING),
        ]);
    }

    /**
     * @param array<string, ?string> $raw
     */
    private function decode(#[SensitiveParameter] array $raw): LicenseState
    {
        $keys = $this->json(self::KEYS, $raw[self::KEYS]);
        if (! array_is_list($keys) || array_filter($keys, is_string(...)) !== $keys) {
            $keys = $this->corrupt(self::KEYS);
        }

        $pending = [];
        $items = $this->json(self::PENDING, $raw[self::PENDING]);
        foreach (array_is_list($items) ? $items : $this->corrupt(self::PENDING) as $item) {
            if (! is_array($item) || ! is_string($item['sessionId'] ?? null) || ! is_string($item['claimSecret'] ?? null) || ! is_string($item['entitlement'] ?? null) || ! is_int($item['createdAt'] ?? null)) {
                $pending = $this->corrupt(self::PENDING);
                break;
            }

            // Absent in entries written before these fields existed.
            $subject = $item['subject'] ?? null;
            $returnTo = $item['returnTo'] ?? null;
            if (($subject !== null && ! is_string($subject)) || ($returnTo !== null && ! is_string($returnTo))) {
                $pending = $this->corrupt(self::PENDING);
                break;
            }

            $pending[] = new PendingPurchase($item['sessionId'], $item['claimSecret'], $item['entitlement'], $item['createdAt'], $subject, $returnTo);
        }

        $token = $raw[self::TOKEN];

        return new LicenseState($keys, $token === '' ? null : $token, $pending);
    }

    /**
     * @return array<string, ?string>
     */
    private function encode(#[SensitiveParameter] LicenseState $state): array
    {
        return [
            self::KEYS => json_encode($state->keys, JSON_THROW_ON_ERROR),
            self::TOKEN => $state->token,
            self::PENDING => json_encode(array_map(static fn (PendingPurchase $p): array => [
                'sessionId' => $p->sessionId,
                'claimSecret' => $p->claimSecret,
                'entitlement' => $p->entitlement,
                'createdAt' => $p->createdAt,
                'subject' => $p->subject,
                'returnTo' => $p->returnTo,
            ], $state->pending), JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function json(string $name, #[SensitiveParameter] ?string $value): array
    {
        if ($value === null) {
            return [];
        }

        try {
            $data = json_decode($value, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->corrupt($name);
        }

        return is_array($data) ? $data : $this->corrupt($name);
    }

    /**
     * @return array{}
     */
    private function corrupt(string $name): array
    {
        // Only the secret's name: its value holds license keys and claim secrets.
        $this->logger->warning('Licensing vault secret "{name}" is unreadable; treating it as empty.', [
            'name' => $name,
        ]);

        return [];
    }

    /**
     * Mirrors SodiumVault's layout: `<dir>/<basename>.<NAME>.<md5(NAME)[0:6]>.php`, and `<dir>/<basename>.list.php`.
     */
    private function secretFile(string $name): string
    {
        $prefix = rtrim($this->vaultDirectory, '/') . '/' . basename($this->vaultDirectory) . '.';

        return $prefix . ($name === 'list' ? 'list' : $name . '.' . substr(md5($name), 0, 6)) . '.php';
    }
}
