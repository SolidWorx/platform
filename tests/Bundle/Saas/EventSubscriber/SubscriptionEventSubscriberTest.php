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

namespace SolidWorx\Platform\Tests\Bundle\Saas\EventSubscriber;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\LemonSqueezy\SubscriptionStatus as LemonSqueezyStatus;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionExpiredEvent;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionUpdatedEvent;
use SolidWorx\Platform\SaasBundle\EventSubscriber\SubscriptionEventSubscriber;
use SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface;
use SolidWorx\Platform\SaasBundle\RemoteEvent\SubscriptionRemoteEvent;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use SolidWorx\Platform\SaasBundle\Webhook\Converter\LemonSqueezyPayloadConverter;
use SolidWorx\Platform\Test\Traits\UsesFixturesTrait;

#[CoversClass(SubscriptionEventSubscriber::class)]
final class SubscriptionEventSubscriberTest extends TestCase
{
    use UsesFixturesTrait;

    // The variant in webhook/lemon_squeezy/subscription_updated.json
    private const string WEBHOOK_VARIANT = '795658';

    // The Lemon Squeezy subscription id in the same fixture
    private const string WEBHOOK_SUBSCRIPTION = '1221875';

    public function testWebhookMovesTheSubscriptionToThePlanForItsVariant(): void
    {
        $paid = new Plan()->setName('Pro')->setPlanId(self::WEBHOOK_VARIANT)->setPrice(1900);
        $plans = self::createStub(PlanRepositoryInterface::class);
        $plans->method('find')->willReturnMap([[self::WEBHOOK_VARIANT, null, null, $paid]]);

        $subscription = new Subscription()->setPlan($this->freePlan())->setSubscriptionId(self::WEBHOOK_SUBSCRIPTION);

        $this->subscriber($subscription, $plans, self::createStub(LoggerInterface::class))
            ->onSubscriptionUpdated($this->updatedEvent());

        $this->assertSame($paid, $subscription->getPlan());
    }

    public function testWebhookForAnUnknownVariantKeepsThePlanAndWarns(): void
    {
        $plans = self::createStub(PlanRepositoryInterface::class);
        $plans->method('find')->willReturn(null);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $free = $this->freePlan();
        $subscription = new Subscription()->setPlan($free)->setSubscriptionId(self::WEBHOOK_SUBSCRIPTION);

        $this->subscriber($subscription, $plans, $logger)->onSubscriptionUpdated($this->updatedEvent());

        $this->assertSame($free, $subscription->getPlan());
    }

    public function testWebhookForASubscriptionThatIsNoLongerBilledKeepsThePlan(): void
    {
        $paid = new Plan()->setName('Pro')->setPlanId(self::WEBHOOK_VARIANT)->setPrice(1900);
        $plans = self::createStub(PlanRepositoryInterface::class);
        $plans->method('find')->willReturn($paid);

        $free = $this->freePlan();
        $subscription = new Subscription()->setPlan($free)->setSubscriptionId(self::WEBHOOK_SUBSCRIPTION);

        $event = $this->updatedEvent();
        self::assertNotNull($event->subscription);
        $event->subscription->attributes->status = LemonSqueezyStatus::EXPIRED;

        $this->subscriber($subscription, $plans, self::createStub(LoggerInterface::class))->onSubscriptionUpdated($event);

        self::assertSame($free, $subscription->getPlan());
    }

    public function testLateExpiryAfterADowngradeToFreeLeavesTheFreeSubscriptionActive(): void
    {
        $free = $this->freePlan();
        // applyScheduledPlanChange() unlinks the provider subscription when it moves onto the free plan
        $subscription = new Subscription()->setPlan($free)->setStatus(SubscriptionStatus::ACTIVE);

        $remote = $this->updatedEvent();
        $expired = new SubscriptionExpiredEvent($remote->subscriptionId, $remote->externalId, $remote->subscription);

        $subscriber = $this->subscriber($subscription, self::createStub(PlanRepositoryInterface::class), self::createStub(LoggerInterface::class));
        $subscriber->onSubscriptionExpired($expired);
        $subscriber->onSubscriptionUpdated($remote);

        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        $this->assertSame($free, $subscription->getPlan());
    }

    public function testWebhookForAnOldProviderSubscriptionIsIgnored(): void
    {
        $subscription = new Subscription()->setPlan($this->freePlan())->setStatus(SubscriptionStatus::ACTIVE)->setSubscriptionId('9999999');

        $this->subscriber($subscription, self::createStub(PlanRepositoryInterface::class), self::createStub(LoggerInterface::class))
            ->onSubscriptionUpdated($this->updatedEvent());

        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        $this->assertSame('9999999', $subscription->getSubscriptionId());
    }

    private function freePlan(): Plan
    {
        return new Plan()->setName('Free')->setPlanId('0')->setPrice(0);
    }

    private function updatedEvent(): SubscriptionUpdatedEvent
    {
        $remote = new LemonSqueezyPayloadConverter()->convert(self::loadFixture('webhook/lemon_squeezy/subscription_updated.json'));
        $this->assertInstanceOf(SubscriptionRemoteEvent::class, $remote);

        return new SubscriptionUpdatedEvent($remote->subscriptionId, $remote->subscription->id, $remote->subscription);
    }

    private function subscriber(Subscription $subscription, PlanRepositoryInterface $plans, LoggerInterface $logger): SubscriptionEventSubscriber
    {
        $subscriptions = self::createStub(SubscriptionRepositoryInterface::class);
        $subscriptions->method('findOneBy')->willReturn($subscription);

        $manager = new SubscriptionManager($subscriptions, $plans, self::createStub(PaymentIntegrationInterface::class));

        return new SubscriptionEventSubscriber($subscriptions, $manager, $plans, $logger);
    }
}
