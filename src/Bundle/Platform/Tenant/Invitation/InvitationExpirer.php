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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Invitation;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ShowMembers;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationExpiredEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Marks the invitations nobody accepted in time as expired, and tells the person who sent them.
 *
 * It does not end them: a link stops working and its seat is free the moment `expiresAt` passes,
 * whether or not this runs.
 */
final readonly class InvitationExpirer
{
    /**
     * Older expiries are marked without an email, so the first run on an existing database, or one
     * after a long stop, does not send news about invitations from months ago.
     */
    private const int NOTIFY_WITHIN_DAYS = 7;

    public function __construct(
        private InvitationRepository $invitationRepository,
        private InvitationManager $invitations,
        private UserTenantRepository $memberships,
        private TenantPermissionChecker $permissions,
        private TenantManager $tenantManager,
        private EventDispatcherInterface $eventDispatcher,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private EmailLinkContext $linkContext,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.expired_email.enabled')]
        private bool $notifyInviter,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.expired_email.template')]
        private string $emailTemplate,
    ) {
    }

    /**
     * @return int how many invitations were marked
     */
    public function expire(): int
    {
        $now = CarbonImmutable::now();
        $count = 0;

        foreach ($this->invitationRepository->findNewlyExpired($now) as $invitation) {
            // Marked before the email: a run that dies halfway loses an email rather than repeating one.
            if (! $this->invitationRepository->markExpired($invitation, $now)) {
                continue;
            }

            ++$count;

            $this->tenantManager->runAs($invitation->getTenant(), function () use ($invitation, $now): void {
                $this->eventDispatcher->dispatch(new InvitationExpiredEvent($invitation));
                $this->notifyInviter($invitation, $now);
            });
        }

        return $count;
    }

    private function notifyInviter(Invitation $invitation, DateTimeImmutable $now): void
    {
        $inviter = $invitation->getInvitedBy();

        if (! $this->notifyInviter || ! $inviter instanceof UserInterface || ! $this->isWorthTelling($invitation, $inviter, $now)) {
            return;
        }

        $locale = $inviter instanceof UserPreferencesAwareInterface ? $inviter->getLocale() : null;

        try {
            $this->mailer->send(
                new TemplatedEmail()
                    ->to((string) $inviter->getEmail())
                    ->locale($locale)
                    ->subject($this->translator->trans('invitation.expired_email.subject', [
                        '%email%' => $invitation->getEmail(),
                        '%tenant%' => $invitation->getTenant()->getName(),
                    ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN, $locale))
                    ->htmlTemplate($this->emailTemplate)
                    ->context([
                        'invitation' => $invitation,
                        'tenant' => $invitation->getTenant(),
                        'inviter' => $inviter,
                        'membersUrl' => $this->linkContext->build(fn (): string => $this->urlGenerator->generate(ShowMembers::ROUTE_NAME, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)),
                    ]),
            );
        } catch (TransportExceptionInterface $transportException) {
            $this->logger->error('The email about an expired invitation could not be sent.', [
                'exception' => $transportException,
            ]);
        }
    }

    /**
     * Only recent news, only to someone who can still invite in the tenant, and not when the person
     * joined another way or was invited again since.
     */
    private function isWorthTelling(Invitation $invitation, UserInterface $inviter, DateTimeImmutable $now): bool
    {
        $tenant = $invitation->getTenant();

        if ($invitation->getExpiresAt() < CarbonImmutable::instance($now)->subDays(self::NOTIFY_WITHIN_DAYS)) {
            return false;
        }

        if (! $this->permissions->isGranted($inviter, TenantPermission::INVITE, $tenant)) {
            return false;
        }

        if ($this->invitationRepository->findPendingForEmail($tenant, $invitation->getEmail(), $now) instanceof Invitation) {
            return false;
        }

        $invited = $this->invitations->findInvitedUser($invitation);

        return ! $invited instanceof UserInterface || ! $this->memberships->findMembership($invited, $tenant) instanceof UserTenantInterface;
    }
}
