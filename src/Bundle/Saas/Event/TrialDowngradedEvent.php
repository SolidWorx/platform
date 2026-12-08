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

namespace SolidWorx\Platform\SaasBundle\Event;

use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched by saas:trial:downgrade-expired after a lapsed in-app trial was moved onto the free plan.
 */
final class TrialDowngradedEvent extends Event
{
    public function __construct(
        public readonly Subscription $subscription,
    ) {
    }
}
