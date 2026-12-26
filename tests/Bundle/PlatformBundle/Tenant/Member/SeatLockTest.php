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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\Member;

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * The lock itself can only be seen with two connections, so on SQLite, in memory, that test is skipped.
 * CI runs it on MySQL and PostgreSQL with `PLATFORM_TEST_DATABASE_URL`.
 */
#[CoversClass(UserTenantRepository::class)]
#[CoversClass(InvitationManager::class)]
#[CoversClass(MemberManager::class)]
final class SeatLockTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private UserTenantRepository $memberships;

    private Tenant $tenant;

    private User $owner;

    private User $invited;

    private UserTenant $deactivated;

    private Invitation $open;

    private Invitation $expired;

    private bool $seatFree = true;

    private ?bool $countedInTransaction = null;

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->memberships = new UserTenantRepository($this->createRegistry($this->em));
        $this->seatFree = true;
        $this->countedInTransaction = null;

        $this->tenant = $this->persistTenant($this->em, 'Acme');
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->invited = $this->persistUser($this->em, 'invited@example.com');
        $former = $this->persistUser($this->em, 'former@example.com');
        $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->deactivated = $this->persistMembership($this->em, $former, $this->tenant, 'member', deactivated: true);
        $this->open = new Invitation($this->tenant, 'invited@example.com', 'member', 'open', $this->owner, CarbonImmutable::now()->addDay());
        $this->expired = new Invitation($this->tenant, 'expired@example.com', 'member', 'expired', $this->owner, CarbonImmutable::now()->subDay());
        $this->em->persist($this->open);
        $this->em->persist($this->expired);
        $this->em->flush();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWhatTakesASeat(): iterable
    {
        yield 'inviting' => ['invite'];
        yield 'sending an expired invitation again' => ['resend'];
        yield 'reactivating a member' => ['reactivate'];
    }

    #[DataProvider('provideWhatTakesASeat')]
    public function testSeatsAreCountedInTheTransactionThatTakesOne(string $action): void
    {
        $this->perform($action);

        $this->assertTrue($this->countedInTransaction);
        $this->assertFalse($this->em->getConnection()->isTransactionActive());
    }

    /**
     * A refusal is an answer to show the user, on a page that still has to query.
     */
    #[DataProvider('provideWhatTakesASeat')]
    public function testARefusalLeavesTheEntityManagerUsable(string $action): void
    {
        $this->seatFree = false;

        self::assertThrows(SeatLimitReachedException::class, fn () => $this->perform($action));

        $this->assertTrue($this->em->isOpen());
        $this->assertFalse($this->em->getConnection()->isTransactionActive());
        $this->assertSame(1, $this->memberships->countActive($this->tenant));
    }

    #[DataProvider('provideWhatTakesASeat')]
    public function testWaitsForAnotherRequestThatHoldsTheTenant(string $action): void
    {
        $this->assertWaits($action);
    }

    public function testAcceptingWaitsForAnotherRequestThatHoldsTheTenant(): void
    {
        $this->assertWaits('accept');
    }

    public function testAnInvitationRevokedSinceItWasLoadedIsNotAccepted(): void
    {
        $this->em->getConnection()->executeStatement('UPDATE platform_tenant_invitation SET revoked_at = expires_at');

        self::assertThrows(MemberException::class, fn () => $this->perform('accept'));

        $this->assertSame(1, $this->memberships->countActive($this->tenant));
    }

    private function assertWaits(string $action): void
    {
        $connection = $this->em->getConnection();
        $platform = $connection->getDatabasePlatform();

        if ($platform instanceof SQLitePlatform) {
            self::markTestSkipped('SQLite has no row locks.');
        }

        $connection->executeStatement($platform instanceof PostgreSQLPlatform ? "SET lock_timeout = '500ms'" : 'SET innodb_lock_wait_timeout = 1');

        $other = $this->openConnection();
        $other->beginTransaction();
        $other->executeQuery('SELECT id FROM platform_tenant FOR UPDATE')->fetchAllAssociative();

        try {
            self::assertThrows(DriverException::class, fn () => $this->perform($action), 'It did not wait for the lock.');
            $this->assertNull($this->countedInTransaction, 'Seats were counted before the lock was held.');
        } finally {
            $other->rollBack();
            $other->close();
        }

        $this->perform($action);
    }

    private function perform(string $action): void
    {
        match ($action) {
            'invite' => $this->invitations()->invite($this->tenant, 'new@example.com', 'member', $this->owner),
            'resend' => $this->invitations()->resend($this->expired, $this->owner),
            'accept' => $this->invitations()->accept($this->open, $this->invited),
            default => new MemberManager($this->em, $this->memberships, new TenantRoles(), TenantPermissions::checker($this->memberships, new TenantRoles()), new EventDispatcher(), $this->seats())->reactivate($this->deactivated, $this->owner),
        };
    }

    private function seats(): MemberSeats
    {
        $gate = self::createStub(FeatureGate::class);
        $gate->method('canUse')->willReturnCallback(function (): bool {
            $this->countedInTransaction = $this->em->getConnection()->isTransactionActive();

            return $this->seatFree;
        });

        return new MemberSeats($this->memberships, new InvitationRepository($this->createRegistry($this->em)), $gate);
    }

    private function invitations(): InvitationManager
    {
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/invitation/token');

        return new InvitationManager(
            $this->em,
            new InvitationRepository($this->createRegistry($this->em)),
            $this->memberships,
            new TenantRoles(),
            TenantPermissions::checker($this->memberships, new TenantRoles()),
            new InvitationTokens('secret'),
            new InvitationMailer(self::createStub(MailerInterface::class), PlatformTranslator::create(), new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack(), '', true), $urls, '@SolidWorxPlatform/Invitation/email.html.twig', null),
            $this->seats(),
            new EventDispatcher(),
            new NullLogger(),
            UserTenant::class,
            604800,
        );
    }
}
