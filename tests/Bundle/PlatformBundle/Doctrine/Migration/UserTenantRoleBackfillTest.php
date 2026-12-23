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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\Migration;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionProperty;
use SolidWorx\Platform\PlatformBundle\Doctrine\Migration\UserTenantRoleBackfill;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;

/**
 * Runs on the database in `PLATFORM_TEST_DATABASE_URL` (PostgreSQL, MySQL or MariaDB) when set, and
 * on SQLite otherwise.
 */
#[CoversClass(UserTenantRoleBackfill::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class UserTenantRoleBackfillTest extends TenantOrmTestCase
{
    public function testTheFirstMemberOfEachTenantBecomesItsOwner(): void
    {
        $em = $this->createTenantEntityManager();
        $acme = $this->persistTenant($em, 'Acme');
        $globex = $this->persistTenant($em, 'Globex');
        $initech = $this->persistTenant($em, 'Initech');

        $creator = $this->membership($em, 'creator@example.com', $acme, 0);
        $joiner = $this->membership($em, 'joiner@example.com', $acme, 60);
        $later = $this->membership($em, 'later@example.com', $acme, 120);
        // Globex has an owner already, who did not found it: nothing changes.
        $first = $this->membership($em, 'first@example.com', $globex, 0);
        $boss = $this->membership($em, 'boss@example.com', $globex, 60, 'owner');
        // A workspace with a single member.
        $solo = $this->membership($em, 'solo@example.com', $initech, 0);
        $em->flush();

        $updated = UserTenantRoleBackfill::run($em->getConnection());

        $this->assertSame(2, $updated);
        $this->assertSame('owner', $this->roleOf($em, $creator));
        $this->assertSame('member', $this->roleOf($em, $joiner));
        $this->assertSame('member', $this->roleOf($em, $later));
        $this->assertSame('member', $this->roleOf($em, $first));
        $this->assertSame('owner', $this->roleOf($em, $boss));
        $this->assertSame('owner', $this->roleOf($em, $solo));
    }

    public function testRunningItAgainChangesNothing(): void
    {
        $em = $this->createTenantEntityManager();
        $acme = $this->persistTenant($em, 'Acme');
        $this->membership($em, 'creator@example.com', $acme, 0);
        $this->membership($em, 'joiner@example.com', $acme, 60);
        $em->flush();

        $this->assertSame(1, UserTenantRoleBackfill::run($em->getConnection()));
        $this->assertSame(0, UserTenantRoleBackfill::run($em->getConnection()));
    }

    public function testSetsTheBuiltInOwnerRole(): void
    {
        $em = $this->createTenantEntityManager();

        $this->assertStringContainsString("role = 'owner'", UserTenantRoleBackfill::sql($em->getConnection()));
    }

    private function membership(EntityManagerInterface $em, string $email, Tenant $tenant, int $secondsAfterStart, string $role = 'member'): UserTenant
    {
        $membership = $this->persistMembership($em, $this->persistUser($em, $email), $tenant, $role);
        new ReflectionProperty($membership, 'createdAt')->setValue($membership, CarbonImmutable::parse('2026-01-01 00:00:00 UTC')->addSeconds($secondsAfterStart));

        return $membership;
    }

    private function roleOf(EntityManagerInterface $em, UserTenant $membership): string
    {
        $em->refresh($membership);

        return $membership->getRole();
    }
}
