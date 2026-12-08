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

namespace SolidWorx\Platform\SaasBundle\Integration;

use DateTimeImmutable;
use Override;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;

/**
 * Stands in when no payment provider is enabled, so plans, free subscriptions, trials and plan
 * features work without one. Anything that needs the provider fails with a message saying so.
 */
final class NoPaymentIntegration implements PaymentIntegrationInterface
{
    #[Override]
    public function checkout(Subscription $subscription, ?Options $options = null): string
    {
        throw $this->notEnabled();
    }

    #[Override]
    public function getPlans(): iterable
    {
        throw $this->notEnabled();
    }

    #[Override]
    public function getCustomerPortalUrl(Subscription $subscription): string
    {
        throw $this->notEnabled();
    }

    #[Override]
    public function changePlan(Subscription $subscription, Plan $newPlan): DateTimeImmutable
    {
        throw $this->notEnabled();
    }

    #[Override]
    public function cancelAtPeriodEnd(Subscription $subscription): DateTimeImmutable
    {
        throw $this->notEnabled();
    }

    #[Override]
    public function resume(Subscription $subscription): DateTimeImmutable
    {
        throw $this->notEnabled();
    }

    private function notEnabled(): PaymentIntegrationException
    {
        return new PaymentIntegrationException('No payment integration is enabled. Set saas.integration.lemon_squeezy.enabled to true in platform.yaml.');
    }
}
