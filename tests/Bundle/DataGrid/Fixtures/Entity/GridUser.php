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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user that stores preferences, the way the platform's mapped user does.
 */
#[ORM\Entity]
class GridUser implements UserInterface, UserPreferencesAwareInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $preferences = null;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[ORM\Column(unique: true)]
        private string $username,
        #[ORM\Column(type: Types::JSON)]
        private array $roles = ['ROLE_USER'],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    #[Override]
    public function getRoles(): array
    {
        return $this->roles;
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        return $this->username !== '' ? $this->username : 'anonymous';
    }

    #[Override]
    public function getTimezone(): ?string
    {
        return null;
    }

    #[Override]
    public function setTimezone(?string $timezone): static
    {
        return $this;
    }

    #[Override]
    public function getLocale(): ?string
    {
        return null;
    }

    #[Override]
    public function setLocale(?string $locale): static
    {
        return $this;
    }

    #[Override]
    public function getPreferences(): array
    {
        return $this->preferences ?? [];
    }

    #[Override]
    public function setPreferences(array $preferences): static
    {
        $this->preferences = $preferences === [] ? null : $preferences;

        return $this;
    }
}
