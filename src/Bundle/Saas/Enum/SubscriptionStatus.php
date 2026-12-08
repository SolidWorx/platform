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

namespace SolidWorx\Platform\SaasBundle\Enum;

enum SubscriptionStatus: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case PENDING = 'pending';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
    case TRIAL = 'trial';
    case PAUSED = 'paused';
    case PAST_DUE = 'past_due';
    case UNPAID = 'unpaid';

    /**
     * Whether a subscription in this status still gets its plan's features. A cancelled
     * subscription keeps them until the provider expires it at the end of the paid period;
     * a past-due one keeps them while the provider retries the payment.
     */
    public function grantsPlanFeatures(): bool
    {
        return match ($this) {
            self::ACTIVE, self::TRIAL, self::CANCELLED, self::PAST_DUE => true,
            default => false,
        };
    }
}
