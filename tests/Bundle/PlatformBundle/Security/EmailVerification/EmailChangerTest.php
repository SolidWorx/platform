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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\EmailVerification;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailChanger;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\RouterInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use function time;

#[CoversClass(EmailChanger::class)]
#[CoversClass(AccountNotifier::class)]
#[CoversClass(UserLookup::class)]
final class EmailChangerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private User $user;

    private InMemoryStorage $limits;

    /**
     * @var list<array{string, string}> the address and the template or notice of every email
     */
    private array $sent = [];

    #[Override]
    protected function setUp(): void
    {
        $this->limits = new InMemoryStorage();
        $this->entityManager = $this->createTenantEntityManager();
        $this->user = $this->persistUser($this->entityManager, 'ada@example.com');
        $this->user->setVerified(true);
        $this->entityManager->flush();
    }

    public function testTheOldAddressStaysUntilTheNewOneIsConfirmed(): void
    {
        self::assertTrue($this->changer()->change($this->user, 'New@Example.com'));

        self::assertSame('ada@example.com', $this->user->getEmail());
        self::assertTrue($this->user->isVerified());
        self::assertSame('new@example.com', $this->user->getPendingEmail());
        self::assertSame([['ada@example.com', 'email_change'], ['new@example.com', 'link']], $this->sent);
    }

    /**
     * Saying that an address is taken would tell anyone who has an account.
     */
    public function testATakenAddressLooksTheSameButItsOwnerIsTold(): void
    {
        $this->persistUser($this->entityManager, 'grace@example.com');
        $this->entityManager->flush();

        self::assertTrue($this->changer()->change($this->user, 'GRACE@example.com'));

        self::assertSame('ada@example.com', $this->user->getEmail());
        self::assertSame('grace@example.com', $this->user->getPendingEmail());
        self::assertSame([['ada@example.com', 'email_change'], ['grace@example.com', 'email_taken']], $this->sent);
    }

    public function testAskingForTheCurrentAddressDropsTheChange(): void
    {
        $this->user->setPendingEmail('new@example.com');

        self::assertTrue($this->changer()->change($this->user, 'Ada@example.com'));

        self::assertNull($this->user->getPendingEmail());
        self::assertTrue($this->user->isVerified());
        self::assertSame([], $this->sent);
    }

    /**
     * An address nobody confirmed may belong to a stranger, who should not get mail about this account.
     */
    public function testAnUnconfirmedOldAddressGetsNoNotice(): void
    {
        $this->user->setVerified(false);

        $this->changer()->change($this->user, 'new@example.com');

        self::assertSame([['new@example.com', 'link']], $this->sent);
    }

    public function testWithoutVerificationTheAddressChangesAtOnceAndIsNotVerified(): void
    {
        self::assertTrue($this->changer(withVerifier: false)->change($this->user, 'new@example.com'));

        self::assertSame('new@example.com', $this->user->getEmail());
        self::assertFalse($this->user->isVerified());
        self::assertSame([], $this->sent);
    }

    /**
     * Here and not in a controller, so that no form can skip it.
     */
    public function testEveryChangeCountsTowardsTheLimit(): void
    {
        $this->changer()->change($this->user, 'one@example.com');
        $this->changer()->change($this->user, 'two@example.com');
        $this->sent = [];

        try {
            $this->changer()->change($this->user, 'three@example.com');
            self::fail('Expected a refusal.');
        } catch (RateLimitExceededException) {
            self::assertSame([], $this->sent);
            self::assertSame('two@example.com', $this->user->getPendingEmail());
        }
    }

    public function testWithoutVerificationATakenAddressIsRefused(): void
    {
        $this->persistUser($this->entityManager, 'grace@example.com');
        $this->entityManager->flush();

        self::assertFalse($this->changer(withVerifier: false)->change($this->user, 'Grace@example.com'));
        self::assertSame('ada@example.com', $this->user->getEmail());
    }

    private function changer(bool $withVerifier = true): EmailChanger
    {
        $mailer = self::createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
            self::assertInstanceOf(TemplatedEmail::class, $message);
            $notice = $message->getContext()['notice'] ?? 'link';
            self::assertIsString($notice);
            $this->sent[] = [$message->getTo()[0]->getAddress(), $notice];
        });

        $helper = self::createStub(VerifyEmailHelperInterface::class);
        $helper->method('generateSignature')->willReturn(new VerifyEmailSignatureComponents(new DateTimeImmutable('+7 days'), 'https://app.example.com/verify', time()));

        $users = new UserLookup($this->entityManager);

        return new EmailChanger(
            $this->entityManager,
            $users,
            new AccountNotifier($mailer, PlatformTranslator::create(), new NullLogger(), 'notice.html.twig'),
            new RateLimiterFactory([
                'id' => 'test',
                'policy' => 'fixed_window',
                'limit' => 2,
                'interval' => '1 hour',
            ], $this->limits),
            $withVerifier ? new EmailVerifier(
                $helper,
                $mailer,
                $this->entityManager,
                PlatformTranslator::create(),
                'email.html.twig',
                'Confirm',
                new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack()),
                $users,
            ) : null,
        );
    }
}
