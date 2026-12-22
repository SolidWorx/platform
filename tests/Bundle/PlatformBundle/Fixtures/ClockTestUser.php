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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use SolidWorx\Platform\PlatformBundle\Model\User;

/**
 * A user with the preference columns and nothing else, for tests that do not touch the database.
 */
final class ClockTestUser extends User
{
}
