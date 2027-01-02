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

use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUser;
use SolidWorx\Platform\PlatformBundle\Security\Registration\Registration;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The sign-up page. Off until `platform.security.registration.enabled` is true.
 *
 * It answers the same for a new address and for one that has an account, and does the same work for
 * both: {@see \SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUserHandler} finds out
 * which it is.
 */
#[WithoutTenant]
final class Register extends BaseController
{
    public const string PATH = '/register';

    public const string ROUTE_NAME = '_solidworx_platform_register';

    public const string SENT_PATH = '/register/check-email';

    public const string SENT_ROUTE_NAME = '_solidworx_platform_register_check_email';

    /**
     * @param class-string<FormTypeInterface<Registration>> $formType
     */
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly PasswordHasherFactoryInterface $hasherFactory,
        private readonly EmailLinkContext $linkContext,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'limiter.solidworx_platform_registration')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(param: 'solidworx_platform.models.user')]
        private readonly string $userClass,
        #[Autowire(param: 'solidworx_platform.security.registration.form_type')]
        private readonly string $formType,
        #[Autowire(param: 'solidworx_platform.security.registration.firewall')]
        private readonly string $firewall,
        #[Autowire(param: 'solidworx_platform.security.registration.templates.register')]
        private readonly string $template,
        #[Autowire(param: 'solidworx_platform.security.registration.templates.check_email')]
        private readonly string $sentTemplate,
        #[Autowire(param: 'solidworx_platform.security.email_verification.enabled')]
        private readonly bool $isVerificationEnabled,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ($this->getUser() instanceof UserInterface) {
            return $this->redirect('/');
        }

        // Refused up front, for every visitor alike, rather than once an account was made.
        $this->linkContext->assertRequestHostIsTrusted();

        $registration = new Registration();
        $form = $this->createForm($this->formType, $registration);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ($form->isSubmitted() && $form->isValid()) {
            if ($this->limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
                $this->bus->dispatch(new RegisterUser(
                    $registration->email,
                    $registration->firstName,
                    $registration->lastName,
                    $this->hasherFactory->getPasswordHasher($this->userClass)->hash($registration->plainPassword),
                    $request->getLocale(),
                    $registration->timezone,
                ));

                return $this->redirectToRoute(self::SENT_ROUTE_NAME);
            }

            $form->addError(new FormError($this->translator->trans('registration.too_many', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN)));
            $status = Response::HTTP_TOO_MANY_REQUESTS;
        }

        return $this->render($this->template, [
            'form' => $form,
            'login_route' => '_login_' . $this->firewall,
        ], new Response(status: $status));
    }

    public function sent(): Response
    {
        return $this->render($this->sentTemplate, [
            'login_route' => '_login_' . $this->firewall,
            'is_verification_enabled' => $this->isVerificationEnabled,
        ]);
    }
}
