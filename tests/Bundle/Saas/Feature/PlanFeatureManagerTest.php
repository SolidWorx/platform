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

namespace SolidWorx\Platform\Tests\Bundle\Saas\Feature;

use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\UndefinedFeatureException;
use SolidWorx\Platform\SaasBundle\Feature\FeatureConfig;
use SolidWorx\Platform\SaasBundle\Feature\FeatureConfigRegistry;
use SolidWorx\Platform\SaasBundle\Feature\PlanFeatureManager;
use SolidWorx\Platform\SaasBundle\Repository\PlanFeatureRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Uid\Ulid;

#[CoversClass(PlanFeatureManager::class)]
#[UsesClass(FeatureValue::class)]
#[UsesClass(Plan::class)]
#[UsesClass(PlanFeature::class)]
#[UsesClass(Subscription::class)]
#[UsesClass(SubscriptionStatus::class)]
#[UsesClass(UndefinedFeatureException::class)]
#[UsesClass(FeatureConfig::class)]
#[UsesClass(FeatureConfigRegistry::class)]
final class PlanFeatureManagerTest extends TestCase
{
    private FeatureConfigRegistry $configRegistry;

    private Plan $plan;

    #[Override]
    protected function setUp(): void
    {
        $this->configRegistry = new FeatureConfigRegistry([
            'max_users' => [
                'type' => 'integer',
                'default' => 10,
                'description' => 'Maximum number of users',
            ],
            'api_access' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'API access enabled',
            ],
            'storage_gb' => [
                'type' => 'integer',
                'default' => 5,
                'description' => 'Storage limit in GB',
            ],
        ]);

