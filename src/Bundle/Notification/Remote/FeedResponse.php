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

final readonly class FeedResponse
{
    /**
     * @param list<RemoteNotification> $notifications
     * @param list<string>             $revoked
     */
    public function __construct(
        public int $issuedAt,
        public array $notifications,
        public array $revoked,
        public ?string $latestVersion = null,
        public ?string $latestVersionUrl = null,
    ) {
    }
}
