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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Exception\LastOwnerException;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberDeactivatedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberRemovedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberRoleChangedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\EveryMemberManagesProvider;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(MemberManager::class)]
#[CoversClass(MemberSeats::class)]
#[CoversClass(SeatLimitReachedException::class)]
#[CoversClass(MemberException::class)]
#[CoversClass(LastOwnerException::class)]
#[CoversClass(MemberRoleChangedEvent::class)]
#[CoversClass(MemberDeactivatedEvent::class)]
#[CoversClass(MemberRemovedEvent::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole::class)]
#[UsesClass(InvitationRepository::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class MemberManagerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private UserTenantRepository $repository;

    private MemberManager $manager;

    private EventDispatcher $dispatcher;

    private Tenant $tenant;

    private User $owner;

    private User $admin;

    private User $member;

    private UserTenant $ownerMembership;

    private UserTenant $adminMembership;

    private UserTenant $memberMembership;

    private int $seatLimit = 100;

    /**
     * @var list<object>
     */
    private array $events = [];

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->repository = new UserTenantRepository($this->createRegistry($this->em));
        $this->dispatcher = new EventDispatcher();
        $this->events = [];

        foreach ([MemberRoleChangedEvent::class, MemberDeactivatedEvent::class, MemberRemovedEvent::class] as $event) {
            $this->dispatcher->addListener($event, function (object $event): void {
                $this->events[] = $event;
            });
        }

        $this->manager = new MemberManager($this->em, $this->repository, new TenantRoles(), TenantPermissions::checker($this->repository, new TenantRoles()), $this->dispatcher, $this->seats());

        $this->tenant = $this->persistTenant($this->em);
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->admin = $this->persistUser($this->em, 'admin@example.com');
        $this->member = $this->persistUser($this->em, 'member@example.com');
        $this->ownerMembership = $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->adminMembership = $this->persistMembership($this->em, $this->admin, $this->tenant, 'admin');
        $this->memberMembership = $this->persistMembership($this->em, $this->member, $this->tenant, 'member');
        $this->em->flush();
    }

    public function testAnOwnerChangesARole(): void
    {
        $this->manager->changeRole($this->memberMembership, 'admin', $this->owner);

        $this->assertSame('admin', $this->memberMembership->getRole());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(MemberRoleChangedEvent::class, $this->events[0]);
        $this->assertSame('member', $this->events[0]->getPreviousRole());
        $this->assertSame('admin', $this->events[0]->getRole());
        $this->assertSame($this->owner, $this->events[0]->getActor());
    }

    public function testAnAdminChangesAMembersRoleButNotToOwner(): void
    {
        $this->manager->changeRole($this->memberMembership, 'admin', $this->admin);
        $this->assertSame('admin', $this->memberMembership->getRole());

        $this->expectException(MemberException::class);
        $this->manager->changeRole($this->memberMembership, 'owner', $this->admin);
    }

    public function testAnAdminCannotChangeAnOwner(): void
    {
        try {
            $this->manager->changeRole($this->ownerMembership, 'member', $this->admin);
            self::fail('An admin changed an owner.');
        } catch (MemberException $memberException) {
            $this->assertSame('members.error.not_allowed', $memberException->getTranslationKey());
        }

        $this->assertSame('owner', $this->ownerMembership->getRole());

        $this->expectException(MemberException::class);
        $this->manager->deactivate($this->ownerMembership, $this->admin);
    }

    public function testAnAdminCannotRemoveAnOwner(): void
    {
        $this->expectException(MemberException::class);
        $this->manager->remove($this->ownerMembership, $this->admin);
    }

    public function testAMemberCannotChangeAnything(): void
    {
        $this->expectException(MemberException::class);
        $this->manager->changeRole($this->adminMembership, 'member', $this->member);
    }

    public function testAnUnknownRoleIsRefused(): void
    {
        $this->expectException(MemberException::class);
        $this->manager->changeRole($this->memberMembership, 'billing', $this->owner);
    }

    public function testTheLastOwnerCannotBeDemoted(): void
    {
        $this->expectException(LastOwnerException::class);
        $this->manager->changeRole($this->ownerMembership, 'admin', $this->owner);
    }

    public function testTheLastOwnerCannotBeDeactivatedRemovedOrLeave(): void
    {
        foreach ([
            fn () => $this->manager->deactivate($this->ownerMembership, $this->owner),
            fn () => $this->manager->remove($this->ownerMembership, $this->owner),
            fn () => $this->manager->leave($this->ownerMembership),
        ] as $attempt) {
            self::assertThrows(LastOwnerException::class, $attempt, 'The last owner was lost.');
        }

        $this->assertSame('owner', $this->ownerMembership->getRole());
        $this->assertTrue($this->ownerMembership->isActive());
    }

    /**
     * Deactivated owners do not count, or a tenant could be left with an owner who cannot sign in.
     */
    public function testADeactivatedOwnerDoesNotCountAsAnOwner(): void
    {
        $second = $this->persistUser($this->em, 'second@example.com');
        $this->persistMembership($this->em, $second, $this->tenant, 'owner', deactivated: true);
        $this->em->flush();

        $this->assertSame(1, $this->repository->countActive($this->tenant, 'owner'));

        $this->expectException(LastOwnerException::class);
        $this->manager->deactivate($this->ownerMembership, $this->owner);
    }

    public function testAnOwnerCanLeaveOnceThereIsAnotherOwner(): void
    {
        $this->manager->changeRole($this->adminMembership, 'owner', $this->owner);
        $this->manager->leave($this->ownerMembership);

        $this->assertNotInstanceOf(UserTenant::class, $this->repository->findMembership($this->owner, $this->tenant));
        $this->assertInstanceOf(MemberRemovedEvent::class, $this->events[1]);
        $this->assertTrue($this->events[1]->hasLeft());
        $this->assertSame('owner', $this->events[1]->getRole());
    }

    public function testAMemberCanLeave(): void
    {
        $this->manager->leave($this->memberMembership);

        $this->assertNotInstanceOf(UserTenant::class, $this->repository->findMembership($this->member, $this->tenant));
    }

    public function testTransfersOwnership(): void
    {
        $this->manager->transferOwnership($this->adminMembership, $this->owner);

        $this->assertSame('owner', $this->adminMembership->getRole());
        $this->assertSame('admin', $this->ownerMembership->getRole());
        $this->assertCount(2, $this->events);
        $this->assertSame(1, $this->repository->countActive($this->tenant, 'owner'));
        // The former owner can now be demoted, removed or leave: there is another owner.
        $this->manager->leave($this->ownerMembership);
        $this->assertSame(1, $this->repository->countActive($this->tenant, 'owner'));
    }

    public function testOnlyAnOwnerTransfersOwnership(): void
    {
        $this->expectException(MemberException::class);
        $this->manager->transferOwnership($this->memberMembership, $this->admin);
    }

    public function testOwnershipGoesToAnActiveMemberOtherThanTheOwner(): void
    {
        $this->memberMembership->deactivate();
        $this->em->flush();

        self::assertThrows(MemberException::class, fn () => $this->manager->transferOwnership($this->memberMembership, $this->owner), 'Ownership went to a deactivated member.');

        $this->expectException(MemberException::class);
        $this->manager->transferOwnership($this->ownerMembership, $this->owner);
    }

    public function testDeactivatesAndReactivates(): void
    {
        $this->manager->deactivate($this->memberMembership, $this->admin);

        $this->assertFalse($this->memberMembership->isActive());
        $this->assertFalse($this->repository->hasAccess($this->member, $this->tenant));
        $this->assertInstanceOf(MemberDeactivatedEvent::class, $this->events[0]);

        $this->manager->reactivate($this->memberMembership, $this->admin);

        $this->assertTrue($this->memberMembership->isActive());
        $this->assertTrue($this->repository->hasAccess($this->member, $this->tenant));
    }

    /**
     * Whoever acts has to be a manager *of the tenant the membership belongs to*, so a manager of
     * another tenant can change nothing here.
     */
    public function testAnotherRoleProviderChangesWhoMayManageMembers(): void
    {
        $roles = new EveryMemberManagesProvider();
        $manager = new MemberManager($this->em, $this->repository, $roles, TenantPermissions::checker($this->repository, $roles), $this->dispatcher, $this->seats());

        // The default setup refuses a plain member; this provider makes every member a manager.
        $manager->deactivate($this->adminMembership, $this->member);

        $this->assertFalse($this->adminMembership->isActive());

        // Whoever may manage still cannot touch an owner: that rule is not a permission.
        $this->expectException(MemberException::class);
        $manager->deactivate($this->ownerMembership, $this->member);
    }

    public function testAManagerOfAnotherTenantCannotChangeThisOne(): void
    {
        $otherTenant = $this->persistTenant($this->em, 'Other');
        $stranger = $this->persistUser($this->em, 'stranger@example.com');
        $this->persistMembership($this->em, $stranger, $otherTenant, 'owner');
        $this->em->flush();

        foreach ([
            fn () => $this->manager->changeRole($this->memberMembership, 'admin', $stranger),
            fn () => $this->manager->deactivate($this->memberMembership, $stranger),
            fn () => $this->manager->remove($this->memberMembership, $stranger),
            fn () => $this->manager->transferOwnership($this->adminMembership, $stranger),
        ] as $attempt) {
            self::assertThrows(MemberException::class, $attempt, 'A manager of another tenant changed this one.');
        }

        $this->assertSame('member', $this->memberMembership->getRole());
        $this->assertTrue($this->memberMembership->isActive());
    }

    /**
     * Deactivating frees a seat. Once someone else has it, the member cannot come back over the limit.
     */
    public function testReactivatingNeedsAFreeSeat(): void
    {
        $this->seatLimit = 3;

        $this->manager->deactivate($this->memberMembership, $this->owner);
        $this->persistMembership($this->em, $this->persistUser($this->em, 'new@example.com'), $this->tenant, 'member');
        $this->em->flush();

        self::assertThrows(SeatLimitReachedException::class, fn () => $this->manager->reactivate($this->memberMembership, $this->owner), 'The seat limit was ignored.');
        $this->assertFalse($this->memberMembership->isActive());

        $this->seatLimit = 4;
        $this->manager->reactivate($this->memberMembership, $this->owner);
        $this->assertTrue($this->memberMembership->isActive());
    }

    public function testReactivatingAnActiveMemberOnAFullPlanChangesNothing(): void
    {
        $this->seatLimit = 3;

        $this->manager->reactivate($this->memberMembership, $this->owner);

        $this->assertTrue($this->memberMembership->isActive());
    }

    private function seats(): MemberSeats
    {
        $gate = self::createStub(FeatureGate::class);
        $gate->method('canUse')->willReturnCallback(fn (string $key, int $usage): bool => $key === 'members' && $usage < $this->seatLimit);

        return new MemberSeats($this->repository, new InvitationRepository($this->createRegistry($this->em)), $gate);
    }
}
