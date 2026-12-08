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

namespace SolidWorx\Platform\Tests\Bundle\Saas\Subscription;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\ActiveSubscriptionPlanChangeException;
use SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;

#[CoversClass(SubscriptionManager::class)]
#[UsesClass(Plan::class)]
#[UsesClass(Subscription::class)]
#[UsesClass(ActiveSubscriptionPlanChangeException::class)]
final class SubscriptionManagerPlanChangeTest extends TestCase
{
    private SubscriptionRepositoryInterface & MockObject $subscriptionRepository;

    protected function setUp(): void
    {
        $this->subscriptionRepository = $this->createMock(SubscriptionRepositoryInterface::class);
    }

    public function testChangeActivePlanDelegatesToIntegrationAndPersistsNewPlan(): void
    {
        $paymentIntegration = $this->createMock(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $newRenewDate = new DateTimeImmutable('+30 days');
        $newPlan = self::createStub(Plan::class);
        $subscription = new Subscription();

        $paymentIntegration
            ->expects(self::once())
            ->method('changePlan')
            ->with($subscription, $newPlan)
            ->willReturn($newRenewDate);

        $this->subscriptionRepository
            ->expects(self::once())
            ->method('save')
            ->with($subscription);

        $manager->changeActivePlan($subscription, $newPlan);

        self::assertSame($newPlan, $subscription->getPlan());
        self::assertEquals($newRenewDate, $subscription->getEndDate());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        self::assertNull($subscription->getPendingPlan());
        self::assertNull($subscription->getPendingPlanChangeAt());
    }

    public function testScheduleDowngradeStoresPendingPlanAndPersists(): void
    {
        $paymentIntegration = $this->createMock(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $effectiveAt = new DateTimeImmutable('+15 days');
        $newPlan = self::createStub(Plan::class);
        $subscription = new Subscription();

        $paymentIntegration
            ->expects(self::once())
            ->method('cancelAtPeriodEnd')
            ->with($subscription)
            ->willReturn($effectiveAt);

        $this->subscriptionRepository->expects(self::once())->method('save');

        $result = $manager->scheduleDowngrade($subscription, $newPlan);

        self::assertSame($effectiveAt, $result);
        self::assertSame($newPlan, $subscription->getPendingPlan());
        self::assertSame($effectiveAt, $subscription->getPendingPlanChangeAt());
        self::assertEquals($effectiveAt, $subscription->getEndDate());
    }

    public function testCancelScheduledDowngradeClearsPendingPlanAndResumes(): void
    {
        $paymentIntegration = $this->createMock(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $renewDate = new DateTimeImmutable('+30 days');
        $existingPending = self::createStub(Plan::class);
        $subscription = new Subscription();
        $subscription->setPendingPlan($existingPending);
        $subscription->setPendingPlanChangeAt(new DateTimeImmutable('+10 days'));

        $paymentIntegration
            ->expects(self::once())
            ->method('resume')
            ->with($subscription)
            ->willReturn($renewDate);

        $this->subscriptionRepository->expects(self::once())->method('save');

        $manager->cancelScheduledDowngrade($subscription);

        self::assertNull($subscription->getPendingPlan());
        self::assertNull($subscription->getPendingPlanChangeAt());
        self::assertEquals($renewDate, $subscription->getEndDate());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
    }

    public function testApplyScheduledPlanChangeSwitchesToFreePlan(): void
    {
        $paymentIntegration = self::createStub(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $freePlan = new Plan();
        $freePlan->setPlanId('0');
        $freePlan->setPrice(0);
        $freePlan->setName('Free');

        $subscription = new Subscription();
        $subscription->setPendingPlan($freePlan);
        $subscription->setPendingPlanChangeAt(new DateTimeImmutable('-1 minute'));

        $this->subscriptionRepository->expects(self::once())->method('save');

        $manager->applyScheduledPlanChange($subscription);

        self::assertSame($freePlan, $subscription->getPlan());
        self::assertNull($subscription->getPendingPlan());
        self::assertNull($subscription->getPendingPlanChangeAt());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
    }

    public function testApplyScheduledPlanChangeToAPaidPlanWaitsForCheckout(): void
    {
        $manager = $this->manager(self::createStub(PaymentIntegrationInterface::class));

        $basic = new Plan();
        $basic->setPlanId('123');
        $basic->setPrice(500);
        $basic->setName('Basic');

        $subscription = new Subscription();
        $subscription->setStatus(SubscriptionStatus::CANCELLED);
        $subscription->setSubscriptionId('ls_sub_42');
        $subscription->setPendingPlan($basic);
        $subscription->setPendingPlanChangeAt(new DateTimeImmutable('-1 minute'));

        $this->subscriptionRepository->expects(self::once())->method('save');

        $manager->applyScheduledPlanChange($subscription);

        // The provider subscription was cancelled at period end, so nothing pays for Basic yet.
        self::assertSame($basic, $subscription->getPlan());
        self::assertSame(SubscriptionStatus::PENDING, $subscription->getStatus());
        self::assertNull($subscription->getSubscriptionId());
        self::assertFalse($subscription->grantsPlanFeatures(new DateTimeImmutable()));
    }

    public function testApplyScheduledPlanChangeNoOpWhenNoPendingPlan(): void
    {
        $paymentIntegration = self::createStub(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $subscription = new Subscription();

        $this->subscriptionRepository->expects(self::never())->method('save');

        $manager->applyScheduledPlanChange($subscription);
    }

    public function testApplyScheduledPlanChangeToFreeClearsExternalSubscriptionId(): void
    {
        $paymentIntegration = self::createStub(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $freePlan = new Plan();
        $freePlan->setPlanId('0');
        $freePlan->setPrice(0);
        $freePlan->setName('Free');

        $subscription = new Subscription();
        $subscription->setSubscriptionId('ls_sub_42');
        $subscription->setPendingPlan($freePlan);
        $subscription->setPendingPlanChangeAt(new DateTimeImmutable('-1 minute'));

        $this->subscriptionRepository->expects(self::once())->method('save');

        $manager->applyScheduledPlanChange($subscription);

        self::assertNull($subscription->getSubscriptionId());
        self::assertFalse($subscription->isExternallyBilled());
    }

    public function testChangePlanAllowsActiveFreeSubscriptionToSwap(): void
    {
        $paymentIntegration = self::createStub(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $freePlan = new Plan();
        $freePlan->setPlanId('0');
        $freePlan->setPrice(0);
        $freePlan->setName('Free');

        $newPlan = self::createStub(Plan::class);

        $subscription = new Subscription();
        $subscription->setPlan($freePlan);
        $subscription->setStatus(SubscriptionStatus::ACTIVE);

        $this->subscriptionRepository->expects(self::once())->method('save');

        $manager->changePlan($subscription, $newPlan);

        self::assertSame($newPlan, $subscription->getPlan());
    }

    public function testChangePlanRejectsActiveExternallyBilledSubscription(): void
    {
        $paymentIntegration = self::createStub(PaymentIntegrationInterface::class);
        $manager = $this->manager($paymentIntegration);

        $newPlan = self::createStub(Plan::class);

        $subscription = new Subscription();
        $subscription->setPlan(self::createStub(Plan::class));
        $subscription->setStatus(SubscriptionStatus::ACTIVE);
        $subscription->setSubscriptionId('ls_sub_99');

        $this->subscriptionRepository->expects(self::never())->method('save');

        $this->expectException(ActiveSubscriptionPlanChangeException::class);

        $manager->changePlan($subscription, $newPlan);
    }

    private function manager(PaymentIntegrationInterface $paymentIntegration): SubscriptionManager
    {
        return new SubscriptionManager(
            $this->subscriptionRepository,
            self::createStub(PlanRepositoryInterface::class),
            $paymentIntegration,
        );
    }
}
