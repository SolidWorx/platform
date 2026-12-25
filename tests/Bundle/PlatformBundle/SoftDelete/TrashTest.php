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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\SoftDelete;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQuery;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQueryBuilder;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Permission\TrashPermission;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Permission\TrashPermissionVoter;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableTrait;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableType;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashManager;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashPurger;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\SoftDeletableItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use function is_iterable;

#[CoversClass(TrashManager::class)]
#[CoversClass(TrashPurger::class)]
#[CoversClass(TrashPermissionVoter::class)]
#[CoversClass(SoftDeleteRegistry::class)]
#[CoversClass(SoftDeletableType::class)]
#[CoversClass(TrashPermission::class)]
#[UsesClass(TrashQuery::class)]
#[UsesClass(TrashQueryBuilder::class)]
#[UsesClass(TenantFilter::class)]
#[UsesTrait(TenantAwareTrait::class)]
#[UsesTrait(SoftDeletableTrait::class)]
final class TrashTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private SoftDeletableType $type;

    private TrashManager $manager;

    private TrashPurger $purger;

    protected function setUp(): void
    {
        $eventManager = new \Doctrine\Common\EventManager();
        $this->addSoftDeleteListeners($eventManager, null, new MockClock('2030-03-01 00:00:00 UTC'));
        $this->entityManager = $this->createTenantEntityManager($eventManager);
        $this->tenantA = $this->persistTenant($this->entityManager, 'A');
        $this->tenantB = $this->persistTenant($this->entityManager, 'B');
        $this->entityManager->flush();

        $registry = new SoftDeleteRegistry($this->entityManager, 30);
        $type = $registry->get('solidworx_platform_tests_bundle_platformbundle_fixtures_entity_softdeletableitem');
        $this->assertInstanceOf(SoftDeletableType::class, $type);
        $this->type = $type;

        $this->manager = new TrashManager($this->entityManager);
        $this->purger = new TrashPurger($this->entityManager, $registry, $this->manager, new MockClock('2030-03-01 00:00:00 UTC'));
    }

    public function testItemsListsOnlyTheTrashOfTheTenantInScope(): void
    {
        $this->trashed('a-old', $this->tenantA, '2030-01-01');
        $this->trashed('a-new', $this->tenantA, '2030-02-01');
        $this->trashed('b-gone', $this->tenantB, '2030-02-01');
        $this->live('a-live', $this->tenantA);
        $this->entityManager->clear();

        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());

        $this->assertSame(['a-new', 'a-old'], $this->names($this->manager->items($this->type)));
        $this->assertSame(2, $this->manager->count($this->type));
    }

    public function testAnItemOfAnotherTenantCannotBeFoundOrRestored(): void
    {
        $item = $this->trashed('b-gone', $this->tenantB, '2030-02-01');
        $id = $item->getId()->toRfc4122();
        $this->entityManager->clear();

        TenantFilter::enableFor($this->entityManager, $this->tenantA->getId());

        $this->assertNotInstanceOf(SoftDeletableItem::class, $this->manager->find($this->type, $id));
    }

    public function testRestoreAndPurge(): void
    {
        $restored = $this->trashed('restore-me', $this->tenantA, '2030-02-01');
        $purged = $this->trashed('purge-me', $this->tenantA, '2030-02-01');

        $this->manager->restore($restored);
        $this->manager->purge($purged);

        $this->assertSame(['restore-me'], $this->names($this->entityManager->getRepository(SoftDeletableItem::class)->findAll()));
        $this->assertSame(0, $this->manager->count($this->type));
        $this->assertSame(1, $this->rowCount());
    }

    public function testPurgeRespectsTheRetention(): void
    {
        // The type keeps items 10 days, so the cutoff is 2030-02-19, not the 30 day default of 2030-01-30.
        $this->trashed('expired', $this->tenantA, '2030-01-15');
        $this->trashed('expired-after-default', $this->tenantA, '2030-02-15');
        $this->trashed('recent', $this->tenantA, '2030-02-25');
        $this->live('live', $this->tenantA);

        $counts = $this->purger->purge();

        $this->assertSame([
            $this->type->key() => 2,
        ], $counts);
        $this->assertSame(2, $this->rowCount());
        $this->assertSame(['recent'], $this->names($this->manager->items($this->type)));
    }

    public function testDryRunDeletesNothing(): void
    {
        $this->trashed('expired', $this->tenantA, '2030-01-15');

        $this->assertSame([
            $this->type->key() => 1,
        ], $this->purger->purge(dryRun: true));
        $this->assertSame(1, $this->rowCount());
    }

    public function testPurgeCanBeLimitedToOneType(): void
    {
        $this->trashed('expired', $this->tenantA, '2030-01-15');

        $this->assertSame([], $this->purger->purge(typeKey: 'unknown'));
        $this->assertSame(1, $this->rowCount());
    }

    public function testTheVoterFollowsTheAdminRoleWithoutMultiTenancy(): void
    {
        $voter = new TrashPermissionVoter();
        $user = new User();

        $admin = new UsernamePasswordToken($user, 'main', ['ROLE_ADMIN']);
        $member = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($admin, null, [TrashPermission::RESTORE]));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($admin, null, [TrashPermission::PURGE]));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($member, null, [TrashPermission::PURGE]));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($admin, null, ['SOMETHING_ELSE']));
    }

    private function live(string $name, Tenant $tenant): SoftDeletableItem
    {
        $item = new SoftDeletableItem($name, $this->ulid());
        $item->setTenant($this->entityManager->getReference(Tenant::class, $tenant->getId()));
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return $item;
    }

    private function trashed(string $name, Tenant $tenant, string $deletedAt): SoftDeletableItem
    {
        $item = $this->live($name, $tenant);
        $item->markDeleted(new DateTimeImmutable($deletedAt . ' UTC'));
        $this->entityManager->flush();

        return $item;
    }

    private function rowCount(): int
    {
        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM soft_deletable_item');

        return is_numeric($count) ? (int) $count : -1;
    }

    /**
     * @return list<string>
     */
    private function names(mixed $items): array
    {
        $names = [];

        foreach (is_iterable($items) ? $items : [] as $item) {
            if ($item instanceof SoftDeletableItem) {
                $names[] = $item->getName();
            }
        }

        return $names;
    }
}
