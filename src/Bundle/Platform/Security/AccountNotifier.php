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

namespace SolidWorx\Platform\PlatformBundle\Security;

use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells the owner of an address that something about the security of their account changed.
 *
 * The change is made either way: a mail server that is down must not undo it, or stop it.
 */
final readonly class AccountNotifier
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        #[Autowire(param: 'solidworx_platform.security.notice_email.template')]
        private string $template,
    ) {
    }

    /**
     * @param string                $notice     the name of the texts under `account_notice`, for example `two_factor_enabled`
     * @param array<string, string> $parameters what to put into the texts
     */
    public function notify(string $email, string $notice, array $parameters = []): void
    {
        try {
            $this->mailer->send(
                new TemplatedEmail()
                    ->to($email)
                    ->subject($this->translator->trans('account_notice.' . $notice . '.subject', $parameters, SolidWorxPlatformBundle::TRANSLATION_DOMAIN))
                    ->htmlTemplate($this->template)
                    ->context([
                        'notice' => $notice,
                        'parameters' => $parameters,
                    ])
                    // A worker may render the mail later, in a language of its own.
                    ->locale($this->translator->getLocale()),
            );
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('An account notice could not be sent.', [
                'exception' => $exception,
                'notice' => $notice,
            ]);
        }
    }
}
