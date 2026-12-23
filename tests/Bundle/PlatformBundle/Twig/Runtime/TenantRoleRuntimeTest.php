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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Twig\Runtime;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;
use SolidWorx\Platform\PlatformBundle\Twig\Extension\TenantRoleExtension;
use SolidWorx\Platform\PlatformBundle\Twig\Runtime\TenantRoleRuntime;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\TwigFunction;

#[CoversClass(TenantRoleRuntime::class)]
#[CoversClass(TenantRoleExtension::class)]
#[UsesClass(TenantRoleVoter::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
final class TenantRoleRuntimeTest extends TestCase
{
    public function testAsksTheVoterForTheRoleOfTheTenantInScope(): void
    {
        $checker = self::createMock(AuthorizationCheckerInterface::class);
        $checker->expects($this->once())->method('isGranted')->with('TENANT_ROLE_ADMIN', null)->willReturn(true);

        $this->assertTrue(new TenantRoleRuntime($checker)->isRole('admin'));
    }

    public function testCanAskAboutAnotherTenant(): void
    {
        $tenant = new Tenant('Acme');
        $checker = self::createMock(AuthorizationCheckerInterface::class);
        $checker->expects($this->once())->method('isGranted')->with('TENANT_ROLE_OWNER', $tenant)->willReturn(false);

        $this->assertFalse(new TenantRoleRuntime($checker)->isRole('owner', $tenant));
    }

    public function testRegistersIsTenantRole(): void
    {
        $functions = new TenantRoleExtension()->getFunctions();

        $this->assertCount(1, $functions);
        $this->assertInstanceOf(TwigFunction::class, $functions[0]);
        $this->assertSame('is_tenant_role', $functions[0]->getName());
    }
}
