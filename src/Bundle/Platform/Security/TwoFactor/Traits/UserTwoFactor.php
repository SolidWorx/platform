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

namespace SolidWorx\Platform\PlatformBundle\Security\TwoFactor\Traits;

use const PASSWORD_BCRYPT;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use SensitiveParameter;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;
use function array_find_key;
use function array_map;
use function array_values;
use function hash_equals;
use function password_hash;
use function password_verify;
use function str_starts_with;

trait UserTwoFactor
{
    // Encrypted when symfony/doctrine-orm-key-management is installed, see the Encrypted Columns docs.
    #[ORM\Column(name: 'totp_secret', type: Types::STRING, length: 64, nullable: true)]
    #[Encrypted]
    private ?string $totpSecret = null;

    #[ORM\Column(name: 'auth_code', type: Types::STRING, length: 45, nullable: true)]
    #[Encrypted]
    private ?string $authCode = null;

    #[ORM\Column(name: 'email_auth_enabled', type: Types::BOOLEAN, nullable: true)]
    private ?bool $emailAuthEnabled = false;

    #[ORM\Column(name: 'trusted_version', type: Types::INTEGER, options: [
        'default' => 0,
    ])]
    private int $trustedVersion = 0;

    /**
     * Hashed, see {@see self::setBackUpCodes()}.
     *
     * @var list<string>|null
     */
    #[ORM\Column(name: 'backup_codes', type: Types::JSON, nullable: true)]
    private ?array $backupCodes = [];

    public function isTotpAuthenticationEnabled(): bool
    {
        return (bool) $this->totpSecret;
    }

    public function setTotpSecret(string $totpSecret): self
    {
        $this->totpSecret = $totpSecret;

        return $this;
    }

    public function getTotpAuthenticationUsername(): string
    {
        // @TODO: email property should not be hard-coded
        if ($this->email === '') {
            throw new LogicException('Cannot resolve the TOTP authentication username because the email is not set.');
        }

        return $this->email;
    }

    public function getTotpAuthenticationConfiguration(): TotpConfigurationInterface | null
    {
        // Google and Microsoft Authenticator ignore the period in the QR code and always use 30 seconds
        $period = 30;
        $digits = 6;

        return $this->totpSecret !== null ? new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, $period, $digits) : null;
    }

    public function isEmailAuthEnabled(): bool
    {
        return $this->emailAuthEnabled === true;
    }

    public function getEmailAuthRecipient(): string
    {
        // @TODO: email property should not be hard-coded
        if ($this->email === '') {
            throw new LogicException('Cannot resolve the email authentication recipient because the email is not set.');
        }

        return $this->email;
    }

    public function getEmailAuthCode(): string | null
    {
        if ($this->authCode === null) {
            throw new LogicException('The email authentication code was not set');
        }

        return $this->authCode;
    }

    public function setEmailAuthCode(string $authCode): void
    {
        $this->authCode = $authCode;
    }

    public function is2FaEnabled(): bool
    {
        if ($this->isTotpAuthenticationEnabled()) {
            return true;
        }

        return $this->isEmailAuthEnabled();
    }

    public function getTrustedTokenVersion(): int
    {
        return $this->trustedVersion;
    }

    public function isBackupCode(string $code): bool
    {
        return $this->findBackupCode($code) !== null;
    }

    public function invalidateBackupCode(string $code): void
    {
        $codes = $this->backupCodes ?? [];
        $key = $this->findBackupCode($code);

        if ($key !== null) {
            unset($codes[$key]);
            $this->backupCodes = array_values($codes);
        }
    }

    /**
     * Only a hash of each code is kept, so show the codes to the user before they are gone.
     *
     * @param list<string> $backUpCodes the codes as the user enters them
     */
    public function setBackUpCodes(#[SensitiveParameter] array $backUpCodes): self
    {
        // The codes are random, so a low cost is enough to make guessing one from its hash hopeless.
        $this->backupCodes = array_map(static fn (string $code): string => password_hash($code, PASSWORD_BCRYPT, [
            'cost' => 8,
        ]), $backUpCodes);

        return $this;
    }

    /**
     * The hashes of the codes that are left: good for counting them, not for showing them.
     *
     * @return list<string>
     */
    public function getBackupCodes(): array
    {
        return $this->backupCodes ?? [];
    }

    public function enableEmailAuth(bool $enabled): self
    {
        $this->emailAuthEnabled = $enabled;

        return $this;
    }

    public function getPreferredTwoFactorProvider(): string | null
    {
        return 'totp';
    }

    /**
     * Every trusted device asks for the second step again.
     */
    public function forgetTrustedDevices(): void
    {
        ++$this->trustedVersion;
    }

    private function clearTwoFactorSecrets(): void
    {
        $this->totpSecret = null;
        $this->authCode = null;
        $this->backupCodes = [];
    }

    private function findBackupCode(#[SensitiveParameter] string $code): ?int
    {
        // Codes made before they were hashed are stored as they are.
        return array_find_key($this->backupCodes ?? [], static fn (string $stored): bool => str_starts_with($stored, '$2y$')
            ? password_verify($code, $stored)
            : hash_equals($stored, $code));
    }
}
