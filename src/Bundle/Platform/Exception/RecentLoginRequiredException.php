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

namespace SolidWorx\Platform\PlatformBundle\Exception;

use RuntimeException;

/**
 * The user has to confirm who they are first. Answered with a redirect to the page that asks.
 */
final class RecentLoginRequiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The user signed in too long ago to do this.');
    }
}
