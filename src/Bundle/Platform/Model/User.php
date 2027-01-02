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

namespace SolidWorx\Platform\PlatformBundle\Model;

use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use EmailChecker\Constraints as EmailCheckerAssert;
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Security\TwoFactor\Traits\UserTwoFactor;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function array_search;
use function array_unique;
use function array_values;
use function hash;
use function in_array;
use function mb_strtolower;
use function strcasecmp;
use function strtoupper;

// #[UniqueEntity(fields: ['email'], message: 'This email is already in use. Do you want to log in instead?')]
#[ORM\MappedSuperclass()]
abstract class User implements UserInterface, UserPreferencesAwareInterface, PendingEmailAwareInterface
{
    use UserTwoFactor;

    #[ORM\Column(type: UlidType::NAME, unique: true)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    protected Ulid $id;

    #[ORM\Column(name: 'first_name', type: Types::STRING, length: 45, nullable: true)]
    #[Assert\NotBlank()]
    protected ?string $firstName = null;

    #[ORM\Column(name: 'last_name', type: Types::STRING, length: 45, nullable: true)]
    #[Assert\NotBlank()]
    protected ?string $lastName = null;

    #[ORM\Column(name: 'mobile', type: Types::STRING, nullable: true)]
    protected ?string $mobile = null;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180, unique: true)]
    #[Assert\NotBlank()]
    #[Assert\Email(
        message: 'solidworx_platform.email.invalid',
        mode: Assert\Email::VALIDATION_MODE_STRICT,
    )]
    #[EmailCheckerAssert\NotThrowawayEmail(message: 'solidworx_platform.email.disposable')]
    protected string $email = '';

    #[ORM\Column(name: 'pending_email', type: Types::STRING, length: 180, nullable: true)]
    protected ?string $pendingEmail = null;

    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN)]
    protected bool $enabled = false;

    #[ORM\Column(name: 'verified', type: Types::BOOLEAN)]
    protected bool $verified = false;

    #[ORM\Column(name: 'password', type: Types::STRING)]
    protected string $password = '';

    #[ORM\Column(name: 'last_login', type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?DateTimeInterface $lastLogin = null;

    /**
     * @var string[]
     */
    #[ORM\Column(name: 'roles', type: Types::JSON)]
    protected array $roles = [];

    #[ORM\Column(name: 'google_id', type: Types::STRING, length: 255, unique: true, nullable: true)]
    protected ?string $googleId = null;

    /**
     * An IANA timezone identifier, or null to follow the tenant and application default.
     */
    #[ORM\Column(name: 'timezone', type: Types::STRING, length: 64, nullable: true)]
    protected ?string $timezone = null;

    #[ORM\Column(name: 'locale', type: Types::STRING, length: 16, nullable: true)]
    protected ?string $locale = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'preferences', type: Types::JSON, nullable: true)]
    protected ?array $preferences = null;

    /**
     * Counts up to end every session and remembered sign-in made before, see {@see self::endSessions()}.
     */
    #[ORM\Column(name: 'session_version', type: Types::INTEGER, options: [
        'default' => 0,
    ])]
    protected int $sessionVersion = 0;

    public function __construct()
    {
        $this->id = new Ulid();
    }

    /**
     * What ends up in the session, and in a queued email about the user. Neither needs the secrets.
     *
     * Symfony compares this hash of the password to notice that it changed.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $copy = clone $this;
        $copy->password = hash('crc32c', $this->password);
        $copy->clearTwoFactorSecrets();

        /** @var array<string, mixed> $properties */
        $properties = (array) $copy;

        return $properties;
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->email;
    }

    public function getMobile(): ?string
    {
        return $this->mobile;
    }

    /**
     * The column is nullable, and an optional form field submits `null` when it is cleared, so
     * the setter has to accept it.
     */
    public function setMobile(?string $mobile): static
    {
        $this->mobile = $mobile;

        return $this;
    }

    public function addRole(string $role): static
    {
        $role = strtoupper($role);
        if ($role === 'ROLE_USER') {
            return $this;
        }

        if (! in_array($role, $this->roles, strict: true)) {
            $this->roles[] = $role;
        }

        return $this;
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        if ($this->email === '') {
            throw new LogicException('Cannot resolve the user identifier because the email is not set.');
        }

        return $this->email;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    #[Override]
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function getLastLogin(): ?DateTimeInterface
    {
        return $this->lastLogin;
    }

    #[Override]
    public function getRoles(): array
    {
        $roles = $this->roles;

        // we need to make sure to have at least one role
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function hasRole(string $role): bool
    {
        return in_array(strtoupper($role), $this->getRoles(), strict: true);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function removeRole(string $role): static
    {
        if (false !== $key = array_search(strtoupper($role), $this->roles, strict: true)) {
            unset($this->roles[$key]);
            $this->roles = array_values($this->roles);
        }

        return $this;
    }

    /**
     * A new address has not been proven to belong to the user, so it is no longer verified.
     *
     * Stored in lower case, so that two accounts cannot differ only in the capitals of their address.
     */
    public function setEmail(string $email): static
    {
        if ($this->email !== '' && strcasecmp($this->email, $email) !== 0) {
            $this->verified = false;
        }

        $this->email = mb_strtolower($email);

        return $this;
    }

    #[Override]
    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    #[Override]
    public function setPendingEmail(?string $email): static
    {
        $this->pendingEmail = $email === null ? null : mb_strtolower($email);

        return $this;
    }

    public function getSessionVersion(): int
    {
        return $this->sessionVersion;
    }

    /**
     * Ends every session, remembered sign-in and trusted device. The session of the current request
     * goes on, because it holds this object.
     */
    public function endSessions(): static
    {
        ++$this->sessionVersion;
        $this->forgetTrustedDevices();

        return $this;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function setVerified(bool $verified): static
    {
        $this->verified = $verified;

        return $this;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function setLastLogin(?DateTimeInterface $time = null): static
    {
        $this->lastLogin = $time;

        return $this;
    }

    /**
     * @param string[] $roles
     */
    public function setRoles(array $roles): static
    {
        \Webmozart\Assert\Assert::allString($roles);
        $this->roles = [];

        foreach ($roles as $role) {
            $this->addRole($role);
        }

        return $this;
    }

    public function getGoogleId(): ?string
    {
        return $this->googleId;
    }

    public function setGoogleId(?string $googleId): static
    {
        $this->googleId = $googleId;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    #[Override]
    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    #[Override]
    public function setTimezone(?string $timezone): static
    {
        $this->timezone = $timezone === '' ? null : $timezone;

        return $this;
    }

    #[Override]
    public function getLocale(): ?string
    {
        return $this->locale;
    }

    #[Override]
    public function setLocale(?string $locale): static
    {
        $this->locale = $locale === '' ? null : $locale;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getPreferences(): array
    {
        return $this->preferences ?? [];
    }

    /**
     * @param array<string, mixed> $preferences
     */
    #[Override]
    public function setPreferences(array $preferences): static
    {
        $this->preferences = $preferences === [] ? null : $preferences;

        return $this;
    }
}
