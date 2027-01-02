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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\SocialLogin;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\AccountLinker;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\GoogleProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Identity;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginException;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\DefaultInvitedUserFactory;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\RecordingMailer;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\HttpClient\MockHttpClient;
use function str_repeat;

#[CoversClass(AccountLinker::class)]
final class AccountLinkerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private RecordingMailer $mailer;

    private GoogleProvider $google;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();
        $this->mailer = new RecordingMailer();
        $this->google = new GoogleProvider(new MockHttpClient(), 'client', 'secret');
    }

    public function testAnAccountIsJoinedWhenBothSidesConfirmedTheAddress(): void
    {
        $user = $this->user();

        self::assertSame($user, $this->linker()->resolve($this->google, self::identity()));
        self::assertSame('google-1', $user->getGoogleId());
        self::assertSame(['Google can now sign in to your account'], $this->mailer->subjects());
    }

    /**
     * Otherwise anyone could sign up here with an address that is not theirs, and wait for its owner.
     */
    public function testAnAccountThatNeverConfirmedItsAddressIsNotJoined(): void
    {
        $user = $this->user(isVerified: false);

        $this->assertRefused('sign_in_first', self::identity());
        self::assertNull($user->getGoogleId());
    }

    #[DataProvider('registration')]
    public function testAnAddressTheProviderDidNotConfirmIsWorthNothing(bool $withUser): void
    {
        $user = $withUser ? $this->user() : null;

        $this->assertRefused('email_not_verified', self::identity(isEmailVerified: false));
        self::assertNull($user?->getGoogleId());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function registration(): iterable
    {
        yield 'an existing account' => [true];
        yield 'a new one' => [false];
    }

    public function testAConnectedAccountIsFoundByItsIdWhateverTheAddressIsNow(): void
    {
        $user = $this->user();
        $user->setGoogleId('google-1');
        $this->entityManager->flush();

        self::assertSame($user, $this->linker()->resolve($this->google, self::identity(email: 'renamed@example.com', isEmailVerified: false)));
    }

    /**
     * An address can move to someone else at the provider. They must not get the account with it.
     */
    public function testAnotherProviderAccountWithTheSameAddressDoesNotReplaceTheFirst(): void
    {
        $user = $this->user();
        $user->setGoogleId('google-1');
        $this->entityManager->flush();

        $this->assertRefused('sign_in_first', self::identity(id: 'google-2'));
        self::assertSame('google-1', $user->getGoogleId());
    }

    public function testADisabledAccountIsLeftAsItIs(): void
    {
        $user = $this->user();
        $user->setEnabled(false);

        self::assertSame($user, $this->linker()->resolve($this->google, self::identity()));
        self::assertNull($user->getGoogleId());
    }

    public function testSomeoneNewGetsAnAccountWithoutAPassword(): void
    {
        $user = $this->linker()->resolve($this->google, self::identity(firstName: str_repeat('a', 60)));

        self::assertSame('ada@example.com', $user->getEmail());
        self::assertSame('google-1', $user->getGoogleId());
        self::assertSame(str_repeat('a', 45), $user->getFirstName());
        self::assertSame('', $user->getPassword());
        self::assertTrue($user->isVerified());
        self::assertTrue($user->isEnabled());
    }

    public function testNobodyGetsAnAccountWhileSignUpIsOff(): void
    {
        $this->assertRefused('no_account', self::identity(), isRegistrationEnabled: false);
    }

    public function testAProviderAccountConnectsToOneUserOnly(): void
    {
        $this->user()->setGoogleId('google-1');
        $other = $this->persistUser($this->entityManager, 'grace@example.com');
        $this->entityManager->flush();

        try {
            $this->linker()->connect($other, $this->google, self::identity());
            self::fail('The account belongs to someone else.');
        } catch (SocialLoginException $exception) {
            self::assertSame('in_use', $exception->reason);
        }

        self::assertNull($other->getGoogleId());
    }

    public function testAnAccountThatNeverConfirmedItsAddressCannotConnectOne(): void
    {
        $user = $this->user(isVerified: false);

        try {
            $this->linker()->connect($user, $this->google, self::identity());
            self::fail('The owner of the address may be someone else.');
        } catch (SocialLoginException $exception) {
            self::assertSame('sign_in_first', $exception->reason);
        }

        self::assertNull($user->getGoogleId());
        self::assertSame([], $this->mailer->subjects());
    }

    public function testDisconnectingNeedsAnotherWayToSignIn(): void
    {
        $user = $this->user();
        $user->setGoogleId('google-1');

        try {
            $this->linker()->disconnect($user, $this->google);
            self::fail('The user could not sign in any more.');
        } catch (SocialLoginException $exception) {
            self::assertSame('password_needed', $exception->reason);
        }

        $user->setPassword('hash');
        $this->linker()->disconnect($user, $this->google);

        self::assertNull($user->getGoogleId());
        self::assertSame(['Google can no longer sign in to your account'], $this->mailer->subjects());
    }

    private function assertRefused(string $reason, Identity $identity, bool $isRegistrationEnabled = true): void
    {
        try {
            $this->linker($isRegistrationEnabled)->resolve($this->google, $identity);
            self::fail('Expected a refusal.');
        } catch (SocialLoginException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    private function user(bool $isVerified = true): User
    {
        $user = $this->persistUser($this->entityManager, 'ada@example.com');
        $user->setVerified($isVerified)->setEnabled(true);
        $this->entityManager->flush();

        return $user;
    }

    private static function identity(string $id = 'google-1', string $email = 'Ada@example.com', bool $isEmailVerified = true, string $firstName = 'Ada'): Identity
    {
        return new Identity($id, $email, $isEmailVerified, $firstName, 'Lovelace');
    }

    private function linker(bool $isRegistrationEnabled = true): AccountLinker
    {
        return new AccountLinker(
            $this->entityManager,
            new UserLookup($this->entityManager),
            new DefaultInvitedUserFactory(User::class),
            new AccountNotifier($this->mailer, PlatformTranslator::create(), new NullLogger(), 'notice.html.twig'),
            $isRegistrationEnabled,
        );
    }
}
