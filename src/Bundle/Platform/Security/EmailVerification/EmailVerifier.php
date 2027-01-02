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

namespace SolidWorx\Platform\PlatformBundle\Security\EmailVerification;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Exception\UntrustedLinkHostException;
use SolidWorx\Platform\PlatformBundle\Model\PendingEmailAwareInterface;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Sends the signed verification link, and marks the user verified when it comes back. For a user who
 * asked for another address, the link goes to that address, and using it makes it theirs.
 *
 * The email is rendered from `platform.security.email_verification.email.template` with
 * `signedUrl`, `expiresAtMessageKey`, `expiresAtMessageData` and `user` in its context.
 */
final readonly class EmailVerifier
{
    public function __construct(
        private VerifyEmailHelperInterface $verifyEmailHelper,
        private MailerInterface $mailer,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform.security.email_verification.email.template')]
        private string $template,
        #[Autowire(param: 'solidworx_platform.security.email_verification.email.subject')]
        private ?string $subject,
        private EmailLinkContext $linkContext,
        private UserLookup $users,
    ) {
    }

    /**
     * @throws TransportExceptionInterface
     * @throws UntrustedLinkHostException when the link would be built on a host nothing restricts
     */
    public function sendEmailConfirmation(UserInterface $user): void
    {
        $address = self::pendingEmail($user) ?? (string) $user->getEmail();

        $signature = $this->linkContext->build(fn (): VerifyEmailSignatureComponents => $this->verifyEmailHelper->generateSignature(
            VerifyEmail::ROUTE_NAME,
            $user->getId()->toString(),
            $address,
            [
                'id' => $user->getId()->toBase58(),
            ],
        ));

        $email = new TemplatedEmail()
            ->to($address)
            ->locale($this->translator->getLocale())
            ->subject($this->subject === null
                ? $this->translator->trans('email_verification.email.subject', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN)
                : $this->translator->trans($this->subject))
            ->htmlTemplate($this->template)
            ->context([
                'user' => $user,
                'signedUrl' => $signature->getSignedUrl(),
                'expiresAtMessageKey' => $signature->getExpirationMessageKey(),
                'expiresAtMessageData' => $signature->getExpirationMessageData(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * Whether a link could still change anything for this user.
     */
    public function isWaiting(UserInterface $user): bool
    {
        return ! $user->isVerified() || self::pendingEmail($user) !== null;
    }

    /**
     * The address the link of this request confirms. Changes nothing.
     *
     * @throws VerifyEmailExceptionInterface when the link is invalid, tampered with or expired
     */
    public function addressOf(Request $request, UserInterface $user): string
    {
        $pending = self::pendingEmail($user);
        $current = (string) $user->getEmail();

        // The link for the first address still works for someone who has asked for another one since.
        if ($pending !== null) {
            try {
                $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, $user->getId()->toString(), $pending);

                return $pending;
            } catch (VerifyEmailExceptionInterface $exception) {
                if ($user->isVerified()) {
                    throw $exception;
                }
            }
        }

        $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, $user->getId()->toString(), $current);

        return $current;
    }

    /**
     * @return bool false when the address became someone else's while the link was under way
     *
     * @throws VerifyEmailExceptionInterface when the link is invalid, tampered with or expired
     */
    public function handleEmailConfirmation(Request $request, UserInterface $user): bool
    {
        $address = $this->addressOf($request, $user);

        if ($user instanceof User && $address === $user->getPendingEmail()) {
            $user->setPendingEmail(email: null);
            $owner = $this->users->byEmail($address);

            if ($owner instanceof UserInterface && ! $owner->getId()->equals($user->getId())) {
                $this->entityManager->flush();

                return false;
            }

            $user->setEmail($address);
        }

        $user->setVerified(verified: true);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private static function pendingEmail(UserInterface $user): ?string
    {
        return $user instanceof PendingEmailAwareInterface ? $user->getPendingEmail() : null;
    }
}
