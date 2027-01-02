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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\Registration;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUser;
use SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUserHandler;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\DefaultInvitedUserFactory;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\RecordingMailer;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\Translation\LocaleSwitcher;

#[CoversClass(RegisterUserHandler::class)]
final class RegisterUserHandlerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private RecordingMailer $mailer;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();
        $this->mailer = new RecordingMailer();
    }

    public function testTheNewUserCanSignInButHasNotConfirmedTheAddress(): void
    {
        $this->signUp();

        $user = new UserLookup($this->entityManager)->byEmail('ada@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isEnabled());
        self::assertFalse($user->isVerified());
        self::assertSame('the-hash', $user->getPassword());
        self::assertSame('Africa/Johannesburg', $user->getTimezone());
        self::assertSame([], $this->mailer->subjects(), 'The verification link is sent by its own listener.');
    }

    public function testATakenAddressKeepsItsPasswordAndItsOwnerIsTold(): void
    {
        $user = $this->persistUser($this->entityManager, 'ada@example.com');
        $user->setPassword('old')->setEnabled(true);
        $this->entityManager->flush();

        $this->signUp();

        self::assertSame('old', $user->getPassword());
        self::assertSame(1, (int) $this->entityManager->createQuery('SELECT COUNT(u.id) FROM ' . User::class . ' u')->getSingleScalarResult());
        self::assertSame(['You already have an account'], $this->mailer->subjects());
    }

    public function testADisabledUserIsNotToldToSignIn(): void
    {
        $this->persistUser($this->entityManager, 'ada@example.com');
        $this->entityManager->flush();

        $this->signUp();

        self::assertSame([], $this->mailer->subjects());
    }

    private function signUp(): void
    {
        $handler = new RegisterUserHandler(
            $this->entityManager,
            new UserLookup($this->entityManager),
            new DefaultInvitedUserFactory(User::class),
            new AccountNotifier($this->mailer, PlatformTranslator::create(), new NullLogger(), 'notice.html.twig'),
            new LocaleSwitcher('en', []),
        );

        $handler(new RegisterUser('ADA@example.com', 'Ada', 'Lovelace', 'the-hash', 'en', 'Africa/Johannesburg'));
    }
}
