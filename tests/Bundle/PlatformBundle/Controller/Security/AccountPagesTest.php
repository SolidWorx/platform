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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Security;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\ConfirmAccess;
use SolidWorx\Platform\PlatformBundle\Controller\Security\Register;
use SolidWorx\Platform\PlatformBundle\Controller\Security\SocialLoginController;
use SolidWorx\Platform\PlatformBundle\Exception\RecentLoginRequiredException;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ChangeEmailType;
use SolidWorx\Platform\PlatformBundle\Form\Type\Security\ConfirmAccessType;
use SolidWorx\Platform\PlatformBundle\Form\Type\Security\RegistrationType;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\RecentLogin\RecentLogin;
use SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUser;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\AccountLinker;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Identity;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\IdentityProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Purpose;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\DefaultInvitedUserFactory;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Security\ResetPassword\ResetPasswordTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\RecordingMailer;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Profile\ProfileTestKernel;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use function is_array;

/**
 * Signing up, confirming who you are and connecting a provider, on the real templates and forms.
 */
#[CoversClass(Register::class)]
#[CoversClass(SocialLoginController::class)]
#[CoversClass(ConfirmAccess::class)]
final class AccountPagesTest extends ResetPasswordTestCase implements MessageBusInterface
{
    /**
     * @var list<object>
     */
    private array $dispatched = [];

    private InMemoryStorage $limits;

