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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\Role;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use Symfony\Component\Uid\Ulid;

#[CoversClass(TenantRoles::class)]
final class TenantRolesTest extends TestCase
{
    public function testTheDefaultRolesRankOwnerAdminMember(): void
    {
        $roles = new TenantRoles();

        $this->assertSame(['owner', 'admin', 'member'], $roles->all($this->tenant()));
        $this->assertSame('member', $roles->lowest($this->tenant()));
        $this->assertSame('admin', $roles->manager($this->tenant()));
    }

    private function tenant(): Ulid
    {
        return new Ulid();
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideAtLeast(): iterable
    {
        yield 'owner is at least owner' => ['owner', 'owner', true];
        yield 'owner is at least admin' => ['owner', 'admin', true];
        yield 'owner is at least member' => ['owner', 'member', true];
        yield 'admin is at least admin' => ['admin', 'admin', true];
        yield 'admin is at least member' => ['admin', 'member', true];
        yield 'admin is not at least owner' => ['admin', 'owner', false];
        yield 'member is at least member' => ['member', 'member', true];
        yield 'member is not at least admin' => ['member', 'admin', false];
        yield 'member is not at least owner' => ['member', 'owner', false];
        yield 'an unknown role is never enough' => ['stranger', 'member', false];
        yield 'an unknown minimum is never met' => ['owner', 'stranger', false];
    }

    #[DataProvider('provideAtLeast')]
    public function testRolesRankByTheirOrder(string $role, string $minimum, bool $expected): void
    {
        $this->assertSame($expected, new TenantRoles()->isAtLeast($this->tenant(), $role, $minimum));
    }

    public function testTheOrderIsWhateverTheAppConfigures(): void
    {
        $roles = new TenantRoles(['admin', 'editor', 'viewer']);

        $this->assertTrue($roles->isAtLeast($this->tenant(), 'admin', 'viewer'));
        $this->assertTrue($roles->isAtLeast($this->tenant(), 'editor', 'viewer'));
        $this->assertFalse($roles->isAtLeast($this->tenant(), 'viewer', 'editor'));
        $this->assertSame('editor', $roles->manager($this->tenant()));
    }

    public function testASingleRoleIsItsOwnManager(): void
    {
        $roles = new TenantRoles(['owner']);

        $this->assertSame('owner', $roles->manager($this->tenant()));
        $this->assertSame('owner', $roles->lowest($this->tenant()));
    }

    public function testFindsARoleInAnyCase(): void
    {
        $roles = new TenantRoles();

        $this->assertSame('admin', $roles->find($this->tenant(), 'ADMIN'));
        $this->assertNull($roles->find($this->tenant(), 'stranger'));
    }

    public function testOnlyAnOwnerCanHandOutTheOwnerRole(): void
    {
        $roles = new TenantRoles();

        $this->assertSame(['owner', 'admin', 'member'], $roles->assignableBy($this->tenant(), 'owner'));
        $this->assertSame(['admin', 'member'], $roles->assignableBy($this->tenant(), 'admin'));
        $this->assertSame([], $roles->assignableBy($this->tenant(), 'member'));
        $this->assertSame([], $roles->assignableBy($this->tenant(), 'stranger'));
    }

    public function testAnUnknownRoleRanksBelowEveryConfiguredRole(): void
    {
        $this->assertSame(3, new TenantRoles()->rank('stranger'));
    }
}
