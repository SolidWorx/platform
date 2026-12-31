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

namespace SolidWorx\Platform\PlatformBundle\Security\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Keeps every response to a signed-in user out of the browser's and any proxy's cache, so the back button
 * shows nothing after signing out. On with `platform.security.no_store`.
 *
 * A response that says it is `public` is left alone. It runs after the application's own listeners.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -900)]
final readonly class NoStoreListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;

        if (! $event->isMainRequest() || $headers->hasCacheControlDirective('public')) {
            return;
        }

        if ($this->tokenStorage->getToken()?->getUser() instanceof UserInterface) {
            $headers->set('Cache-Control', 'no-store, private');
        }
    }
}
