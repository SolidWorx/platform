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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass;

use Override;
use SolidWorx\Platform\PlatformBundle\Routing\LoginPageRouteLoader;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginAuthenticator;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use function is_array;
use function is_iterable;
use function is_string;

final class AuthenticationCompilerPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(LoginPageRouteLoader::class)) {
            $this->registerLoginRouteLoader($container);
        }

        if ($container->hasDefinition(SocialLoginAuthenticator::class)) {
            $firewall = $container->getParameter('solidworx_platform.security.social_login.firewall');

            if (is_string($firewall)) {
                // Signing in with a provider ends where the login form does.
                $container->getDefinition(SocialLoginAuthenticator::class)
                    ->setArgument('$successHandler', new Reference('security.authentication.success_handler.' . $firewall . '.form_login'))
                    ->setArgument('$failureHandler', new Reference('security.authentication.failure_handler.' . $firewall . '.form_login'));
            }
        }

        if ($container->hasDefinition('security.user.provider.concrete.platform_user')) {
            $definition = $container->getDefinition('security.user.provider.concrete.platform_user');
            $definition->setArgument(0, $container->getParameter('solidworx_platform.models.user'));
        }
    }

    private function registerLoginRouteLoader(ContainerBuilder $container): void
    {
        $routeLoader = $container->getDefinition(LoginPageRouteLoader::class);
        $firewalls = $container->getParameter('security.firewalls');

        if (! is_iterable($firewalls)) {
            return;
        }

        $authenticators = [];

        foreach ($firewalls as $firewall) {
            if (! is_string($firewall)) {
                continue;
            }

            if (! $container->hasDefinition('security.authenticator.form_login.' . $firewall)) {
                continue;
            }

            $authenticator = $container->getDefinition('security.authenticator.form_login.' . $firewall);
            $options = $authenticator->getArgument(4);
            if (! is_array($options)) {
                continue;
            }

            $authenticators[$firewall] = $options + [
                'remember_me_parameter' => null,
                'always_remember_me' => false,
            ];

            if ($container->hasDefinition('security.authenticator.remember_me_handler.' . $firewall)) {
                $rememberMeArguments = $container->getDefinition('security.authenticator.remember_me_handler.' . $firewall)->getArgument(3);

                if (is_array($rememberMeArguments)) {
                    $authenticators[$firewall]['remember_me_parameter'] = $rememberMeArguments['remember_me_parameter'] ?? null;
                    $authenticators[$firewall]['always_remember_me'] = $rememberMeArguments['always_remember_me'] ?? false;
                }
            }
        }

        $routeLoader->setArgument('$authenticators', new IteratorArgument($authenticators));
    }
}
