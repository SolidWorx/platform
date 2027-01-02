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

namespace SolidWorx\Platform\PlatformBundle\Security\RecentLogin;

use SolidWorx\Platform\PlatformBundle\Attributes\RequiresRecentLogin;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\ConfirmAccess;
use SolidWorx\Platform\PlatformBundle\Exception\RecentLoginRequiredException;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * @see RequiresRecentLogin
 */
final readonly class RecentLoginListener
{
    public function __construct(
        private RecentLogin $recentLogin,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        $user = $event->getUser();

        if (! $user instanceof UserInterface || $event->getAuthenticator() instanceof RememberMeAuthenticator || ! $request->hasSession()) {
            return;
        }

        if ($this->security->getFirewallConfig($request)?->isStateless() === true) {
            return;
        }

        $this->recentLogin->confirm($request, $user);
    }

    /**
     * After Symfony's own attributes (priority 20), so that someone who may not see the page at all is
     * told that first.
     */
    #[AsEventListener(priority: 10)]
    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        if ($event->getAttributes(RequiresRecentLogin::class) !== []) {
            $this->recentLogin->require();
        }
    }

    #[AsEventListener]
    public function onException(ExceptionEvent $event): void
    {
        if (! $event->getThrowable() instanceof RecentLoginRequiredException) {
            return;
        }

        $request = $event->getRequest();
        $request->getSession()->set(ConfirmAccess::SESSION_TARGET, self::target($request));

        // For a Live Component, Live Components turns this into a redirect of the whole page.
        $event->setResponse(new RedirectResponse($this->urlGenerator->generate(ConfirmAccess::ROUTE_NAME)));
    }

    /**
     * The page to come back to. An action cannot be opened again, so that is the page its button is on.
     */
    private static function target(Request $request): ?string
    {
        if ($request->isMethodSafe() && ! $request->attributes->has('_live_component')) {
            return $request->getRequestUri();
        }

        $referer = (string) $request->headers->get('referer');
        $site = $request->getSchemeAndHttpHost();

        // Only the path, so that the header can never lead to another site.
        return str_starts_with($referer, $site . '/') && ! str_starts_with($referer, $site . '//') ? substr($referer, strlen($site)) : null;
    }
}
