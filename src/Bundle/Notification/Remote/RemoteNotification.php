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

namespace SolidWorx\Platform\NotificationBundle\Remote;

use DateTimeImmutable;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use Symfony\Component\Uid\Ulid;

final readonly class RemoteNotification
{
    /**
     * @param list<Ulid> $tenantIds empty for an install-wide notification
     */
    public function __construct(
        public string $id,
        public Level $level,
        public Audience $audience,
        public array $tenantIds,
        public ?string $kind,
        public string $title,
        public string $body,
        public DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $expiresAt,
    ) {
    }
}
