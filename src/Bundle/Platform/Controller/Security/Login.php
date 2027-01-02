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

use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Twig\Extension\SocialLoginExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use function array_filter;
use function array_values;

#[AsTaggedItem(index: 'controller.service_arguments')]
final class Login extends AbstractController
{
    public function __construct(
        #[Autowire(param: 'solidworx_platform_ui.template.login')]
        private readonly string $loginTemplate,
        private readonly SocialLoginExtension $socialLoginExtension,
    ) {
    }

    public function __invoke(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        $options = $request->attributes->get('_form_login_options');

        $user = $this->getUser();
        $reAuthentication = $user instanceof User ? $authenticationUtils->getReAuthenticationAttribute() : null;
        $providers = $this->socialLoginExtension->providers($user instanceof User ? $user : null);

        if ($reAuthentication !== null) {
            // Only what this user can sign in with.
            $providers = array_values(array_filter($providers, static fn (array $provider): bool => $provider['connected']));
        }

        return $this->render($this->loginTemplate, [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'options' => $options,
            'social_login_providers' => $providers,
            // Set when a signed-in user has to sign in again, see `IS_AUTHENTICATED_RECENTLY`.
            're_authentication' => $reAuthentication,
        ]);
    }
}
