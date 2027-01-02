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

namespace SolidWorx\Platform\PlatformBundle\Controller\Security;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

/**
 * The page the signed link in the verification email points to.
 *
 * Opening it changes nothing, because mail scanners and link previews open links too. The button on it
 * confirms the address. It works without a session, as the link is usually opened from a mail client, and
 * never signs anyone in: whoever reads the mail of an address is not always who made the account.
 */
final class VerifyEmail extends BaseController
{
    public const string PATH = '/verify';

    public const string ROUTE_NAME = '_solidworx_platform_verify_email';

    public const string CSRF_TOKEN_ID = 'solidworx_platform_verify_email';

    public function __construct(
        private readonly EmailVerifier $emailVerifier,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform.security.email_verification.firewall')]
        private readonly string $firewall,
        #[Autowire(param: 'solidworx_platform.security.email_verification.confirm_template')]
        private readonly string $template,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $id = $request->query->getString('id');
        $user = Ulid::isValid($id, Ulid::FORMAT_BASE_58) ? $this->entityManager->find(UserInterface::class, Ulid::fromString($id)) : null;

        if (! $user instanceof UserInterface) {
            return $this->leave(Flash::Error, 'email_verification.flash.invalid_link');
        }

        if (! $this->emailVerifier->isWaiting($user)) {
            return $this->leave(Flash::Info, 'email_verification.flash.already_verified');
        }

        try {
            $address = $this->emailVerifier->addressOf($request, $user);

            if (! $request->isMethod(Request::METHOD_POST)) {
                return $this->page($address);
            }

            if (! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
                return $this->page($address, isExpired: true);
            }

            if (! $this->emailVerifier->handleEmailConfirmation($request, $user)) {
                return $this->leave(Flash::Error, 'email_verification.flash.invalid_link');
            }
        } catch (VerifyEmailExceptionInterface $verifyEmailException) {
            return $this->leave(Flash::Error, $verifyEmailException->getReason(), 'VerifyEmailBundle');
        }

        return $this->leave(Flash::Success, 'email_verification.flash.verified');
    }

    private function page(string $address, bool $isExpired = false): Response
    {
        return $this->render($this->template, [
            'email' => $address,
            'is_expired' => $isExpired,
        ], new Response(status: $isExpired ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function leave(Flash $type, string $message, string $domain = SolidWorxPlatformBundle::TRANSLATION_DOMAIN): RedirectResponse
    {
        $this->addFlash($type->value, $this->translator->trans($message, domain: $domain));

        return $this->getUser() instanceof UserInterface ? $this->redirect('/') : $this->redirectToRoute('_login_' . $this->firewall);
    }
}
