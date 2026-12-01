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

namespace SolidWorx\Platform\Tests\Bundle\Licensing;

use function base64_encode;
use function json_encode;
use function rtrim;
use function sodium_crypto_sign_detached;
use function sodium_crypto_sign_keypair;
use function sodium_crypto_sign_publickey;
use function sodium_crypto_sign_secretkey;
use function strtr;

/**
 * Signs entitlement tokens the way the licensing service does, for tests.
 */
final readonly class TokenFactory
{
    private string $secretKey;

    private string $publicKey;

    public function __construct()
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->publicKey = sodium_crypto_sign_publickey($pair);
    }

    /**
     * @return array<string, string> kid => base64 public key, as the verifier expects
     */
    public function publicKeys(string $kid = 'test'): array
    {
        return [
            $kid => base64_encode($this->publicKey),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function sign(array $payload, string $kid = 'test'): string
    {
        $signed = 'v1.' . $kid . '.' . self::b64(json_encode($payload, JSON_THROW_ON_ERROR));

        return $signed . '.' . self::b64(sodium_crypto_sign_detached($signed, $this->secretKey));
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
