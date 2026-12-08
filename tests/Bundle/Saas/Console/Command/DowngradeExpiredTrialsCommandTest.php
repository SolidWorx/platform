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

namespace SolidWorx\Platform\Tests\Bundle\Saas\Console\Command;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use SolidWorx\Platform\SaasBundle\Console\Command\DowngradeExpiredTrialsCommand;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Event\TrialDowngradedEvent;
use SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(DowngradeExpiredTrialsCommand::class)]
#[CoversClass(TrialDowngradedEvent::class)]
final class DowngradeExpiredTrialsCommandTest extends TestCase
{
    public function testMovesExpiredTrialsOntoTheFreePlanAndDispatchesAnEvent(): void
    {
        $free = new Plan()->setName('Free')->setPlanId('0')->setPrice(0);
        $trial = $this->expiredTrial();

        $dispatched = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TrialDowngradedEvent::class, static function (TrialDowngradedEvent $event) use (&$dispatched): void {
            $dispatched[] = $event->subscription;
        });

        [$exitCode] = $this->runCommand([], $trial, $free, $dispatcher);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame($free, $trial->getPlan());
        $this->assertSame(SubscriptionStatus::ACTIVE, $trial->getStatus());
        $this->assertSame([$trial], $dispatched);
    }

    public function testDryRunChangesNothing(): void
    {
        $trial = $this->expiredTrial();
        $plan = $trial->getPlan();

        [$exitCode, $output] = $this->runCommand([
            '--dry-run' => true,
        ], $trial, free: null, dispatcher: new EventDispatcher());

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame($plan, $trial->getPlan());
        $this->assertSame(SubscriptionStatus::TRIAL, $trial->getStatus());
        $this->assertStringContainsString('1 expired trial(s) would be downgraded', $output);
    }

    public function testFailsWhenNoFreePlanExists(): void
    {
        $trial = $this->expiredTrial();

        [$exitCode] = $this->runCommand([], $trial, free: null, dispatcher: new EventDispatcher());

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(SubscriptionStatus::TRIAL, $trial->getStatus());
    }

    private function expiredTrial(): Subscription
    {
        return new Subscription()
            ->setPlan(new Plan()->setName('Pro')->setPlanId('pro')->setPrice(1900))
            ->setStatus(SubscriptionStatus::TRIAL)
            ->setEndDate(CarbonImmutable::now()->subDays(1));
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{int, string}
     */
    private function runCommand(array $options, Subscription $trial, ?Plan $free, EventDispatcher $dispatcher): array
    {
        $subscriptions = self::createStub(SubscriptionRepositoryInterface::class);
        $subscriptions->method('findExpiredTrials')->willReturn([$trial]);

        $plans = self::createStub(PlanRepositoryInterface::class);
        $plans->method('findFree')->willReturn($free);

        $manager = new SubscriptionManager($subscriptions, $plans, self::createStub(PaymentIntegrationInterface::class));
        $command = new DowngradeExpiredTrialsCommand($subscriptions, $manager, $dispatcher);

        $input = new ArrayInput($options, $command->getDefinition());
        $output = new BufferedOutput();
        $command->setIo(new IO($input, $output));

        return [$command->run($input, $output), $output->fetch()];
    }
}
