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

namespace SolidWorx\Platform\NotificationBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'platform_notification_sync_state')]
class SyncState
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 32)]
        private readonly string $id = 'remote',
        #[ORM\Column(name: 'last_issued_at', type: Types::INTEGER, nullable: true)]
        private ?int $lastIssuedAt = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLastIssuedAt(): ?int
    {
        return $this->lastIssuedAt;
    }

    public function setLastIssuedAt(?int $lastIssuedAt): void
    {
        $this->lastIssuedAt = $lastIssuedAt;
    }
}
