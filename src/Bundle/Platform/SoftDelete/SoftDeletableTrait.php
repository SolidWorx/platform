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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;

/**
 * Provides the `deleted_at` and `deleted_by` columns and the accessors for {@see SoftDeletableInterface}.
 *
 * `deleted_at` is a nullable immutable datetime (stored in UTC unless `platform.doctrine.types.enable_utc_date`
 * is off) and `deleted_by` a nullable reference to the user, cleared if that user is deleted. Gedmo's blameable listener fills
 * `deleted_by` when `deleted_at` changes. Both are
 * plain nullable columns, so the mapping is the same on PostgreSQL, MySQL, MariaDB and SQLite.
 */
trait SoftDeletableTrait
{
    #[ORM\Column(name: 'deleted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    #[Gedmo\Blameable(on: 'change', field: 'deletedAt')]
    #[ORM\ManyToOne(targetEntity: UserInterface::class)]
    #[ORM\JoinColumn(name: 'deleted_by', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?UserInterface $deletedBy = null;

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function getDeletedBy(): ?UserInterface
    {
        return $this->deletedBy;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt instanceof DateTimeImmutable;
    }

    public function markDeleted(DateTimeImmutable $at): void
    {
        $this->deletedAt = $at;
    }

    public function markRestored(): void
    {
        $this->deletedAt = null;
        $this->deletedBy = null;
    }
}
