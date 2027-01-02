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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\RecentLogin;

use Carbon\CarbonImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Attributes\RequiresRecentLogin;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\ConfirmAccess;
use SolidWorx\Platform\PlatformBundle\Exception\RecentLoginRequiredException;
use SolidWorx\Platform\PlatformBundle\Security\RecentLogin\RecentLogin;
use SolidWorx\Platform\PlatformBundle\Security\RecentLogin\RecentLoginListener;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[CoversClass(RecentLogin::class)]
#[CoversClass(RecentLoginListener::class)]
final class RecentLoginTest extends TestCase
{
    private ProfileUser $user;

    private Request $request;

    #[Override]
    protected function setUp(): void
    {
        $this->user = new ProfileUser();
        $this->user->setEmail('ada@example.com');
        $this->request = Request::create('https://app.example.com/profile/email?tab=1');
        $this->request->setSession(new Session(new MockArraySessionStorage()));
        CarbonImmutable::setTestNow('2027-01-01 12:00:00');
    }

    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function testASignInIsRecentForAsLongAsTheLifetime(): void
    {
        self::assertFalse($this->recentLogin()->isRecent());

        $this->signIn(self::createStub(AuthenticatorInterface::class));
        self::assertTrue($this->recentLogin()->isRecent());

        CarbonImmutable::setTestNow('2027-01-01 12:14:59');
        self::assertTrue($this->recentLogin()->isRecent());

        CarbonImmutable::setTestNow('2027-01-01 12:15:00');
        self::assertFalse($this->recentLogin()->isRecent());
    }

    /**
     * The cookie proves that someone signed in on this computer days ago, not who is at it now.
     */
    public function testARememberMeCookieDoesNotCount(): void
    {
        $this->signIn(new RememberMeAuthenticator(
            self::createStub(\Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface::class),
            new \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage(),
            'REMEMBERME',
        ));

        self::assertFalse($this->recentLogin()->isRecent());
    }

    public function testTheSignInOfSomeoneElseInThisBrowserDoesNotCount(): void
    {
        $this->signIn(self::createStub(AuthenticatorInterface::class));
        $this->user = new ProfileUser();

        self::assertFalse($this->recentLogin()->isRecent());
    }

    public function testTheAttributeStopsTheController(): void
    {
        $controller = new class() {
            #[RequiresRecentLogin]
            public function __invoke(): Response
            {
                return new Response();
            }
        };
        $event = new ControllerArgumentsEvent(self::createStub(HttpKernelInterface::class), $controller, [], $this->request, HttpKernelInterface::SUB_REQUEST);

        $this->signIn(self::createStub(AuthenticatorInterface::class));
        $this->listener()->onControllerArguments($event);

        CarbonImmutable::setTestNow('2027-01-01 13:00:00');
        $this->expectException(RecentLoginRequiredException::class);
        $this->listener()->onControllerArguments($event);
    }

    public function testAControllerWithoutTheAttributeIsLeftAlone(): void
    {
        $event = new ControllerArgumentsEvent(self::createStub(HttpKernelInterface::class), static fn (): Response => new Response(), [], $this->request, HttpKernelInterface::MAIN_REQUEST);

        $this->listener()->onControllerArguments($event);

        self::assertFalse($event->isPropagationStopped());
    }

    public function testThePageIsOpenedAgainAfterwards(): void
    {
        self::assertSame('/profile/email?tab=1', $this->targetAfterRefusal());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function referers(): iterable
    {
        yield 'the page with the button' => ['https://app.example.com/profile/two-factor', '/profile/two-factor'];
        yield 'another site' => ['https://evil.example/profile', null];
        yield 'a host that starts the same' => ['https://app.example.com.evil.example/', null];
        yield 'a path that is an address' => ['https://app.example.com//evil.example', null];
        yield 'none' => ['', null];
    }

    #[DataProvider('referers')]
    public function testAnActionGoesBackToItsPageAndNeverToAnotherSite(string $referer, ?string $expected): void
    {
        $session = $this->request->getSession();
        $this->request = Request::create('https://app.example.com/_components/x/disable', 'POST', server: [
            'HTTP_REFERER' => $referer,
        ]);
        $this->request->setSession($session);

        self::assertSame($expected, $this->targetAfterRefusal());
    }

    private function targetAfterRefusal(): mixed
    {
        $event = new ExceptionEvent(self::createStub(HttpKernelInterface::class), $this->request, HttpKernelInterface::MAIN_REQUEST, new RecentLoginRequiredException());
        $this->listener()->onException($event);

        self::assertInstanceOf(RedirectResponse::class, $event->getResponse());
        self::assertSame('/profile/confirm', $event->getResponse()->getTargetUrl());

        return $this->request->getSession()->get(ConfirmAccess::SESSION_TARGET);
    }

    private function signIn(AuthenticatorInterface $authenticator): void
    {
        $user = $this->user;

        $this->listener()->onLogin(new LoginSuccessEvent(
            $authenticator,
            new SelfValidatingPassport(new UserBadge('ada@example.com', static fn (): ProfileUser => $user)),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $this->request,
            null,
            'main',
        ));
    }

    private function listener(): RecentLoginListener
    {
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/profile/confirm');

        return new RecentLoginListener($this->recentLogin(), $this->security(), $urls);
    }

    private function recentLogin(): RecentLogin
    {
        $stack = new RequestStack();
        $stack->push($this->request);

        return new RecentLogin($stack, $this->security(), 900);
    }

    private function security(): Security
    {
        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $security->method('getFirewallConfig')->willReturn(new FirewallConfig('main', 'checker'));

        return $security;
    }
}
