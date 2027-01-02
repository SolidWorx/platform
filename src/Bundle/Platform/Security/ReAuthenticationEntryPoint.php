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

namespace SolidWorx\Platform\PlatformBundle\Security;

use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\EntryPoint\ReAuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use function str_starts_with;

/**
 * Sends a user who signed in too long ago to the login page, as Symfony does for `IS_AUTHENTICATED_RECENTLY`
 * and `IS_AUTHENTICATED_VERY_RECENTLY`, and brings them back to the page they were on.
 *
 * Symfony only remembers a page that was opened. An action, such as a button or a Live Component, cannot be
 * opened again, so for those this remembers the page the button is on.
 */
final readonly class ReAuthenticationEntryPoint implements ReAuthenticationEntryPointInterface
{
    use TargetPathTrait;

    private const string FIREWALL = 'main';

    public function __construct(
        #[Autowire(service: 'security.authenticator.form_login.' . self::FIREWALL)]
        private ReAuthenticationEntryPointInterface $formLogin,
    ) {
    }

    #[Override]
    public function startReAuthentication(Request $request, TokenInterface $token): Response
    {
        if ($request->hasSession() && (! $request->isMethodSafe() || $request->isXmlHttpRequest())) {
            $session = $request->getSession();
            $referer = (string) $request->headers->get('referer');

            // Never another site. Without a page to go back to, an older one must not be used either.
            if (str_starts_with($referer, $request->getSchemeAndHttpHost() . '/')) {
                $this->saveTargetPath($session, self::FIREWALL, $referer);
            } else {
                $this->removeTargetPath($session, self::FIREWALL);
            }
        }

        return $this->formLogin->startReAuthentication($request, $token);
    }
}
