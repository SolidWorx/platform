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

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'platform_notification_dismissal')]
class Dismissal
{
    #[ORM\Column(name: 'dismissed_at', type: Types::DATETIME_IMMUTABLE)]
    private readonly DateTimeImmutable $dismissedAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Notification::class)]
        #[ORM\JoinColumn(name: 'notification_id', nullable: false, onDelete: 'CASCADE')]
        private readonly Notification $notification,
        #[ORM\Id]
        #[ORM\Column(name: 'user_id', type: UlidType::NAME)]
        private readonly Ulid $userId,
        ?DateTimeImmutable $dismissedAt = null,
    ) {
        $this->dismissedAt = $dismissedAt ?? CarbonImmutable::now();
    }

    public function getNotification(): Notification
    {
        return $this->notification;
    }

    public function getUserId(): Ulid
    {
        return $this->userId;
    }

    public function getDismissedAt(): DateTimeImmutable
    {
        return $this->dismissedAt;
    }
}
