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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Localization;

use Locale;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Localization\UserLocaleListener;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Contracts\Translation\LocaleAwareInterface;

#[CoversClass(UserLocaleListener::class)]
final class UserLocaleListenerTest extends TestCase
{
    private string $defaultLocale;

    #[Override]
    protected function setUp(): void
    {
        $this->defaultLocale = Locale::getDefault();
    }

    /**
     * Request::setLocale() also sets PHP's default locale, which would leak into other tests.
     */
    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->defaultLocale);
    }

    public function testTheRequestAndTheTranslatorTakeTheUsersLocale(): void
    {
        $aware = new SpyLocaleAware();
        $request = Request::create('/');

        $this->dispatch($this->listener('pt_BR', $aware), $request);

        self::assertSame('pt_BR', $request->getLocale());
        self::assertSame(['pt_BR'], $aware->locales);
    }

    public function testAUserWithoutALocaleLeavesTheRequestAlone(): void
    {
        $request = Request::create('/');

        $this->dispatch($this->listener(null), $request);

        self::assertSame('en', $request->getLocale());
    }

    public function testAnAnonymousRequestIsLeftAlone(): void
    {
        $request = Request::create('/');

        $this->dispatch(new UserLocaleListener(new TokenStorage(), []), $request);

        self::assertSame('en', $request->getLocale());
    }

    public function testALocaleInTheRouteWins(): void
    {
        $request = Request::create('/fr/pricing');
        $request->attributes->set('_locale', 'fr');
        $request->setLocale('fr');

        $this->dispatch($this->listener('de'), $request);

        self::assertSame('fr', $request->getLocale());
    }

    public function testAnInvalidStoredLocaleIsIgnored(): void
    {
        $request = Request::create('/');

        $this->dispatch($this->listener('xx_NOPE'), $request);

        self::assertSame('en', $request->getLocale());
    }

    public function testALocaleThatIsNoLongerEnabledIsIgnored(): void
    {
        $request = Request::create('/');

        $this->dispatch($this->listener('de', enabledLocales: ['en', 'fr']), $request);

        self::assertSame('en', $request->getLocale());
    }

    public function testAnEnabledLocaleIsApplied(): void
    {
        $request = Request::create('/');

        $this->dispatch($this->listener('fr', enabledLocales: ['en', 'fr']), $request);

        self::assertSame('fr', $request->getLocale());
    }

    public function testSubRequestsAreSkipped(): void
    {
        $request = Request::create('/');
        $listener = $this->listener('de');

        $listener(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST));

        self::assertSame('en', $request->getLocale());
    }

    /**
     * @param list<string> $enabledLocales
     */
    private function listener(?string $locale, ?LocaleAwareInterface $aware = null, array $enabledLocales = []): UserLocaleListener
    {
        $user = new ClockTestUser()->setLocale($locale);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        return new UserLocaleListener($tokens, $aware instanceof LocaleAwareInterface ? [$aware] : [], $enabledLocales);
    }

    private function dispatch(UserLocaleListener $listener, Request $request): void
    {
        $listener(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
