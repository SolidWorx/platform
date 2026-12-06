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
     * Filled in once the notification service key pair exists; until then remote payloads cannot verify.
     *
     * @var array<string, string> kid => base64 public key
     */
    public const array LIVE = [];
}
