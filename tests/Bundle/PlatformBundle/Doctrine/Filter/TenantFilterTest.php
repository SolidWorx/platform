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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\Filter;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Model\Tenant as TenantModel;
use SolidWorx\Platform\PlatformBundle\Model\User as UserModel;
use SolidWorx\Platform\PlatformBundle\Model\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;

#[CoversClass(TenantFilter::class)]
#[UsesClass(TenantMetadataListener::class)]
#[UsesClass(TenantModel::class)]
#[UsesClass(UserModel::class)]
#[UsesClass(UserTenant::class)]
#[UsesTrait(TenantAwareTrait::class)]
final class TenantFilterTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();

        $this->tenantA = $this->persistTenant($this->entityManager, 'A');
        $this->tenantB = $this->persistTenant($this->entityManager, 'B');

        $this->persistItem('A-one', $this->tenantA);
        $this->persistItem('A-two', $this->tenantA);
        $this->persistItem('B-one', $this->tenantB);

        $this->persistUser($this->entityManager, 'a@example.com', $this->tenantA);
        $this->persistUser($this->entityManager, 'b@example.com', $this->tenantB);
        $this->persistUser($this->entityManager, 'both@example.com', $this->tenantA, $this->tenantB);
        $this->persistUser($this->entityManager, 'none@example.com');

        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function testFindByReturnsOnlyInScopeRows(): void
    {
        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());

        $items = $this->entityManager->getRepository(TenantAwareItem::class)->findAll();

        $this->assertCount(2, $items);
    }

    public function testFindOneByIsScoped(): void
    {
        TenantFilter::enableFor($this->entityManager, $this->tenantB->getId());

        $repository = $this->entityManager->getRepository(TenantAwareItem::class);

        $this->assertInstanceOf(TenantAwareItem::class, $repository->findOneBy([
            'name' => 'B-one',
        ]));
        $this->assertNotInstanceOf(TenantAwareItem::class, $repository->findOneBy([
            'name' => 'A-one',
        ]));
    }

    public function testQueryBuilderIsScoped(): void
    {
        TenantFilter::enableFor($this->entityManager, $this->tenantB->getId());

        $count = $this->entityManager->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(TenantAwareItem::class, 'i')
            ->getQuery()
            ->getSingleScalarResult();

        $this->assertSame(1, (int) $count);
    }

    public function testNoTenantInScopeReturnsAllRows(): void
    {
        $items = $this->entityManager->getRepository(TenantAwareItem::class)->findAll();

        $this->assertCount(3, $items);
    }

    public function testSuspendingFilterBypassesScope(): void
    {
        $filters = $this->entityManager->getFilters();
        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());

        $filters->suspend(TenantFilter::NAME);
        $all = $this->entityManager->getRepository(TenantAwareItem::class)->findAll();
        $filters->restore(TenantFilter::NAME);

        $scoped = $this->entityManager->getRepository(TenantAwareItem::class)->findAll();

        $this->assertCount(3, $all);
        $this->assertCount(2, $scoped);
    }

    public function testTenantIdIsReadWithoutLoadingTheTenant(): void
    {
        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());

        $item = $this->entityManager->getRepository(TenantAwareItem::class)->findOneBy([
            'name' => 'A-one',
        ]);
        $this->assertInstanceOf(TenantAwareItem::class, $item);

        $tenant = $item->getTenant();
        $this->assertInstanceOf(Tenant::class, $tenant);
        $this->assertTrue($this->tenantA->getId()->equals($item->getTenantId()));
        $this->assertTrue($this->entityManager->isUninitializedObject($tenant), 'Reading the tenant id loaded the tenant.');
    }

    public function testUsersAreLimitedToMembersOfTheTenant(): void
    {
        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());
        $this->assertSame(['a@example.com', 'both@example.com'], $this->userEmails());

        TenantFilter::enableFor($this->entityManager, $this->tenantB->getId());
        $this->assertSame(['b@example.com', 'both@example.com'], $this->userEmails());
    }

    public function testUsersAreNotFilteredWithoutTenantInScope(): void
    {
        $this->assertSame(['a@example.com', 'b@example.com', 'both@example.com', 'none@example.com'], $this->userEmails());
    }

    private function persistItem(string $name, Tenant $tenant): void
    {
        $item = new TenantAwareItem($name, $this->ulid());
        $item->setTenant($tenant);

        $this->entityManager->persist($item);
    }

    /**
     * @return array<mixed>
     */
    private function userEmails(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('u.email')
            ->from(User::class, 'u')
            ->orderBy('u.email')
            ->getQuery()
            ->getSingleColumnResult();
    }
}
