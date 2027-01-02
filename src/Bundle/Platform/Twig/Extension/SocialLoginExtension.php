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

namespace SolidWorx\Platform\PlatformBundle\Twig\Extension;

use Override;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\IdentityProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use function array_map;
use function in_array;

/**
 * `social_login_providers()`: the providers people can sign in with, each with `name`, `label` and, for the
 * given user, `connected`. Empty while social login is turned off.
 */
final class SocialLoginExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?SocialLogin $socialLogin = null,
    ) {
    }

    /**
     * @return list<TwigFunction>
     */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('social_login_providers', $this->providers(...)),
        ];
    }

    /**
     * @return list<array{name: string, label: string, connected: bool}>
     */
    public function providers(?User $user = null): array
    {
        if (! $this->socialLogin instanceof SocialLogin) {
            return [];
        }

        $connected = $user instanceof User ? $this->socialLogin->connectedTo($user) : [];

        return array_map(static fn (IdentityProvider $provider): array => [
            'name' => $provider->getName(),
            'label' => $provider->getLabel(),
            'connected' => in_array($provider, $connected, strict: true),
        ], $this->socialLogin->providers());
    }
}
