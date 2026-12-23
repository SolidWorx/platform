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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantChoice;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;

#[CoversClass(UserTenantRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(TenantChoice::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class UserTenantRepositoryTest extends TenantOrmTestCase
{
    public function testAnActiveMemberHasAccess(): void
    {
        $em = $this->createTenantEntityManager();
        $tenant = $this->persistTenant($em);
        $user = $this->persistUser($em, 'a@example.com');
        $this->persistMembership($em, $user, $tenant, 'member');
        $em->flush();

        $repository = new UserTenantRepository($this->createRegistry($em));

        $this->assertTrue($repository->hasAccess($user, $tenant));
        $this->assertSame('member', $repository->findRole($user, $tenant));
    }

    /**
     * A deactivated member keeps the row, but cannot enter the workspace: `TENANT_ACCESS` rides on
     * `hasAccess()`, and so do the switch check and the write guard.
     */
    public function testADeactivatedMemberHasNoAccess(): void
    {
        $em = $this->createTenantEntityManager();
        $tenant = $this->persistTenant($em);
        $other = $this->persistTenant($em, 'Other');
        $user = $this->persistUser($em, 'a@example.com');
        $this->persistMembership($em, $user, $tenant, 'owner', deactivated: true);
        $this->persistMembership($em, $user, $other, 'member');
        $em->flush();

        $repository = new UserTenantRepository($this->createRegistry($em));

        $this->assertFalse($repository->hasAccess($user, $tenant));
        $this->assertNull($repository->findRole($user, $tenant));
        $this->assertSame(1, $repository->countTenantsForUser($user));
        $this->assertSame(['Other'], array_map(static fn (TenantChoice $choice): string => $choice->name, $repository->findTenantsForUser($user)));
        // The row is still there, to be reactivated.
        $this->assertNotNull($repository->findMembership($user, $tenant));
    }

    public function testAMembershipIsOnlyFoundInItsOwnTenant(): void
    {
        $em = $this->createTenantEntityManager();
        $tenant = $this->persistTenant($em);
        $other = $this->persistTenant($em, 'Other');
        $user = $this->persistUser($em, 'a@example.com');
        $membership = $this->persistMembership($em, $user, $tenant, 'member');
        $em->flush();

        $repository = new UserTenantRepository($this->createRegistry($em));

        $this->assertSame($membership, $repository->findInTenant($membership->getId(), $tenant));
        $this->assertNull($repository->findInTenant($membership->getId(), $other));
    }

    public function testCountsActiveMembersByRole(): void
    {
        $em = $this->createTenantEntityManager();
        $tenant = $this->persistTenant($em);
        $this->persistMembership($em, $this->persistUser($em, 'a@example.com'), $tenant, 'owner');
        $this->persistMembership($em, $this->persistUser($em, 'b@example.com'), $tenant, 'owner', deactivated: true);
        $this->persistMembership($em, $this->persistUser($em, 'c@example.com'), $tenant, 'member');
        $em->flush();

        $repository = new UserTenantRepository($this->createRegistry($em));

        $this->assertSame(2, $repository->countActive($tenant));
        $this->assertSame(1, $repository->countActive($tenant, 'owner'));
        $this->assertCount(3, $repository->findByTenant($tenant));
    }
}
