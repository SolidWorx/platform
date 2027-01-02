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

namespace SolidWorx\Platform\PlatformBundle\Controller\Profile;

use SolidWorx\Platform\PlatformBundle\Attributes\RequiresRecentLogin;
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Exception\UntrustedLinkHostException;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ChangeEmailType;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailChanger;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webmozart\Assert\Assert;

/**
 * Moves the account to another email address, which is also the name the user signs in with.
 *
 * It needs a recent sign-in. With email verification on, nothing changes until the link sent to the new
 * address is used, see {@see EmailChanger}.
 */
#[Route(path: self::PATH, name: self::ROUTE_NAME, methods: ['GET', 'POST'])]
#[IsGranted(attribute: 'IS_AUTHENTICATED_FULLY')]
#[RequiresRecentLogin]
#[WithoutTenant(onlyWithRoutePrefix: true)]
final class ChangeEmail extends BaseController
{
    public const string PATH = '/profile/email';

    public const string ROUTE_NAME = 'solidworx_platform_profile_change_email';

    public function __construct(
        private readonly EmailChanger $emailChanger,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'limiter.solidworx_platform_email_change')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(param: 'solidworx_platform.profile.templates.change_email')]
        private readonly string $template,
        #[Autowire(param: 'solidworx_platform.security.email_verification.enabled')]
        private readonly bool $isVerificationEnabled,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->currentUser();
        Assert::isInstanceOf($user, User::class);

        $form = $this->createForm(ChangeEmailType::class);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->get(ChangeEmailType::EMAIL)->getData();
            Assert::stringNotEmpty($email);

            // Every change can send a mail to an address of the user's choice.
            if (! $this->limiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
                $form->addError(new FormError($this->trans('change_email.too_many')));
                $status = Response::HTTP_TOO_MANY_REQUESTS;
            } else {
                try {
                    if ($this->emailChanger->change($user, $email)) {
                        $this->addFlash(Flash::Success->value, $this->trans($this->isVerificationEnabled && $user->getPendingEmail() !== null ? 'change_email.flash.sent' : 'profile.flash.updated'));

                        return $this->redirectToRoute(ShowProfile::ROUTE_NAME);
                    }

                    $form->get(ChangeEmailType::EMAIL)->addError(new FormError($this->translator->trans('solidworx_platform.email.taken', domain: 'validators')));
                } catch (TransportExceptionInterface | UntrustedLinkHostException) {
                    $form->addError(new FormError($this->trans('email_verification.flash.send_failed')));
                }
            }
        }

        return $this->render($this->template, [
            'form' => $form,
            'user' => $user,
            'is_verification_enabled' => $this->isVerificationEnabled,
        ], new Response(status: $status));
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
    }
}
