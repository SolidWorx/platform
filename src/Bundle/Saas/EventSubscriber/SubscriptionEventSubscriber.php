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

namespace SolidWorx\Platform\SaasBundle\EventSubscriber;

use DateTimeInterface;
use LogicException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\LemonSqueezy\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionCreatedEvent;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionEvent;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionExpiredEvent;
use SolidWorx\Platform\SaasBundle\Event\SubscriptionUpdatedEvent;
use SolidWorx\Platform\SaasBundle\Exception\InvalidSubscriptionException;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use UnexpectedValueException;

readonly class SubscriptionEventSubscriber
{
    public function __construct(
        private SubscriptionRepositoryInterface $subscriptionRepository,
        private SubscriptionManager $subscriptionManager,
        private PlanRepositoryInterface $planRepository,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[AsEventListener(event: SubscriptionExpiredEvent::class)]
    public function onSubscriptionExpired(SubscriptionExpiredEvent $event): void
    {
        $subscription = $this->subscriptionRepository->findOneBy([
            'id' => $event->subscriptionId,
        ]);

        if (! $subscription instanceof Subscription) {
            throw new InvalidSubscriptionException($event->subscriptionId->toBase58());
        }

        if ($this->isStale($subscription, $event)) {
            return;
        }

        if ($subscription->hasPendingPlanChange()) {
            $this->subscriptionManager->applyScheduledPlanChange($subscription);

            return;
        }

        $this->subscriptionManager->expireSubscription($subscription);
    }

    #[AsEventListener(event: SubscriptionUpdatedEvent::class)]
    public function onSubscriptionUpdated(SubscriptionUpdatedEvent $event): void
    {
        $subscription = $this->subscriptionRepository->findOneBy([
            'id' => $event->subscriptionId,
        ]);

        if (! $subscription instanceof Subscription) {
            throw new InvalidSubscriptionException($event->subscriptionId->toBase58());
        }

        if ($this->isStale($subscription, $event)) {
            return;
        }

        $this->handleSubscriptionStatus($event, $subscription);
    }

    #[AsEventListener(event: SubscriptionCreatedEvent::class)]
    public function onSubscriptionCreated(SubscriptionCreatedEvent $event): void
    {
        $subscription = $this->subscriptionRepository->findOneBy([
            'id' => $event->subscriptionId,
        ]);

        if (! $subscription instanceof Subscription) {
            throw new InvalidSubscriptionException($event->subscriptionId->toBase58());
        }

        $subscription->setSubscriptionId($event->externalId);

        $this->handleSubscriptionStatus($event, $subscription);
    }

    protected function handleSubscriptionStatus(SubscriptionCreatedEvent | SubscriptionUpdatedEvent $event, Subscription $subscription): void
    {
        if (! $event->subscription instanceof \SolidWorx\Platform\SaasBundle\Dto\LemonSqueezy\Subscription) {
            throw new LogicException(sprintf(
                'Cannot handle subscription status for subscription "%s": no subscription DTO was provided with the event.',
                $event->subscriptionId->toBase58(),
            ));
        }

        $attrs = $event->subscription->attributes;

        if ($attrs->status === SubscriptionStatus::ACTIVE || $attrs->status === SubscriptionStatus::ON_TRIAL) {
            $this->syncPlan($subscription, (string) $attrs->variantId);
        }

        switch ($attrs->status) {
            case SubscriptionStatus::ACTIVE:
                $renewDate = $attrs->renewsAt ?? $attrs->endsAt;
                if (! $renewDate instanceof DateTimeInterface) {
                    throw new UnexpectedValueException(sprintf(
                        'Cannot renew subscription "%s": both renewsAt and endsAt are null in the webhook payload.',
                        $event->subscriptionId->toBase58(),
                    ));
                }

                $this->subscriptionManager->renewSubscription($subscription, $renewDate);
                break;

            case SubscriptionStatus::ON_TRIAL:
                $this->subscriptionManager->startTrial($subscription, $attrs->trialEndsAt);
                break;

            case SubscriptionStatus::CANCELLED:
                $endsAt = $attrs->endsAt;
                if (! $endsAt instanceof DateTimeInterface) {
                    throw new UnexpectedValueException(sprintf(
                        'Cannot cancel subscription "%s": endsAt is null in the webhook payload.',
                        $event->subscriptionId->toBase58(),
                    ));
                }

                $this->subscriptionManager->cancelSubscription($subscription, $endsAt);
                break;

            case SubscriptionStatus::EXPIRED:
                $this->subscriptionManager->expireSubscription($subscription);
                break;

            case SubscriptionStatus::PAUSED:
                $this->subscriptionManager->pauseSubscription($subscription);
                break;

            case SubscriptionStatus::PAST_DUE:
                $this->subscriptionManager->markAsPastDue($subscription);
                break;

            case SubscriptionStatus::UNPAID:
                $this->subscriptionManager->markAsUnpaid($subscription);
                break;

            default:
                throw new InvalidSubscriptionException(sprintf('Unsupported subscription status for subscription "%s".', $event->subscriptionId->toBase58()));
        }
    }

    /**
     * An update or expiry only applies to the provider subscription currently linked. Anything
     * else is about one the subscriber has left: the old one after a re-subscribe, or the one
     * cancelled by a downgrade to the free plan (which unlinks it). Applying those would expire
     * or overwrite the subscription the subscriber has now. An update that arrives before
     * subscription_created is skipped too; subscription_created carries the full state.
     */
    private function isStale(Subscription $subscription, SubscriptionEvent $event): bool
    {
        if ($subscription->getSubscriptionId() === $event->externalId) {
            return false;
        }

        $this->logger->info('Ignored a webhook for a provider subscription that is no longer linked.', [
            'subscription_id' => $subscription->getId()->toBase58(),
            'external_id' => $event->externalId,
            'linked_external_id' => $subscription->getSubscriptionId(),
        ]);

        return true;
    }

    /**
     * The provider is the authority on which plan is paid for: a checkout or a plan change made
     * in its portal arrives here as a different variant. Only billing statuses are synced, so a
     * late update for a subscription that already moved to the free plan cannot move it back. The plan is set directly because
     * SubscriptionManager::changePlan() refuses externally billed subscriptions; saving is left
     * to the status handling that follows.
     */
    private function syncPlan(Subscription $subscription, string $variantId): void
    {
        if ($variantId === $subscription->getPlan()->getPlanId()) {
            return;
        }

        $plan = $this->planRepository->find($variantId);

        if (! $plan instanceof Plan) {
            $this->logger->warning('Subscription webhook names an unknown plan; the local plan was not changed. Run saas:sync-plan.', [
                'subscription_id' => $subscription->getId()->toBase58(),
                'variant_id' => $variantId,
            ]);

            return;
        }

        $subscription->setPlan($plan);
    }
}
