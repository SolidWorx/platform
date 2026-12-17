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

final class PublicKeys
{
    /**
     * The notification service's signing keys. Keep a retired key here until no feed response can still carry it.
     *
     * @var array<string, string> kid => base64 public key
     */
    public const array LIVE = [
        'n20261217' => 'JagkIXG6uwwis5nj9qjbZnXjcwh//7hNSE1erWOZ/WA=',
    ];
}
