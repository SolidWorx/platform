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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\Voter;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Uid\Ulid;

#[CoversClass(TenantRoleVoter::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
final class TenantRoleVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function provideRoles(): iterable
    {
        yield 'owner holds owner' => ['owner', 'TENANT_ROLE_OWNER', VoterInterface::ACCESS_GRANTED];
        yield 'owner holds admin' => ['owner', 'TENANT_ROLE_ADMIN', VoterInterface::ACCESS_GRANTED];
        yield 'owner holds member' => ['owner', 'TENANT_ROLE_MEMBER', VoterInterface::ACCESS_GRANTED];
        yield 'admin holds admin' => ['admin', 'TENANT_ROLE_ADMIN', VoterInterface::ACCESS_GRANTED];
        yield 'admin holds member' => ['admin', 'TENANT_ROLE_MEMBER', VoterInterface::ACCESS_GRANTED];
        yield 'admin does not hold owner' => ['admin', 'TENANT_ROLE_OWNER', VoterInterface::ACCESS_DENIED];
        yield 'member holds member' => ['member', 'TENANT_ROLE_MEMBER', VoterInterface::ACCESS_GRANTED];
        yield 'member does not hold admin' => ['member', 'TENANT_ROLE_ADMIN', VoterInterface::ACCESS_DENIED];
        yield 'member does not hold owner' => ['member', 'TENANT_ROLE_OWNER', VoterInterface::ACCESS_DENIED];
        yield 'a role that is not configured is refused' => ['owner', 'TENANT_ROLE_BILLING', VoterInterface::ACCESS_DENIED];
        yield 'a role stored but no longer configured holds nothing' => ['retired', 'TENANT_ROLE_MEMBER', VoterInterface::ACCESS_DENIED];
    }

    #[DataProvider('provideRoles')]
    public function testVotesByRoleOrder(string $held, string $attribute, int $expected): void
    {
        $this->assertSame($expected, $this->vote($attribute, $held));
    }

    public function testDeniesANonMemberAndADeactivatedMember(): void
    {
        // The repository returns no role for both: there is no active membership.
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote('TENANT_ROLE_MEMBER', null));
    }

    public function testDeniesWithoutAUser(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote('TENANT_ROLE_MEMBER', 'owner', user: false));
    }

    public function testAsksAboutTheTenantInScopeWithoutASubject(): void
    {
        $tenantId = new Ulid();
        $context = new TenantContext(new EventDispatcher());
        $context->setTenant($tenantId);

        $repository = self::createMock(UserTenantRepository::class);
        $repository->expects($this->once())->method('findRole')
            ->with(self::anything(), self::callback(static fn (mixed $tenant): bool => $tenant instanceof Ulid && $tenant->equals($tenantId)))
            ->willReturn('admin');

        $voter = new TenantRoleVoter($repository, new TenantRoles(), $context);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token(true), null, ['TENANT_ROLE_ADMIN']));
    }

    public function testDeniesWithoutASubjectWhenNoTenantIsInScope(): void
    {
        $repository = self::createMock(UserTenantRepository::class);
        $repository->expects($this->never())->method('findRole');

        $voter = new TenantRoleVoter($repository, new TenantRoles(), new TenantContext(new EventDispatcher()));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token(true), null, ['TENANT_ROLE_MEMBER']));
    }

    public function testAbstainsFromOtherAttributesAndSubjects(): void
    {
        $voter = new TenantRoleVoter(self::createStub(UserTenantRepository::class), new TenantRoles(), new TenantContext(new EventDispatcher()));

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->token(true), new Tenant('Acme'), ['TENANT_ACCESS']));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->token(true), new \stdClass(), ['TENANT_ROLE_MEMBER']));
    }

    public function testBuildsTheAttributeForARole(): void
    {
        $this->assertSame('TENANT_ROLE_BILLING_ADMIN', TenantRoleVoter::attributeFor('billing_admin'));
    }

    private function vote(string $attribute, ?string $held, bool $user = true): int
    {
        $repository = self::createStub(UserTenantRepository::class);
        $repository->method('findRole')->willReturn($held);

        $voter = new TenantRoleVoter($repository, new TenantRoles(), new TenantContext(new EventDispatcher()));

        return $voter->vote($this->token($user), new Tenant('Acme'), [$attribute]);
    }

    private function token(bool $withUser): TokenInterface
    {
        $user = self::createStub(User::class);
        $user->method('getId')->willReturn(new Ulid());

        $token = self::createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($withUser ? $user : null);

        return $token;
    }
}
