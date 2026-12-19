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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Fixtures;

use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\Uid\Ulid;

/**
 * A platform user with a fixed id, so the session can serialize it (an anonymous class cannot be).
 */
final class NotificationUser extends User
{
    public function __construct(Ulid $id)
    {
        parent::__construct();
        $this->id = $id;
        $this->email = 'ada@example.com';
    }
}
