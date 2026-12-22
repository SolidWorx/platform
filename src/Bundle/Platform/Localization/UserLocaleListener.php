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

namespace SolidWorx\Platform\PlatformBundle\Localization;

use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Intl\Locales;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use function in_array;

/**
 * Sets the request locale from the signed-in user's `locale`.
 *
 * It runs just after the firewall (priority 8), the first point at which the user is known, so
 * everything later in the request — controllers, forms, the translator — sees it. A locale in the
 * route (`_locale`) wins, so a link to `/fr/pricing` stays French for an English-speaking user. A
 * stored locale that is no longer valid, or no longer in `framework.enabled_locales`, is ignored.
 */
#[AsEventListener(event: 'kernel.request', priority: 7)]
final readonly class UserLocaleListener
{
    /**
     * @param iterable<LocaleAwareInterface> $localeAware The services that cache the locale, such as the translator
     * @param list<string> $enabledLocales Empty means every locale is allowed
     */
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        #[AutowireIterator(tag: 'kernel.locale_aware')]
        private iterable $localeAware,
        #[Autowire(param: 'kernel.enabled_locales')]
        private array $enabledLocales = [],
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if ($request->attributes->has('_locale')) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();

        if (! $user instanceof UserPreferencesAwareInterface) {
            return;
        }

        $locale = $user->getLocale();

        if ($locale === null || ! Locales::exists($locale)) {
            return;
        }

        if ($this->enabledLocales !== [] && ! in_array($locale, $this->enabledLocales, strict: true)) {
            return;
        }

        $request->setLocale($locale);

        foreach ($this->localeAware as $service) {
            $service->setLocale($locale);
        }
    }
}