        $this->plan = $this->createPlan();
    }

    public function testGetFeatureReturnsDefaultFromConfig(): void
    {
        $manager = $this->createManager();

        $feature = $manager->getFeature($this->plan, 'max_users');

        self::assertSame('max_users', $feature->key);
        self::assertSame(FeatureType::INTEGER, $feature->type);
        self::assertSame(10, $feature->value);
    }

    public function testGetFeatureReturnsOverrideFromDatabase(): void
    {
        $planFeature = new PlanFeature();
        $planFeature->setFeatureKey('max_users');
        $planFeature->setType(FeatureType::INTEGER);
        $planFeature->setValue(50);

        $manager = $this->createManager([$planFeature]);

        $feature = $manager->getFeature($this->plan, 'max_users');

        self::assertSame(50, $feature->value);
    }

    public function testSetFeatureReplacesACachedValue(): void
    {
        $manager = $this->createManager();

        self::assertSame(10, $manager->getFeature($this->plan, 'max_users')->value);

        $manager->setFeature($this->plan, 'max_users', 50);

        self::assertSame(50, $manager->getFeature($this->plan, 'max_users')->value);
    }

    public function testRemoveFeatureRevertsACachedOverrideToTheDefault(): void
    {
        $manager = $this->createManager();
        $manager->setFeature($this->plan, 'max_users', 50);

        self::assertSame(50, $manager->getFeature($this->plan, 'max_users')->value);

        $manager->removeFeature($this->plan, 'max_users');

        self::assertSame(10, $manager->getFeature($this->plan, 'max_users')->value);
    }

    public function testGetFeatureThrowsForUndefinedFeature(): void
    {
        $manager = $this->createManager();

        $this->expectException(UndefinedFeatureException::class);

        $manager->getFeature($this->plan, 'undefined_feature');
    }

    public function testHasFeatureReturnsTrue(): void
    {
        $planFeature = new PlanFeature();
        $planFeature->setFeatureKey('api_access');
        $planFeature->setType(FeatureType::BOOLEAN);
        $planFeature->setValue(true);

        $manager = $this->createManager([$planFeature]);

        self::assertTrue($manager->hasFeature($this->plan, 'api_access'));
    }

    public function testHasFeatureReturnsFalseForDisabled(): void
    {
        $manager = $this->createManager();

        // Default is false
        self::assertFalse($manager->hasFeature($this->plan, 'api_access'));
    }

    public function testHasFeatureReturnsFalseForUndefined(): void
    {
        $manager = $this->createManager();

        self::assertFalse($manager->hasFeature($this->plan, 'undefined_feature'));
    }

    public function testCanUseWithinLimit(): void
    {
        $manager = $this->createManager();

        // Default max_users is 10
        self::assertTrue($manager->canUse($this->plan, 'max_users', 5));
        self::assertTrue($manager->canUse($this->plan, 'max_users', 9));
        self::assertFalse($manager->canUse($this->plan, 'max_users', 10));
        self::assertFalse($manager->canUse($this->plan, 'max_users', 15));
    }

    public function testCanUseWithUnlimited(): void
    {
        $planFeature = new PlanFeature();
        $planFeature->setFeatureKey('max_users');
        $planFeature->setType(FeatureType::INTEGER);
        $planFeature->setValue(-1); // Unlimited

        $manager = $this->createManager([$planFeature]);

        self::assertTrue($manager->canUse($this->plan, 'max_users', 1000000));
    }

    public function testGetAllFeatures(): void
    {
        $manager = $this->createManager();

        $features = $manager->getAllFeatures($this->plan);

        self::assertCount(3, $features);
        self::assertArrayHasKey('max_users', $features);
        self::assertArrayHasKey('api_access', $features);
        self::assertArrayHasKey('storage_gb', $features);
    }

    public function testGetFeatureForSubscriber(): void
    {
        $subscriber = self::createStub(SubscribableInterface::class);
        $subscription = $this->createSubscription($this->plan);

        $manager = $this->createManager([], $subscription);

        $feature = $manager->getFeatureForSubscriber($subscriber, 'max_users');

        self::assertSame(10, $feature->value);
    }

    /**
     * @return iterable<string, array{SubscriptionStatus, int}>
     */
    public static function subscriptionStatusProvider(): iterable
    {
        yield 'active' => [SubscriptionStatus::ACTIVE, 50];
        yield 'trial' => [SubscriptionStatus::TRIAL, 50];
        yield 'cancelled in grace period' => [SubscriptionStatus::CANCELLED, 50];
        yield 'past due' => [SubscriptionStatus::PAST_DUE, 50];
        yield 'pending checkout' => [SubscriptionStatus::PENDING, 10];
        yield 'expired' => [SubscriptionStatus::EXPIRED, 10];
        yield 'paused' => [SubscriptionStatus::PAUSED, 10];
        yield 'unpaid' => [SubscriptionStatus::UNPAID, 10];
        yield 'inactive' => [SubscriptionStatus::INACTIVE, 10];
    }

    #[DataProvider('lapsedStatuses')]
    public function testCancelledOrTrialPastItsEndDateFallsBackToDefault(SubscriptionStatus $status): void
    {
        // The expiry webhook or the trial command has not run yet.
        $override = new PlanFeature();
        $override->setFeatureKey('max_users');
        $override->setType(FeatureType::INTEGER);
        $override->setValue(50);

        $subscription = $this->createSubscription($this->plan, $status);
        $subscription->setEndDate(new DateTimeImmutable('-1 minute'));

        $manager = $this->createManager([$override], $subscription);

        self::assertSame(10, $manager->getFeatureForSubscriber(self::createStub(SubscribableInterface::class), 'max_users')->value);
    }

    /**
     * @return iterable<string, array{SubscriptionStatus}>
     */
    public static function lapsedStatuses(): iterable
    {
        yield 'cancelled' => [SubscriptionStatus::CANCELLED];
        yield 'trial' => [SubscriptionStatus::TRIAL];
    }

    #[DataProvider('subscriptionStatusProvider')]
    public function testGetFeatureForSubscriberUsesThePlanOnlyWhileTheStatusGrantsIt(SubscriptionStatus $status, int $expected): void
    {
        $override = new PlanFeature();
        $override->setFeatureKey('max_users');
        $override->setType(FeatureType::INTEGER);
        $override->setValue(50);

        $manager = $this->createManager([$override], $this->createSubscription($this->plan, $status));

        self::assertSame($expected, $manager->getFeatureForSubscriber(self::createStub(SubscribableInterface::class), 'max_users')->value);
    }

    public function testGetFeatureForSubscriberWithoutSubscriptionReturnsDefault(): void
    {
        $subscriber = self::createStub(SubscribableInterface::class);

        $manager = $this->createManager([], null);

        $feature = $manager->getFeatureForSubscriber($subscriber, 'max_users');

        self::assertSame(10, $feature->value);
    }

    public function testGetAvailableFeatures(): void
    {
        $manager = $this->createManager();

        $features = $manager->getAvailableFeatures();

        self::assertCount(3, $features);
        self::assertArrayHasKey('max_users', $features);
        self::assertArrayHasKey('api_access', $features);
        self::assertArrayHasKey('storage_gb', $features);
    }

    public function testGetConfigDefaultReturnsRegistryDefault(): void
    {
        $manager = $this->createManager();

        $value = $manager->getConfigDefault('max_users');

        self::assertSame('max_users', $value->key);
        self::assertSame(10, $value->value);
    }

    public function testGetConfigDefaultThrowsForUnknownKey(): void
    {
        $manager = $this->createManager();

        $this->expectException(UndefinedFeatureException::class);

        $manager->getConfigDefault('does_not_exist');
    }

    /**
     * @param array<PlanFeature> $planFeatures
     */
    private function createManager(array $planFeatures = [], ?Subscription $subscription = null): PlanFeatureManager
    {
        $planFeatureRepository = new class($planFeatures) implements PlanFeatureRepositoryInterface {
            /**
             * @param array<PlanFeature> $planFeatures
             */
            public function __construct(
                private array $planFeatures,
            ) {
            }

            public function findByPlan(Plan $plan): array
            {
                return $this->planFeatures;
            }

            public function findOneByPlanAndKey(Plan $plan, string $featureKey): ?PlanFeature
            {
                foreach ($this->planFeatures as $feature) {
                    if ($feature->getFeatureKey() === $featureKey) {
                        return $feature;
                    }
                }

                return null;
            }

            public function findByPlans(array $plans): array
            {
                return array_values($this->planFeatures);
            }

            /**
             * @return array<PlanFeature>
             */
            public function findByFeatureKey(string $featureKey): array
            {
                return array_filter($this->planFeatures, fn (PlanFeature $f): bool => $f->getFeatureKey() === $featureKey);
            }

            public function save(PlanFeature $entity, bool $flush = true): void
            {
                if (! in_array($entity, $this->planFeatures, true)) {
                    $this->planFeatures[] = $entity;
                }
            }

            public function remove(PlanFeature $entity, bool $flush = true): void
            {
                $this->planFeatures = array_values(array_filter($this->planFeatures, static fn (PlanFeature $f): bool => $f !== $entity));
            }
        };

        $subscriptionProvider = new class($subscription) implements SubscriptionProviderInterface {
            public function __construct(
                private readonly ?Subscription $subscription,
            ) {
            }

            public function getSubscriptionFor(SubscribableInterface $subscriber): ?Subscription
            {
                return $this->subscription;
            }
        };

        $cache = new ArrayAdapter();

        return new PlanFeatureManager(
            $this->configRegistry,
            $planFeatureRepository,
            $subscriptionProvider,
            $cache,
        );
    }

    private function createPlan(): Plan
    {
        $plan = new Plan();
        $plan->setName('Test Plan');
        $plan->setPlanId('test-plan');
        $plan->setPrice(1000);

        $reflection = new ReflectionClass($plan);
        $property = $reflection->getProperty('id');
        $property->setValue($plan, new Ulid());

        return $plan;
    }

    private function createSubscription(Plan $plan, SubscriptionStatus $status = SubscriptionStatus::ACTIVE): Subscription
    {
        $subscription = new Subscription();
        $subscription->setPlan($plan);
        $subscription->setStatus($status);
        $subscription->setEndDate(new DateTimeImmutable('+1 month'));

        return $subscription;
    }
}
