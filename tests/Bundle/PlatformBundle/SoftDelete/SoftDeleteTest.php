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

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\DeletedByListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\SoftDeletableMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\SoftDeleteListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQuery;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQueryBuilder;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Model\Tenant as TenantModel;
use SolidWorx\Platform\PlatformBundle\Model\User as UserModel;
use SolidWorx\Platform\PlatformBundle\Model\UserTenant;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntityPurgedEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntityRestoredEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntitySoftDeletedEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SecurityActorProvider;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableTrait;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\SoftDeletableItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\SoftDeletableItemRepository;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use function is_iterable;
use function is_numeric;

#[CoversClass(SoftDeleteListener::class)]
#[CoversClass(SoftDeletableMetadataListener::class)]
#[CoversClass(DeletedByListener::class)]
#[CoversClass(SecurityActorProvider::class)]
#[CoversClass(TrashQuery::class)]
#[CoversClass(TrashQueryBuilder::class)]
#[CoversClass(EntityRepository::class)]
#[CoversClass(EntitySoftDeletedEvent::class)]
#[CoversClass(EntityRestoredEvent::class)]
#[CoversClass(EntityPurgedEvent::class)]
#[UsesClass(TenantFilter::class)]
#[UsesClass(TenantMetadataListener::class)]
#[UsesClass(TenantModel::class)]
#[UsesClass(UserModel::class)]
#[UsesClass(UserTenant::class)]
#[UsesTrait(TenantAwareTrait::class)]
#[UsesTrait(SoftDeletableTrait::class)]
final class SoftDeleteTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private SoftDeletableItemRepository $repository;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $user;

    /**
     * @var list<object>
     */
    private array $events = [];

    private ?User $actor = null;

    private \stdClass $failFlush;

    protected function setUp(): void
    {
        $this->events = [];
        $this->failFlush = new \stdClass();
        $this->failFlush->fail = false;
        $dispatcher = new EventDispatcher();
        foreach ([EntitySoftDeletedEvent::class, EntityRestoredEvent::class, EntityPurgedEvent::class] as $event) {
            $dispatcher->addListener($event, function (object $e): void {
                $this->events[] = $e;
            });
        }

        $eventManager = new \Doctrine\Common\EventManager();
        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturnCallback(fn (): ?User => $this->actor);
        $this->addSoftDeleteListeners($eventManager, $security, new MockClock('2030-01-02 03:04:05 UTC'));
        $listener = new SoftDeleteListener($security, $dispatcher);
        $eventManager->addEventListener([\Doctrine\ORM\Events::preFlush, 'postSoftDelete', \Doctrine\ORM\Events::onFlush, \Doctrine\ORM\Events::postFlush], $listener);

        // Runs after the soft delete listener, and fails the flush when asked to.
        $eventManager->addEventListener([\Doctrine\ORM\Events::onFlush], new class($this->failFlush) {
            public function __construct(
                private readonly \stdClass $switch
            ) {
            }

            public function onFlush(): void
            {
                if ($this->switch->fail === true) {
                    throw new \RuntimeException('The flush failed.');
                }
            }
        });

        $this->entityManager = $this->createTenantEntityManager($eventManager);
        $this->repository = new SoftDeletableItemRepository($this->createRegistry($this->entityManager));

        $this->tenantA = $this->persistTenant($this->entityManager, 'A');
        $this->tenantB = $this->persistTenant($this->entityManager, 'B');
        $this->user = $this->persistUser($this->entityManager, 'admin@example.com', $this->tenantA);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function testRemoveSoftDeletesAndHidesTheEntity(): void
    {
        $item = $this->persistItem('one', $this->tenantA);
        $id = $item->getId();

        $this->repository->remove($item);
        $this->entityManager->clear();

        $this->assertNull($this->entityManager->find(SoftDeletableItem::class, $id));
        $this->assertSame([], $this->repository->findAll());
        $this->assertSame([], $this->repository->findBy([
            'name' => 'one',
        ]));
        $this->assertSame([], $this->entityManager->createQueryBuilder()->select('i')->from(SoftDeletableItem::class, 'i')->getQuery()->getResult());
        $this->assertSame(1, $this->rowCount(), 'the row is still in the table');
    }

    public function testRemoveSetsDeletedAtInUtcAndDeletedBy(): void
    {
        $this->actor = $this->user;
        $item = $this->persistItem('one', $this->tenantA);

        $this->repository->remove($item);

        $this->assertTrue($item->isDeleted());
        $this->assertSame('2030-01-02 03:04:05', $item->getDeletedAt()?->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $item->getDeletedAt()->getTimezone()->getName());
        $this->assertSame($this->user->getId()->toBase58(), $item->getDeletedBy()?->getId()->toBase58());
    }

    public function testDeletedByIsStoredAndRestoreClearsIt(): void
    {
        $this->actor = $this->user;
        $item = $this->persistItem('one', $this->tenantA);
        $this->repository->remove($item);
        $this->entityManager->clear();

        $trashed = $this->repository->onlyTrashed()->getQuery()->getSingleResult();
        $this->assertInstanceOf(SoftDeletableItem::class, $trashed);
        $this->assertSame($this->user->getId()->toBase58(), $trashed->getDeletedBy()?->getId()->toBase58());

        $this->repository->restore($trashed);
        $this->entityManager->clear();

        $restored = $this->repository->findAll()[0];
        $this->assertNotInstanceOf(\DateTimeImmutable::class, $restored->getDeletedAt());
        $this->assertNotInstanceOf(\SolidWorx\Platform\PlatformBundle\Model\UserInterface::class, $restored->getDeletedBy());
    }

    public function testRestoreDoesNotRecordTheUserWhoRestoredItAsDeletedBy(): void
    {
        $item = $this->persistItem('one', $this->tenantA);
        $this->repository->remove($item);
        $this->assertNotInstanceOf(\SolidWorx\Platform\PlatformBundle\Model\UserInterface::class, $item->getDeletedBy(), 'nobody was signed in');

        $this->actor = $this->user;
        $this->repository->restore($item);
        $this->entityManager->clear();

        $this->assertNotInstanceOf(\SolidWorx\Platform\PlatformBundle\Model\UserInterface::class, $this->repository->findAll()[0]->getDeletedBy());
    }

    public function testEntityManagerRemoveIsAlsoASoftDelete(): void
    {
        $item = $this->persistItem('one', $this->tenantA);

        $this->entityManager->remove($item);
        $this->entityManager->flush();

        $this->assertTrue($item->isDeleted());
        $this->assertSame(1, $this->rowCount());
    }

    public function testWithTrashedReturnsLiveAndDeletedRows(): void
    {
        $this->persistItem('live', $this->tenantA);
        $this->repository->remove($this->persistItem('gone', $this->tenantA));
        $this->entityManager->clear();

        $names = $this->names($this->repository->withTrashed()->getQuery()->getResult());

        $this->assertSame(['gone', 'live'], $names);
        $this->assertTrue($this->entityManager->getFilters()->isEnabled(SoftDeletableInterface::FILTER), 'the filter is back on');
        $this->assertSame(['live'], $this->names($this->repository->findAll()));
    }

    public function testOnlyTrashedReturnsDeletedRowsOnly(): void
    {
        $this->persistItem('live', $this->tenantA);
        $this->repository->remove($this->persistItem('gone', $this->tenantA));
        $this->entityManager->clear();

        $this->assertSame(['gone'], $this->names($this->repository->onlyTrashed('i')->orderBy('i.name')->getQuery()->getResult()));
        $this->assertSame(1, $this->repository->onlyTrashed()->select('COUNT(e)')->getQuery()->getSingleScalarResult());
    }

    public function testWithTrashedKeepsTheFilterOnWhenTheQueryFails(): void
    {
        try {
            $this->repository->withTrashed()->where('e.missing = 1')->getQuery()->getResult();
            self::fail('The query should have failed.');
        } catch (\Throwable) {
            $this->assertTrue($this->entityManager->getFilters()->isEnabled(SoftDeletableInterface::FILTER));
        }
    }

    public function testWithTrashedKeepsParametersAndLimits(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->repository->remove($this->persistItem($name, $this->tenantA));
        }

        $this->entityManager->clear();

        $found = $this->repository->onlyTrashed('i')
            ->where('i.name <> :skip')
            ->setParameter('skip', 'a')
            ->orderBy('i.name')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        $this->assertSame(['b'], $this->names($found));
    }

    public function testRestoreBringsTheEntityBack(): void
    {
        $item = $this->persistItem('one', $this->tenantA);
        $this->repository->remove($item);
        $this->entityManager->clear();

        $trashed = $this->repository->onlyTrashed()->getQuery()->getSingleResult();
        $this->assertInstanceOf(SoftDeletableItem::class, $trashed);

        $this->repository->restore($trashed);
        $this->entityManager->clear();

        $this->assertSame(['one'], $this->names($this->repository->findAll()));
        $this->assertSame([], $this->repository->onlyTrashed()->getQuery()->getResult());
        $this->assertNotInstanceOf(\DateTimeImmutable::class, $this->repository->findAll()[0]->getDeletedAt());
    }

    public function testForceRemoveDeletesTheRow(): void
    {
        $item = $this->persistItem('one', $this->tenantA);

        $this->repository->forceRemove($item);

        $this->assertSame(0, $this->rowCount());
    }

    public function testForceRemoveDeletesAnAlreadyTrashedEntity(): void
    {
        $item = $this->persistItem('one', $this->tenantA);
        $this->repository->remove($item);

        $this->repository->forceRemove($item);

        $this->assertSame(0, $this->rowCount());
    }

    public function testEntitiesWithoutTheInterfaceAreStillDeleted(): void
    {
        $item = new TenantAwareItem('plain');
        $item->setTenant($this->entityManager->getReference(Tenant::class, $this->tenantA->getId()));
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        $this->entityManager->remove($item);
        $this->entityManager->flush();

        $this->assertSame(0, $this->tableCount('tenant_aware_item'));
        $this->assertSame([], $this->events);
    }

    public function testTheTenantFilterStillAppliesToTrashedRows(): void
    {
        $this->repository->remove($this->persistItem('a-gone', $this->tenantA));
        $this->repository->remove($this->persistItem('b-gone', $this->tenantB));
        $this->persistItem('b-live', $this->tenantB);
        $this->entityManager->clear();

        TenantFilter::enableFor($this->entityManager, $this->tenantB->getId());

        $this->assertSame(['b-live'], $this->names($this->repository->findAll()));
        $this->assertSame(['b-gone', 'b-live'], $this->names($this->repository->withTrashed()->orderBy('e.name')->getQuery()->getResult()));
        $this->assertSame(['b-gone'], $this->names($this->repository->onlyTrashed()->getQuery()->getResult()));
        $this->assertTrue($this->entityManager->getFilters()->isEnabled(TenantFilter::NAME));
    }

    public function testATrashedRowOfAnotherTenantCannotBeFoundById(): void
    {
        $item = $this->persistItem('a-gone', $this->tenantA);
        $id = $item->getId();
        $this->repository->remove($item);
        $this->entityManager->clear();

        TenantFilter::enableFor($this->entityManager, $this->tenantB->getId());

        $this->assertSame([], $this->repository->withTrashed()->where('e.id = :id')->setParameter('id', $id, 'ulid')->getQuery()->getResult());
    }

    public function testEventsAreDispatchedAfterTheFlush(): void
    {
        $this->actor = $this->user;
        $item = $this->persistItem('one', $this->tenantA);
        $this->assertSame([], $this->events);

        $this->repository->remove($item);
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(EntitySoftDeletedEvent::class, $this->events[0]);
        $this->assertSame($item, $this->events[0]->getEntity());
        $this->assertInstanceOf(EntitySoftDeletedEvent::class, $this->events[0]);
        $this->assertSame($this->user, $this->events[0]->getActor());

        $this->repository->restore($item);
        $this->assertCount(2, $this->events);
        $this->assertInstanceOf(EntityRestoredEvent::class, $this->events[1]);
        $this->assertSame($item, $this->events[1]->getEntity());

        $this->repository->forceRemove($item);
        $this->assertCount(3, $this->events);
        $purged = $this->events[2];
        $this->assertInstanceOf(EntityPurgedEvent::class, $purged);
        $this->assertSame(SoftDeletableItem::class, $purged->getEntityClass());
        $this->assertSame($this->tenantA->getId()->toBase58(), $purged->getTenantId()?->toBase58());
        $this->assertSame($this->user, $purged->getActor());
    }

    public function testNoEventIsDispatchedForAFlushThatFails(): void
    {
        $item = $this->persistItem('one', $this->tenantA);
        $this->events = [];

        $this->failFlush->fail = true;

        $this->expectException(\RuntimeException::class);

        try {
            $this->repository->remove($item);
        } finally {
            $this->assertSame([], $this->events);
        }
    }

    public function testEventsOfAFailedFlushAreNotAnnouncedByTheNextOne(): void
    {
        $first = $this->persistItem('first', $this->tenantA);
        $second = $this->persistItem('second', $this->tenantA);
        $this->events = [];

        $this->failFlush->fail = true;

        try {
            $this->repository->remove($first);
        } catch (\RuntimeException) {
        }

        $this->failFlush->fail = false;

        // The entity manager is cleared the way an app does after a failed flush.
        $secondId = $second->getId();
        $this->entityManager->clear();
        $second = $this->entityManager->find($second::class, $secondId);
        $this->assertInstanceOf(SoftDeletableItem::class, $second);
        $this->repository->remove($second);

        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(EntitySoftDeletedEvent::class, $this->events[0]);
        $this->assertSame($second, $this->events[0]->getEntity());
    }

    public function testHelpersRefuseAnEntityThatIsNotSoftDeletable(): void
    {
        $repository = new class($this->createRegistry($this->entityManager)) extends EntityRepository {
            public function __construct(
                \Doctrine\Persistence\ManagerRegistry $registry
            ) {
                parent::__construct($registry, TenantAwareItem::class);
            }
        };

        $this->expectException(LogicException::class);

        $repository->withTrashed();
    }

    private function persistItem(string $name, Tenant $tenant): SoftDeletableItem
    {
        $item = new SoftDeletableItem($name, $this->ulid());
        $item->setTenant($this->entityManager->getReference(Tenant::class, $tenant->getId()));
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return $item;
    }

    private function rowCount(): int
    {
        return $this->tableCount('soft_deletable_item');
    }

    private function tableCount(string $table): int
    {
        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);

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

        sort($names);

        return $names;
    }
}
