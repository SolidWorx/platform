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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\Type;

use Closure;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\StringType;
use LogicException;
use Override;
use SensitiveParameter;
use SodiumException;
use function base64_decode;
use function base64_encode;
use function bin2hex;
use function hash_hkdf;
use function is_string;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_open;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * A short secret the application has to read back, such as an authenticator key: encrypted in the
 * database, so a copy of the database alone is not enough to use it.
 *
 * The key comes from `platform.security.two_factor.encryption_key` (the application secret by
 * default). Values stored before this type was used are not encrypted, and are still read.
 *
 * A value the key cannot open comes back as random text. The column is then still filled, so a second
 * sign-in step stays on, but nothing anyone enters can match it.
 */
final class EncryptedStringType extends StringType
{
    public const string NAME = 'solidworx_encrypted_string';

    private const string PREFIX = 'enc:v1:';

    /**
     * @var (Closure(): string)|null
     */
    private static ?Closure $key = null;

    /**
     * Doctrine builds types itself, so the key cannot be injected. It is a closure because the secret may
     * be missing while the cache is built.
     *
     * @param Closure(): string $key
     */
    public static function setKey(Closure $key): void
    {
        self::$key = $key;
    }

    #[Override]
    public function convertToDatabaseValue(#[SensitiveParameter] mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (! is_string($value)) {
            throw InvalidType::new($value, self::class, ['null', 'string']);
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, self::key()));
    }

    #[Override]
    public function convertToPHPValue(#[SensitiveParameter] mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw InvalidType::new($value, self::class, ['null', 'string']);
        }

        if (! str_starts_with($value, self::PREFIX)) {
            return $value;
        }

        $data = (string) base64_decode(substr($value, strlen(self::PREFIX)), strict: true);

        try {
            $plain = sodium_crypto_secretbox_open(
                substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                self::key(),
            );
        } catch (SodiumException) {
            $plain = false;
        }

        return $plain === false ? bin2hex(random_bytes(16)) : $plain;
    }

    private static function key(): string
    {
        $secret = self::$key instanceof Closure ? (self::$key)() : '';

        if ($secret === '') {
            throw new LogicException('Two-factor secrets cannot be encrypted without a key. Set "framework.secret" or "platform.security.two_factor.encryption_key".');
        }

        return hash_hkdf('sha256', $secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'solidworx-platform-two-factor');
    }
}
