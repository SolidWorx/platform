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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Profile;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditProfile;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailChanger;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use function array_map;

#[CoversClass(EditProfile::class)]
#[UsesClass(EmailVerifier::class)]
final class EditProfileTest extends TenantOrmTestCase
{
    private User $user;

    private EntityManagerInterface $database;

    private InMemoryStorage $limits;

    /**
     * @var list<RawMessage>
     */
    private array $sent = [];

    protected function setUp(): void
    {
        $this->limits = new InMemoryStorage();
        $this->database = $this->createTenantEntityManager();
        $this->user = $this->persistUser($this->database, 'ada@example.com');
        $this->user->setVerified(verified: true);
    }

    /**
     * A form type of the application may still have the address. It follows the same rules as the page for it.
     */
    public function testAChangedEmailWaitsUntilItIsConfirmed(): void
    {
        $response = $this->submit('someone-else@example.com');

        $this->assertSame('ada@example.com', $this->user->getEmail());
        $this->assertTrue($this->user->isVerified());
        $this->assertSame('someone-else@example.com', $this->user->getPendingEmail());
        $this->assertSame(
            ['ada@example.com', 'someone-else@example.com'],
            array_map(static fn (RawMessage $message): string => $message instanceof Email ? $message->getTo()[0]->getAddress() : '', $this->sent),
        );
        $this->assertSame(Flash::Info, $response->getFlashes()[0]['type']);
    }

    public function testChangingTheAddressIsLimitedHereToo(): void
    {
        $this->submit('one@example.com');
        $this->submit('two@example.com');
        $this->sent = [];

        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->respond('three@example.com')->getStatusCode());
        $this->assertSame([], $this->sent);
    }

    public function testAFormWithAnEmailNeedsARecentSignIn(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->respond('someone-else@example.com', isRecent: false);
    }

    public function testKeepingTheSameEmailKeepsTheAccountVerified(): void
    {
        $this->submit('ada@example.com');

        $this->assertTrue($this->user->isVerified());
        $this->assertCount(0, $this->sent);
    }

    public function testWithVerificationTurnedOffAChangedEmailIsUnverifiedWithoutALink(): void
    {
        $this->submit('someone-else@example.com', withVerifier: false);

        $this->assertFalse($this->user->isVerified());
        $this->assertCount(0, $this->sent);
        $this->assertSame('someone-else@example.com', $this->user->getEmail());
    }

    /**
     * The token would otherwise carry the rejected address into the session and sign the user out.
     */
    public function testARejectedSubmissionIsUndoneOnTheSignedInUser(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('refresh')->with($this->user);
        $entityManager->expects($this->never())->method('flush');

        $response = $this->respond('someone-else@example.com', valid: false, entityManager: $entityManager);

        $this->assertSame(422, $response->getStatusCode());
    }

    private function submit(string $email, bool $withVerifier = true): RedirectResponse
    {
        $response = $this->respond($email, $withVerifier);
        $this->assertInstanceOf(RedirectResponse::class, $response);

        return $response;
    }

    private function respond(string $email, bool $withVerifier = true, bool $valid = true, ?EntityManagerInterface $entityManager = null, bool $isRecent = true): Response
    {
        $user = $this->user;

        $form = self::createStub(FormInterface::class);
        $form->method('handleRequest')->willReturnCallback(static function () use ($form, $user, $email): FormInterface {
            $user->setEmail($email);

            return $form;
        });
        $form->method('has')->willReturn(true);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn($valid);

        $formFactory = self::createStub(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);

        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/profile');

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($this->user, 'main', $this->user->getRoles()));

        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute): bool => $attribute !== 'IS_AUTHENTICATED_VERY_RECENTLY' || $isRecent);

        $container = new Container();
        $container->set('form.factory', $formFactory);
        $container->set('router', $router);
        $container->set('security.token_storage', $tokenStorage);
        $container->set('security.authorization_checker', $checker);
        $container->set('twig', new Environment(new ArrayLoader([
            'edit.html.twig' => '',
        ])));

        $controller = new EditProfile(
            $entityManager ?? $this->database,
            'edit.html.twig',
            FormType::class,
            $this->changer($withVerifier),
        );
        $container->set('translator', PlatformTranslator::create());
        $controller->setContainer($container);

        return $controller(Request::create('/profile/edit', 'POST'));
    }

    private function changer(bool $withVerifier): EmailChanger
    {
        $helper = self::createStub(VerifyEmailHelperInterface::class);
        $helper->method('generateSignature')->willReturn(
            new VerifyEmailSignatureComponents(CarbonImmutable::now()->addDays(7), 'https://app.example.com/verify?signature=x', Carbon::now()->getTimestamp()),
        );

        $mailer = new readonly class($this) implements MailerInterface {
            public function __construct(
                private EditProfileTest $test,
            ) {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->test->record($message);
            }
        };

        $users = new UserLookup($this->database);

        return new EmailChanger(
            $this->database,
            $users,
            new AccountNotifier($mailer, PlatformTranslator::create(), new NullLogger(), 'notice.html.twig'),
            new RateLimiterFactory([
                'id' => 'test',
                'policy' => 'fixed_window',
                'limit' => 2,
                'interval' => '1 hour',
            ], $this->limits),
            $withVerifier ? new EmailVerifier($helper, $mailer, $this->database, PlatformTranslator::create(), 'email.html.twig', 'Confirm', new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack()), $users) : null,
        );
    }

    public function record(RawMessage $message): void
    {
        $this->sent[] = $message;
    }
}
