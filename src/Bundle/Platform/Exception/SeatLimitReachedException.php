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

/**
 * The plan has no seat left: `FeatureGate::canUse('members', …)` refused another member.
 */
final class SeatLimitReachedException extends MemberException
{
    public function __construct()
    {
        parent::__construct('The "members" feature limit is reached.', 'members.error.seat_limit');
    }
}
