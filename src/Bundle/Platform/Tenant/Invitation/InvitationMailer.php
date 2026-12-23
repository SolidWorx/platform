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

use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Exception\UntrustedLinkHostException;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Emails the link that accepts an invitation. The link is built on a host an attacker cannot choose,
 * like the password reset link ({@see EmailLinkContext}).
 */
final readonly class InvitationMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private EmailLinkContext $linkContext,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.email.template')]
        private string $emailTemplate,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.email.subject')]
        private ?string $emailSubject,
    ) {
    }

    /**
     * @throws TransportExceptionInterface
     * @throws UntrustedLinkHostException
     */
    public function send(Invitation $invitation, string $token): void
    {
        $acceptUrl = $this->linkContext->build(fn (): string => $this->urlGenerator->generate(AcceptInvitation::ROUTE_NAME, [
            'token' => $token,
        ], UrlGeneratorInterface::ABSOLUTE_URL));

        $tenantName = $invitation->getTenant()->getName();

        $this->mailer->send(
            new TemplatedEmail()
                ->to($invitation->getEmail())
                ->subject($this->emailSubject === null
                    ? $this->translator->trans('invitation.email.subject', [
                        '%tenant%' => $tenantName,
                    ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN)
                    : $this->translator->trans($this->emailSubject, [
                        '%tenant%' => $tenantName,
                    ]))
                ->htmlTemplate($this->emailTemplate)
                ->context([
                    'invitation' => $invitation,
                    'tenant' => $invitation->getTenant(),
                    'inviter' => $invitation->getInvitedBy(),
                    'role' => $invitation->getRole(),
                    'acceptUrl' => $acceptUrl,
                    'expiresAt' => $invitation->getExpiresAt(),
                ]),
        );
    }
}
