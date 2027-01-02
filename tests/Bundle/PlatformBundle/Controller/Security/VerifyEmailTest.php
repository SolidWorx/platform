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
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use function array_keys;
use function hash;

#[CoversClass(VerifyEmail::class)]
#[CoversClass(EmailVerifier::class)]
final class VerifyEmailTest extends TenantOrmTestCase
{
    private const string PATH = 'https://app.example.com/verify';

    private EntityManagerInterface $entityManager;

    private User $user;

    private Session $session;

    private TokenStorage $tokenStorage;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();
        $this->user = $this->persistUser($this->entityManager, 'ada@example.com');
        $this->entityManager->flush();
        $this->session = new Session(new MockArraySessionStorage());
        $this->tokenStorage = new TokenStorage();
    }

    /**
     * Mail scanners and link previews open every link in an email.
     */
    public function testOpeningTheLinkChangesNothing(): void
    {
        $response = $this->open($this->linkFor('ada@example.com'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ada@example.com', $response->getContent());
        self::assertFalse($this->user->isVerified());
    }

    public function testTheButtonConfirmsTheAddressAndSignsNobodyIn(): void
    {
        $response = $this->open($this->linkFor('ada@example.com'), 'POST');

        self::assertSame('/login', $response->headers->get('Location'));
        self::assertTrue($this->user->isVerified());
        self::assertNull($this->tokenStorage->getToken());
        self::assertSame(['success'], $this->flashes());
    }

    public function testAnInvalidTokenConfirmsNothing(): void
    {
        $response = $this->open($this->linkFor('ada@example.com'), 'POST', 'wrong');

        self::assertSame(422, $response->getStatusCode());
        self::assertFalse($this->user->isVerified());
    }

    #[DataProvider('methods')]
    public function testAUsedLinkDoesNothing(string $method): void
    {
        $link = $this->linkFor('ada@example.com');
        $this->open($link, 'POST');
        $this->flashes();

        $response = $this->open($link, $method);

        self::assertSame('/login', $response->headers->get('Location'));
        self::assertSame(['info'], $this->flashes());
        self::assertNull($this->tokenStorage->getToken());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function methods(): iterable
    {
        yield 'opening it' => ['GET'];
        yield 'pressing the button' => ['POST'];
    }

    /**
     * The one in the address bar is the address of the link, so an edited one must not pass.
     */
    public function testAChangedLinkIsRefused(): void
    {
        $response = $this->open($this->linkFor('ada@example.com') . 'x', 'POST');

        self::assertSame('/login', $response->headers->get('Location'));
        self::assertFalse($this->user->isVerified());
        self::assertSame(['error'], $this->flashes());
    }

    public function testTheLinkOfANewAddressMakesItTheirs(): void
    {
        $this->user->setVerified(true);
        $this->user->setPendingEmail('new@example.com');
        $link = $this->linkFor('new@example.com');

        $this->open($link);
        self::assertSame('ada@example.com', $this->user->getEmail(), 'Opening the link must not change the address.');

        $this->open($link, 'POST');

        self::assertSame('new@example.com', $this->user->getEmail());
        self::assertNull($this->user->getPendingEmail());
        self::assertTrue($this->user->isVerified());
    }

    /**
     * Otherwise a link in an old mail could still move the account after the user changed their mind.
     */
    public function testTheLinkOfAnAddressTheUserNoLongerAsksForIsRefused(): void
    {
        $this->user->setVerified(true);
        $link = $this->linkFor('first@example.com');
        $this->user->setPendingEmail('second@example.com');

        $this->open($link, 'POST');

        self::assertSame('ada@example.com', $this->user->getEmail());
        self::assertSame('second@example.com', $this->user->getPendingEmail());
        self::assertSame(['error'], $this->flashes());
    }

    public function testANewUserCanStillConfirmTheFirstAddressAfterAskingForAnother(): void
    {
        $link = $this->linkFor('ada@example.com');
        $this->user->setPendingEmail('new@example.com');

        $this->open($link, 'POST');

        self::assertSame('ada@example.com', $this->user->getEmail());
        self::assertTrue($this->user->isVerified());
        self::assertSame('new@example.com', $this->user->getPendingEmail());
    }

    public function testAnAddressSomeoneElseTookMeanwhileIsNotTakenFromThem(): void
    {
        $this->user->setVerified(true);
        $this->user->setPendingEmail('new@example.com');
        $this->persistUser($this->entityManager, 'new@example.com');
        $this->entityManager->flush();

        $this->open($this->linkFor('new@example.com'), 'POST');

        self::assertSame('ada@example.com', $this->user->getEmail());
        self::assertNull($this->user->getPendingEmail());
        self::assertSame(['error'], $this->flashes());
    }

    private function open(string $link, string $method = 'GET', string $token = 'valid'): Response
    {
        $request = Request::create($link, $method, $method === 'POST' ? [
            '_token' => $token,
        ] : []);
        $request->setSession($this->session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getId() === VerifyEmail::CSRF_TOKEN_ID && $token->getValue() === 'valid');

        $container = new Container();
        $container->set('request_stack', $requestStack);
        $container->set('router', $this->router());
        $container->set('security.token_storage', $this->tokenStorage);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('twig', new Environment(new ArrayLoader([
            'confirm.html.twig' => '{{ email }}',
        ])));

        $verifier = new EmailVerifier(
            $this->helper(),
            self::createStub(MailerInterface::class),
            $this->entityManager,
            PlatformTranslator::create(),
            'email.html.twig',
            'Confirm',
            new EmailLinkContext($this->router(), $requestStack, null, true),
            new UserLookup($this->entityManager),
        );

        $controller = new VerifyEmail($verifier, $this->entityManager, PlatformTranslator::create(), 'main', 'confirm.html.twig');
        $controller->setContainer($container);

        return $controller($request);
    }

    private function linkFor(string $email): string
    {
        $id = $this->user->getId();

        return self::PATH . '?id=' . $id->toBase58() . '&signature=' . hash('sha256', $id->toString() . $email);
    }

    /**
     * Ties a link to one user and one address, as the bundle does.
     */
    private function helper(): VerifyEmailHelperInterface
    {
        return new class() implements VerifyEmailHelperInterface {
            /**
             * @param array<mixed> $extraParams
             */
            public function generateSignature(string $routeName, string $userId, string $userEmail, array $extraParams = []): VerifyEmailSignatureComponents
            {
                throw new LogicException('Not used.');
            }

            public function validateEmailConfirmation(string $signedUrl, string $userId, string $userEmail): void
            {
                throw new LogicException('Not used.');
            }

            public function validateEmailConfirmationFromRequest(Request $request, string $userId, string $userEmail): void
            {
                if ($request->query->getString('signature') === hash('sha256', $userId . $userEmail)) {
                    return;
                }

                throw new class() extends RuntimeException implements VerifyEmailExceptionInterface {
                    public function getReason(): string
                    {
                        return 'The link to verify your email is invalid. Please request a new link.';
                    }
                };
            }
        };
    }

    private function router(): RouterInterface
    {
        $router = self::createStub(RouterInterface::class);
        $router->method('generate')->willReturn('/login');

        return $router;
    }

    /**
     * @return list<string> the kinds of message shown, which are then gone
     */
    private function flashes(): array
    {
        /** @var list<string> */
        return array_keys($this->session->getFlashBag()->all());
    }
}
