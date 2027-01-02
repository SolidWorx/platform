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

use Scheb\TwoFactorBundle\Model\Email\TwoFactorInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Email\Generator\CodeGenerator;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Email\Generator\CodeGeneratorInterface;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

class ResendTwoFactorCode extends AbstractController
{
    /**
     * The path of the resend-code endpoint.
     *
     * This is the single source of truth for the route: it is referenced both by the
     * route registered by
     * {@see \SolidWorx\Platform\PlatformBundle\Routing\LoginPageRouteLoader} and by the 2FA access-control rule in
     * {@see \SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\TwoFactorExtension::securityConfig()},
     * so the two can never drift.
     */
    public const string PATH = '/2fa/resend';

    /**
     * The route name of the resend-code endpoint (used by the 2FA Twig templates).
     */
    public const string ROUTE_NAME = '_solidworx_platform_security_two_factor_resend';

    public const string CSRF_TOKEN_ID = 'solidworx_platform_two_factor_resend';

    public function __construct(
        private readonly CodeGeneratorInterface $codeGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        if (! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('flash.session_expired', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));

            return $this->redirectToRoute('2fa_login');
        }

        $user = $this->getUser();
        assert($user instanceof TwoFactorInterface);
        assert($this->codeGenerator instanceof CodeGenerator);
        $this->codeGenerator->reSend($user);
        $this->addFlash('success', $this->translator->trans('two_factor.challenge.resent', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
        return $this->redirectToRoute('2fa_login');
    }
}
