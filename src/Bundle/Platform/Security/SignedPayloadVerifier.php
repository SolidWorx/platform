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

namespace SolidWorx\Platform\PlatformBundle\Security;

/**
 * Verifies `v1.<kid>.<b64url payload>.<b64url Ed25519 signature>` tokens (not JWTs).
 */
final readonly class SignedPayloadVerifier
{
    /**
     * @param array<string, string> $publicKeys kid => standard base64 public key
     */
    public function __construct(
        private array $publicKeys,
    ) {
    }

    /**
     * Returns the decoded payload, or null on any failure; never throws.
     *
     * @return array<mixed>|null
     */
    public function verify(string $token): ?array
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
