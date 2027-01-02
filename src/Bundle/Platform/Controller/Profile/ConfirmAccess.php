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

use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Form\Type\Security\ConfirmAccessType;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Security\RecentLogin\RecentLogin;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_string;

/**
 * Asks a signed-in user for their password before something sensitive, see
 * {@see \SolidWorx\Platform\PlatformBundle\Attributes\RequiresRecentLogin}.
 */
#[Route(path: self::PATH, name: self::ROUTE_NAME, methods: ['GET', 'POST'])]
#[IsGranted(attribute: 'IS_AUTHENTICATED_FULLY')]
#[WithoutTenant(onlyWithRoutePrefix: true)]
final class ConfirmAccess extends BaseController
{
    public const string PATH = '/profile/confirm';

    public const string ROUTE_NAME = 'solidworx_platform_profile_confirm_access';

    /**
     * Where to go next. In the session and not in the address, so that nobody can send a user elsewhere.
     */
    public const string SESSION_TARGET = '_solidworx_platform_confirm_access_target';

    public function __construct(
        private readonly RecentLogin $recentLogin,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'limiter.solidworx_platform_confirm_access')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(param: 'solidworx_platform.security.recent_login.template')]
        private readonly string $template,
        #[Autowire(param: 'solidworx_platform.security.reset_password.enabled')]
        private readonly bool $canResetPassword,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ($this->recentLogin->isRecent()) {
            return $this->continue($request);
        }

        $user = $this->currentUser();
        $form = $this->createForm(ConfirmAccessType::class);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $this->limiter->create($user->getId()->toRfc4122());
            $password = $form->get(ConfirmAccessType::PASSWORD)->getData();

            if (! $limit->consume()->isAccepted()) {
                $form->addError(new FormError($this->translator->trans('confirm_access.too_many', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN)));
                $status = Response::HTTP_TOO_MANY_REQUESTS;
            } elseif (is_string($password) && $this->passwordHasher->isPasswordValid($user, $password)) {
                $limit->reset();
                $this->recentLogin->confirm($request, $user);

                return $this->continue($request);
            } else {
                $form->get(ConfirmAccessType::PASSWORD)->addError(new FormError($this->translator->trans('solidworx_platform.password.current_invalid', domain: 'validators')));
            }
        }

        return $this->render($this->template, [
            'form' => $form,
            'user' => $user,
            // Someone who only signs in through a provider has no password to enter.
            'has_password' => (string) $user->getPassword() !== '',
            'can_reset_password' => $this->canResetPassword,
        ], new Response(status: $status));
    }

    private function continue(Request $request): RedirectResponse
    {
        $target = $request->getSession()->remove(self::SESSION_TARGET);

        return $this->redirect(is_string($target) ? $target : $this->generateUrl(ShowProfile::ROUTE_NAME));
    }
}
