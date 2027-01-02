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
use SolidWorx\Platform\PlatformBundle\Controller\Profile\ShowProfile;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\AccountLinker;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\IdentityProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Purpose;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginException;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Everything around signing in with a provider except the signing in itself, which
 * {@see \SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginAuthenticator} does before the
 * callback gets here.
 */
#[WithoutTenant]
final class SocialLoginController extends BaseController
{
    public const string START_PATH = '/social-login/{provider}';

    public const string START_ROUTE_NAME = '_solidworx_platform_social_login_start';

    public const string DISCONNECT_PATH = '/profile/social-login/{provider}/disconnect';

    public const string DISCONNECT_ROUTE_NAME = '_solidworx_platform_social_login_disconnect';

    public const string CSRF_TOKEN_ID = 'solidworx_platform_social_login';

    public function __construct(
        private readonly SocialLogin $socialLogin,
        private readonly AccountLinker $accountLinker,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform.security.social_login.firewall')]
        private readonly string $firewall,
    ) {
    }

    public function start(Request $request, string $provider): Response
    {
        $identityProvider = $this->provider($provider);

        if (! $this->isTokenValid($request)) {
            return $this->leave(Flash::Error, 'flash.session_expired');
        }

        $purpose = $this->purpose($request);

        if ($purpose === Purpose::Connect) {
            $this->denyAccessUnlessGranted('IS_AUTHENTICATED_VERY_RECENTLY');
        }

        return $this->redirect($this->socialLogin->start($request, $identityProvider, $purpose));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $identityProvider = $this->provider($provider);
        $user = $this->signedInUser();
        $purpose = $this->socialLogin->purpose($request);

        // A sign-in never gets here. Without a user, this is an old link or the session is gone.
        if (! $user instanceof User || $purpose !== Purpose::Connect) {
            return $this->leave(Flash::Error, 'social_login.error.expired');
        }

        try {
            $identity = $this->socialLogin->finish($request, $identityProvider);

            // The answer was waited for too long. It cannot be used again after another sign-in.
            if (! $this->isGranted('IS_AUTHENTICATED_VERY_RECENTLY')) {
                throw new SocialLoginException('expired');
            }

            $this->accountLinker->connect($user, $identityProvider, $identity);

            return $this->leave(Flash::Success, 'social_login.flash.connected', $identityProvider);
        } catch (SocialLoginException $exception) {
            return $this->leave(Flash::Error, 'social_login.error.' . $exception->reason);
        }
    }

    public function disconnect(Request $request, string $provider): RedirectResponse
    {
        $identityProvider = $this->provider($provider);
        $user = $this->signedInUser() ?? throw $this->createAccessDeniedException();

        if (! $this->isTokenValid($request)) {
            return $this->leave(Flash::Error, 'flash.session_expired');
        }

        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_VERY_RECENTLY');

        try {
            $this->accountLinker->disconnect($user, $identityProvider);
        } catch (SocialLoginException $exception) {
            return $this->leave(Flash::Error, 'social_login.error.' . $exception->reason);
        }

        return $this->leave(Flash::Success, 'social_login.flash.disconnected', $identityProvider);
    }

    private function purpose(Request $request): Purpose
    {
        // The login page asks for a plain sign-in, also from someone who has to sign in again.
        return $this->signedInUser() instanceof User && $request->request->getString('purpose') === Purpose::Connect->value
            ? Purpose::Connect
            : Purpose::Login;
    }

    private function signedInUser(): ?User
    {
        $user = $this->getUser();

        // Not someone who still has to pass the second step, nor one who only came back with a cookie.
        return $user instanceof User && $this->isGranted('IS_AUTHENTICATED_FULLY') ? $user : null;
    }

    private function provider(string $name): IdentityProvider
    {
        return $this->socialLogin->get($name) ?? throw $this->createNotFoundException();
    }

    private function isTokenValid(Request $request): bool
    {
        return $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'));
    }

    private function leave(Flash $type, string $message, ?IdentityProvider $provider = null): RedirectResponse
    {
        $this->addFlash($type->value, $this->translator->trans($message, [
            '%provider%' => $provider?->getLabel() ?? '',
        ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN));

        return $this->signedInUser() instanceof User ? $this->redirectToRoute(ShowProfile::ROUTE_NAME) : $this->redirectToRoute('_login_' . $this->firewall);
    }
}
