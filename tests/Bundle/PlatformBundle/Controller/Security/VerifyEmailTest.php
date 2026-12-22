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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RouterInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

#[CoversClass(VerifyEmail::class)]
#[UsesClass(EmailVerifier::class)]
#[UsesClass(EmailLinkContext::class)]
final class VerifyEmailTest extends TestCase
{
    private ProfileUser $user;

    private Request $request;

    private int $logins = 0;

    protected function setUp(): void
    {
        $this->user = new ProfileUser();
        $this->user->setEmail('ada@example.com');

        $this->request = Request::create('https://app.example.com/verify', 'GET', [
            'id' => $this->user->getId()->toBase58(),
        ]);
        $this->request->setSession(new Session(new MockArraySessionStorage()));
    }

    public function testVerifiesTheUserAndSignsThemIn(): void
    {
        $response = $this->verify();

        self::assertTrue($this->user->isVerified());
        self::assertSame(1, $this->logins);
        self::assertSame('/', $response->getTargetUrl());
    }

    /**
     * The link is valid for days and sits in a mailbox. Once used, it must not sign anyone in
     * again.
     */
    public function testAUsedLinkDoesNotSignAnyoneIn(): void
    {
        $this->verify();
        $response = $this->verify();

        self::assertSame(1, $this->logins);
        self::assertSame('/login', $response->getTargetUrl());
        self::assertArrayHasKey('info', $this->flashes());
    }

    private function verify(): RedirectResponse
    {
        $requestStack = new RequestStack();
        $requestStack->push($this->request);

        $router = self::createStub(RouterInterface::class);
        $router->method('generate')->willReturn('/login');

        $container = new Container();
        $container->set('request_stack', $requestStack);
        $container->set('router', $router);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($this->user);

        $security = self::createStub(Security::class);
        $security->method('login')->willReturnCallback(function (): null {
            ++$this->logins;

            return null;
        });

        $verifier = new EmailVerifier(
            $this->helper(),
            self::createStub(MailerInterface::class),
            $entityManager,
            PlatformTranslator::create(),
            'email.html.twig',
            'Confirm',
            new EmailLinkContext(self::createStub(RouterInterface::class), $requestStack, null, true),
        );

        $controller = new VerifyEmail($verifier, $entityManager, $security, PlatformTranslator::create(), 'main');
        $controller->setContainer($container);

        $response = $controller($this->request);
        self::assertInstanceOf(RedirectResponse::class, $response);

        return $response;
    }

    /**
     * A helper that accepts every link, as the signature is the bundle's concern.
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
            }

            public function validateEmailConfirmationFromRequest(Request $request, string $userId, string $userEmail): void
            {
            }
        };
    }

    /**
     * @return array<string, list<string>>
     */
    private function flashes(): array
    {
        $session = $this->request->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);

        /** @var array<string, list<string>> */
        return $session->getFlashBag()->all();
    }
}
