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

namespace SolidWorx\Platform\SaasBundle\Console\Command;

use Carbon\CarbonImmutable;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Event\TrialDowngradedEvent;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Throwable;
use function array_map;
use function count;
use function sprintf;

#[AsCommand(name: 'saas:trial:downgrade-expired', description: 'Move lapsed in-app trials onto the free plan', help: <<<'TXT'
Finds TRIAL subscriptions whose end date has passed and that the payment provider does not bill, and
moves each onto the free plan (price 0, plan id "0") as ACTIVE. Trials run by the payment provider
are left alone: its webhooks end them. Run it on a schedule, for example hourly.
TXT)]
final class DowngradeExpiredTrialsCommand extends Command
{
    public function __construct(
        private readonly SubscriptionRepositoryInterface $subscriptionRepository,
        private readonly SubscriptionManager $subscriptionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('dry-run', mode: InputOption::VALUE_NONE, description: 'List the trials that would be downgraded without changing them');
    }

    #[Override]
    protected function handle(): int
    {
        $expired = $this->subscriptionRepository->findExpiredTrials(CarbonImmutable::now('UTC'));

        if ($this->io->getOption('dry-run') === true) {
            $this->io->table(['Subscription', 'Plan', 'Trial ended'], array_map(
                static fn (Subscription $subscription): array => [
                    $subscription->getId()->toBase58(),
                    $subscription->getPlan()->getName(),
                    $subscription->getEndDate()->format('Y-m-d H:i:s'),
                ],
                $expired,
            ));
            $this->io->note(sprintf('%d expired trial(s) would be downgraded.', count($expired)));

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($expired as $subscription) {
            try {
                $this->subscriptionManager->downgradeToFree($subscription);
            } catch (Throwable $throwable) {
                ++$failed;
                $this->logger->error('Could not downgrade an expired trial', [
                    'subscription_id' => $subscription->getId()->toBase58(),
                    'exception' => $throwable,
                ]);

                continue;
            }

            $this->eventDispatcher->dispatch(new TrialDowngradedEvent($subscription));
        }

        if ($failed > 0) {
            $this->io->error(sprintf('Downgraded %d expired trial(s); %d failed, see the log.', count($expired) - $failed, $failed));

            return self::FAILURE;
        }

        $this->io->success(sprintf('Downgraded %d expired trial(s) to the free plan.', count($expired)));

        return self::SUCCESS;
    }
}