    private PasswordHasherFactory $hashers;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->limits = new InMemoryStorage();
        $this->hashers = new PasswordHasherFactory([
            ProfileUser::class => [
                'algorithm' => 'bcrypt',
                'cost' => 4,
            ],
        ]);
    }

    #[Override]
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->dispatched[] = $message;

        return Envelope::wrap($message);
    }

    public function testTheSignUpPageOffersTheFormTheProvidersAndTheWayBack(): void
    {
        $html = (string) $this->register()->getContent();

        self::assertStringContainsString('name="registration[email]"', $html);
        self::assertStringContainsString('action="/social-login/google"', $html);
        self::assertStringContainsString('href="/login"', $html);
    }

    public function testSigningUpHandsOverAHashAndNeverThePassword(): void
    {
        $response = $this->register($this->registration());

        self::assertSame(Register::SENT_PATH, $response->headers->get('Location'));
        self::assertCount(1, $this->dispatched);
        $message = $this->dispatched[0];
        self::assertInstanceOf(RegisterUser::class, $message);
        self::assertSame('ada@lovelace.dev', $message->email);
        self::assertTrue($this->hashers->getPasswordHasher(ProfileUser::class)->verify($message->hashedPassword, 'a long enough phrase'));
    }

    public function testAWeakPasswordOrAnUnknownTimezoneIsRefused(): void
    {
        self::assertSame(422, $this->register($this->registration([
            'plainPassword' => 'short',
        ]))->getStatusCode());
        self::assertSame(422, $this->register($this->registration([
            'timezone' => 'Nowhere/Land',
        ]))->getStatusCode());
        self::assertSame([], $this->dispatched);
    }

    public function testSignUpsFromOneNetworkAreLimited(): void
    {
        $this->register($this->registration());
        $this->register($this->registration());

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->register($this->registration())->getStatusCode());
        self::assertCount(2, $this->dispatched);
    }

    public function testThePageAfterwardsSaysNothingAboutAnAccount(): void
    {
        $this->push(Request::create(Register::SENT_PATH));

        self::assertStringContainsString('We sent an email to the address you entered.', (string) $this->registerController()->sent()->getContent());
    }

    public function testConfirmingWithThePassword(): void
    {
        $this->user->setPassword($this->hashers->getPasswordHasher(ProfileUser::class)->hash('right'));
        $this->user->setGoogleId('google-1');

        $html = (string) $this->confirm()->getContent();
        self::assertStringContainsString('name="confirm_access[password]"', $html);
        self::assertStringContainsString('name="purpose" value="confirm"', $html, 'A connected provider can confirm it too.');

        self::assertSame(422, $this->confirm('wrong')->getStatusCode());
        self::assertSame('/profile', $this->confirm('right')->headers->get('Location'));
    }

    public function testGuessingThePasswordIsLimited(): void
    {
        $this->user->setPassword($this->hashers->getPasswordHasher(ProfileUser::class)->hash('right'));

        $this->confirm('wrong');
        $this->confirm('wrong');

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->confirm('right')->getStatusCode());
    }

    public function testSomeoneWithoutAPasswordIsNotAskedForOne(): void
    {
        $html = (string) $this->confirm()->getContent();

        self::assertStringNotContainsString('name="confirm_access[password]"', $html);
        self::assertStringNotContainsString('name="purpose"', $html, 'Google is not connected.');
    }

    public function testTheEmailPageShowsTheAddressThatWaits(): void
    {
        $this->user->setPendingEmail('new@example.com');
        $this->push(Request::create('/profile/email'));

        $html = $this->service('twig', Environment::class)->render('@SolidWorxPlatform/Profile/change_email.html.twig', [
            'form' => $this->service(ProfileTestKernel::FORM_FACTORY, FormFactoryInterface::class)->create(ChangeEmailType::class)->createView(),
            'user' => $this->user,
            'is_verification_enabled' => true,
        ]);

        self::assertStringContainsString('new@example.com', $html);
        self::assertStringContainsString('name="change_email[email]"', $html);
    }

    public function testStartingNeedsAToken(): void
    {
        $response = $this->social(isSignedIn: false)->start($this->post('no'), 'google');

        self::assertSame('/login', $response->headers->get('Location'));
        self::assertNull($this->socialLogin()->purpose($this->push(Request::create('/'))));
    }

    public function testAVisitorSignsInAndNothingElse(): void
    {
        $response = $this->social(isSignedIn: false)->start($this->post('token', [
            'purpose' => 'connect',
        ]), 'google');

        self::assertSame('https://provider.example/start', $response->headers->get('Location'));
        self::assertSame(Purpose::Login, $this->socialLogin()->purpose($this->push(Request::create('/'))));
    }

    public function testConnectingNeedsARecentSignIn(): void
    {
        $this->expectException(RecentLoginRequiredException::class);

        $this->social()->start($this->post('token'), 'google');
    }

    public function testConnectingAndDisconnecting(): void
    {
        $this->confirmedAMomentAgo();
        $this->user->setPassword('hash');
        $this->user->setVerified(verified: true);

        $this->social()->start($this->post('token'), 'google');
        self::assertSame('/profile', $this->social()->callback($this->answer(), 'google')->headers->get('Location'));
        self::assertSame('google-1', $this->user->getGoogleId());

        $this->social()->disconnect($this->post('token'), 'google');
        self::assertNull($this->user->getGoogleId());
        self::assertSame(['Google is connected. You can use it to sign in from now on.', 'Google is no longer connected.'], $this->flashes()['success']);
    }

    public function testOnlyTheConnectedAccountConfirmsWhoYouAre(): void
    {
        $this->user->setGoogleId('another');
        $this->social()->start($this->post('token', [
            'purpose' => 'confirm',
        ]), 'google');
        self::assertSame('/profile', $this->social()->callback($this->answer(), 'google')->headers->get('Location'));
        self::assertFalse($this->recentLogin()->isRecent());

        $this->user->setGoogleId('google-1');
        $this->social()->start($this->post('token', [
            'purpose' => 'confirm',
        ]), 'google');
        self::assertSame(ConfirmAccess::PATH, $this->social()->callback($this->answer(), 'google')->headers->get('Location'));
        self::assertTrue($this->recentLogin()->isRecent());
    }

    public function testACallbackNobodyAskedForChangesNothing(): void
    {
        $this->confirmedAMomentAgo();

        self::assertSame('/profile', $this->social()->callback($this->answer(), 'google')->headers->get('Location'));
        self::assertNull($this->user->getGoogleId());
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    private function registration(array $fields = []): array
    {
        return [
            ...[
                'firstName' => 'Ada',
                'lastName' => 'Lovelace',
                // The addresses of example.com count as throwaway.
                'email' => 'ada@lovelace.dev',
                'plainPassword' => 'a long enough phrase',
                'timezone' => 'Africa/Johannesburg',
                '_token' => $this->csrfToken(RegistrationType::class),
            ],
            ...$fields,
        ];
    }

    /**
     * @param array<string, string> $fields
     */
    private function register(array $fields = []): Response
    {
        return $this->registerController()($this->push($fields === [] ? Request::create(Register::PATH) : Request::create(Register::PATH, 'POST', [
            'registration' => $fields,
        ])));
    }

    private function registerController(): Register
    {
        $controller = new Register(
            $this,
            $this->hashers,
            new EmailLinkContext($this->service('router', RouterInterface::class), $this->service('request_stack', RequestStack::class), null, true),
            PlatformTranslator::create(),
            $this->limiter(),
            ProfileUser::class,
            RegistrationType::class,
            'main',
            '@SolidWorxPlatform/Registration/register.html.twig',
            '@SolidWorxPlatform/Registration/check_email.html.twig',
            true,
        );
        $this->wireFor($controller, isSignedIn: false);

        return $controller;
    }

    private function confirm(?string $password = null): Response
    {
        $token = $this->csrfToken(ConfirmAccessType::class);
        $request = $this->push($password === null ? Request::create(ConfirmAccess::PATH) : Request::create(ConfirmAccess::PATH, 'POST', [
            'confirm_access' => [
                'password' => $password,
                '_token' => $token,
            ],
        ]));

        $controller = new ConfirmAccess(
            $this->recentLogin(),
            new UserPasswordHasher($this->hashers),
            PlatformTranslator::create(),
            $this->limiter(),
            '@SolidWorxPlatform/Profile/confirm_access.html.twig',
            true,
        );
        $this->wireFor($controller);

        return $controller($request);
    }

    private function social(bool $isSignedIn = true): SocialLoginController
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $users = self::createStub(UserLookup::class);

        $controller = new SocialLoginController(
            $this->socialLogin(),
            new AccountLinker(
                $entityManager,
                $users,
                new DefaultInvitedUserFactory(ProfileUser::class),
                new AccountNotifier(new RecordingMailer(), PlatformTranslator::create(), new NullLogger(), 'notice.html.twig'),
                true,
            ),
            $this->recentLogin(),
            PlatformTranslator::create(),
            'main',
        );
        $this->wireFor($controller, $isSignedIn);

        return $controller;
    }

    private function socialLogin(): SocialLogin
    {
        $provider = self::createStub(IdentityProvider::class);
        $provider->method('getName')->willReturn('google');
        $provider->method('getLabel')->willReturn('Google');
        $provider->method('getUserProperty')->willReturn('googleId');
        $provider->method('getAuthorizationUrl')->willReturn('https://provider.example/start');
        $provider->method('getUserId')->willReturnCallback(static fn (ProfileUser $user): ?string => $user->getGoogleId());
        $provider->method('setUserId')->willReturnCallback(static function (ProfileUser $user, ?string $id): void {
            $user->setGoogleId($id);
        });
        $provider->method('fetchIdentity')->willReturn(new Identity('google-1', 'ada@example.com', true));

        return new SocialLogin([$provider], $this->service('router', RouterInterface::class));
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(string $token, array $fields = []): Request
    {
        return $this->push(Request::create('/social-login/google', 'POST', [
            '_token' => $token,
            ...$fields,
        ]));
    }

    private function answer(): Request
    {
        $attempt = $this->session->get('_solidworx_platform_social_login');

        return $this->push(Request::create('/social-login/google/callback', 'GET', [
            'state' => is_array($attempt) ? $attempt['state'] : 'none',
            'code' => 'code',
        ]));
    }

    private function confirmedAMomentAgo(): void
    {
        $this->recentLogin()->confirm($this->push(Request::create('/')), $this->user);
    }

    private function recentLogin(): RecentLogin
    {
        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        return new RecentLogin($this->service('request_stack', RequestStack::class), $security, 900);
    }

    private function limiter(): RateLimiterFactory
    {
        return new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 2,
            'interval' => '1 hour',
        ], $this->limits);
    }

    private function wireFor(BaseController $controller, bool $isSignedIn = true): void
    {
        $tokens = new TokenStorage();

        if ($isSignedIn) {
            $tokens->setToken(new UsernamePasswordToken($this->user, 'main', $this->user->getRoles()));
        }

        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($isSignedIn);

        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getValue() === 'token');

        $container = new Container();
        $container->set('request_stack', $this->service('request_stack', RequestStack::class));
        $container->set('form.factory', $this->service(ProfileTestKernel::FORM_FACTORY, FormFactoryInterface::class));
        $container->set('twig', $this->service('twig', Environment::class));
        $container->set('router', $this->service('router', RouterInterface::class));
        $container->set('security.token_storage', $tokens);
        $container->set('security.authorization_checker', $checker);
        $container->set('security.csrf.token_manager', $csrf);

        $controller->setContainer($container);
    }
}
