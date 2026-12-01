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

namespace SolidWorx\Platform\LicensingBundle\Token;

use Psr\Clock\ClockInterface;
use ReflectionFunction;
use Throwable;

/**
 * Verifies `v1.<kid>.<payload>.<signature>` Ed25519 entitlement tokens (not JWTs).
 */
final readonly class TokenVerifier
{
    /**
     * @param array<string, string> $publicKeys kid => standard base64 public key
     */
    public function __construct(
        private array $publicKeys,
        private string $appId,
        private string $installId,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Returns null on any failure; never throws.
     */
    public function verify(string $token): ?Claims
    {
        // The native verifier (when the host's PHP build provides one) does the signature + install checks.
        $payload = $this->hasNativeVerifier() ? $this->verifyNatively($token) : $this->verifySignature($token);

        if (! is_array($payload)) {
            return null;
        }

        $ent = $payload['ent'] ?? null;

        if (
            ($payload['app'] ?? null) !== $this->appId
            || ($payload['ins'] ?? null) !== $this->installId
            || ! is_int($payload['iat'] ?? null)
            || ! is_int($payload['rfa'] ?? null)
            || ! is_int($payload['exp'] ?? null)
            || $this->clock->now()->getTimestamp() >= $payload['exp']
            || ! is_array($ent)
        ) {
            return null;
        }

        $entitlements = [];
        foreach ($ent as $name => $grant) {
            $until = is_array($grant) ? ($grant['until'] ?? null) : false;
            if ($until !== null && ! is_int($until)) {
                return null;
            }

            $entitlements[(string) $name] = $until;
        }

        return new Claims($payload['iat'], $payload['rfa'], $payload['exp'], $entitlements);
    }

    /**
     * Only an extension function counts: a userland one of the same name (e.g. from auto_prepend_file) would
     * accept any token.
     */
    private function hasNativeVerifier(): bool
    {
        return function_exists('solidworx_license_verify')
            && new ReflectionFunction('solidworx_license_verify')->isInternal();
    }

    private function verifyNatively(string $token): mixed
    {
        try {
            return solidworx_license_verify($token, $this->installId);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<mixed>|null
     */
    private function verifySignature(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 4 || $parts[0] !== 'v1' || ! isset($this->publicKeys[$parts[1]])) {
            return null;
        }

        $sig = $this->decode($parts[3]);
        $pub = base64_decode($this->publicKeys[$parts[1]], strict: true);
        if (
            $sig === null
            || $pub === false
            || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ! sodium_crypto_sign_verify_detached($sig, "{$parts[0]}.{$parts[1]}.{$parts[2]}", $pub)
        ) {
            return null;
        }

        $json = $this->decode($parts[2]);
        $claims = $json === null ? null : json_decode($json, associative: true);

        return is_array($claims) ? $claims : null;
    }

    private function decode(string $b64url): ?string
    {
        $decoded = base64_decode(strtr($b64url, '-_', '+/'), strict: true);

        return $decoded === false ? null : $decoded;
    }
}
