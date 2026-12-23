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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\Permission;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\EveryMemberManagesProvider;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(TenantPermissionVoter::class)]
#[CoversClass(TenantPermissionChecker::class)]
#[CoversClass(TenantPermission::class)]
#[CoversClass(ActorToken::class)]
#[UsesClass(TenantRole::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(EveryMemberManagesProvider::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class TenantPermissionVoterTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private UserTenantRepository $memberships;

    private Tenant $tenant;

    private Tenant $otherTenant;

    /**
     * @var array<string, User>
     */
    private array $users = [];

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->memberships = new UserTenantRepository($this->createRegistry($this->em));
        $this->tenant = $this->persistTenant($this->em);
        $this->otherTenant = $this->persistTenant($this->em);

        foreach (['owner', 'admin', 'member'] as $role) {
            $this->users[$role] = $this->persistUser($this->em, $role . '@example.com');
            $this->persistMembership($this->em, $this->users[$role], $this->tenant, $role);
        }

        $this->users['deactivated'] = $this->persistUser($this->em, 'deactivated@example.com');
        $this->persistMembership($this->em, $this->users['deactivated'], $this->tenant, 'owner', deactivated: true);

        $this->users['other'] = $this->persistUser($this->em, 'other@example.com');
        $this->persistMembership($this->em, $this->users['other'], $this->otherTenant, 'owner');

        $this->users['nobody'] = $this->persistUser($this->em, 'nobody@example.com');
        $this->em->flush();
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function providePermissions(): iterable
    {
        yield 'owner views' => ['owner', TenantPermission::MEMBERS_VIEW, true];
        yield 'owner manages' => ['owner', TenantPermission::MEMBERS_MANAGE, true];
        yield 'owner invites' => ['owner', TenantPermission::INVITE, true];
        yield 'owner transfers' => ['owner', TenantPermission::OWNERSHIP_TRANSFER, true];
        yield 'admin views' => ['admin', TenantPermission::MEMBERS_VIEW, true];
        yield 'admin manages' => ['admin', TenantPermission::MEMBERS_MANAGE, true];
        yield 'admin invites' => ['admin', TenantPermission::INVITE, true];
        yield 'admin does not transfer' => ['admin', TenantPermission::OWNERSHIP_TRANSFER, false];
        yield 'member views' => ['member', TenantPermission::MEMBERS_VIEW, true];
        yield 'member does not manage' => ['member', TenantPermission::MEMBERS_MANAGE, false];
        yield 'member does not invite' => ['member', TenantPermission::INVITE, false];
        yield 'member does not transfer' => ['member', TenantPermission::OWNERSHIP_TRANSFER, false];
        yield 'a deactivated owner views nothing' => ['deactivated', TenantPermission::MEMBERS_VIEW, false];
        yield 'a deactivated owner manages nothing' => ['deactivated', TenantPermission::MEMBERS_MANAGE, false];
        yield 'a deactivated owner invites no one' => ['deactivated', TenantPermission::INVITE, false];
        yield 'a deactivated owner transfers nothing' => ['deactivated', TenantPermission::OWNERSHIP_TRANSFER, false];
        yield 'an owner of another tenant views nothing' => ['other', TenantPermission::MEMBERS_VIEW, false];
        yield 'an owner of another tenant manages nothing' => ['other', TenantPermission::MEMBERS_MANAGE, false];
        yield 'an owner of another tenant invites no one' => ['other', TenantPermission::INVITE, false];
        yield 'an owner of another tenant transfers nothing' => ['other', TenantPermission::OWNERSHIP_TRANSFER, false];
        yield 'a non-member views nothing' => ['nobody', TenantPermission::MEMBERS_VIEW, false];
    }

    #[DataProvider('providePermissions')]
    public function testEachPermissionFollowsTheRole(string $who, string $permission, bool $expected): void
    {
        $checker = $this->checker(new TenantRoles());

        $this->assertSame($expected, $checker->isGranted($this->users[$who], $permission, $this->tenant));
    }

    public function testAnotherProviderChangesTheDecision(): void
    {
        $default = $this->checker(new TenantRoles());
        $custom = $this->checker(new EveryMemberManagesProvider());

        $this->assertFalse($default->isGranted($this->users['member'], TenantPermission::INVITE, $this->tenant));
        $this->assertTrue($custom->isGranted($this->users['member'], TenantPermission::INVITE, $this->tenant));
        $this->assertTrue($custom->isGranted($this->users['member'], TenantPermission::MEMBERS_MANAGE, $this->tenant));
        $this->assertFalse($custom->isGranted($this->users['member'], TenantPermission::OWNERSHIP_TRANSFER, $this->tenant));
    }

    public function testAsksAboutTheTenantInScopeWithoutASubject(): void
    {
        $context = new TenantContext(new EventDispatcher());
        $context->setTenant($this->tenant);
        $voter = new TenantPermissionVoter($this->memberships, new TenantRoles(), $context);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new ActorToken($this->users['admin']), null, [TenantPermission::INVITE]));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new ActorToken($this->users['member']), null, [TenantPermission::INVITE]));
    }

    public function testDeniesWithoutASubjectWhenNoTenantIsInScope(): void
    {
        $voter = $this->voter(new TenantRoles());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new ActorToken($this->users['owner']), null, [TenantPermission::MEMBERS_VIEW]));
    }

    public function testAbstainsFromOtherAttributesAndSubjects(): void
    {
        $voter = $this->voter(new TenantRoles());

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new ActorToken($this->users['owner']), $this->tenant, ['TENANT_ACCESS']));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new ActorToken($this->users['owner']), new stdClass(), [TenantPermission::INVITE]));
    }

    private function checker(TenantRoleProviderInterface $roles): TenantPermissionChecker
    {
        return new TenantPermissionChecker(new AccessDecisionManager([$this->voter($roles)]));
    }

    private function voter(TenantRoleProviderInterface $roles): TenantPermissionVoter
    {
        return new TenantPermissionVoter($this->memberships, $roles, new TenantContext(new EventDispatcher()));
    }
}
