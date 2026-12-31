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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\EventListener;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantAwareListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantWriteGuardListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Exception\CrossTenantOperationException;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\SoftDeletableItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareLink;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Stringable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Uid\Ulid;
use function str_starts_with;

/**
 * The opt-in checks of the write guard. Every test works in tenant A and has rows of A and B in the database.
 */
#[CoversClass(TenantWriteGuardListener::class)]
final class TenantWriteGuardChecksTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private TenantContext $context;

    private Ulid $tenantA;

    private Ulid $tenantB;

    private int $selects = 0;

    public function testDeletingAnEntityOfAnotherTenantIsRefused(): void
    {
        $this->boot(deletes: true);
        $foreign = $this->foreign(TenantAwareItem::class);

        $this->em->remove($foreign);

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
        self::assertSame(1, $this->rows('tenant_aware_item', $this->tenantB));
    }

    public function testSoftDeletingAnEntityOfAnotherTenantIsRefused(): void
    {
        $this->boot(deletes: true);
        $foreign = $this->foreign(SoftDeletableItem::class);

        $this->em->remove($foreign);

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
        self::assertSame(1, $this->rows('soft_deletable_item', $this->tenantB, 'deleted_at IS NULL'));
    }

    public function testDeletingInTheTenantInScopeIsAllowed(): void
    {
        $this->boot(deletes: true);
        $this->em->remove($this->own(TenantAwareItem::class));
        $this->em->remove($this->own(SoftDeletableItem::class));
        $this->em->flush();

        self::assertSame(0, $this->rows('tenant_aware_item', $this->tenantA));
        self::assertSame(0, $this->rows('soft_deletable_item', $this->tenantA, 'deleted_at IS NULL'));
    }

    public function testDeletesAndRelationsAreNotCheckedByDefault(): void
    {
        $this->boot();
        $this->em->remove($this->foreign(SoftDeletableItem::class));
        $link = $this->link();
        $link->first = $this->foreign(TenantAwareItem::class);
        $this->em->flush();

        self::assertSame(1, $this->rows('tenant_aware_link', $this->tenantA));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRelations(): iterable
    {
        yield 'a loaded entity' => ['loaded'];
        yield 'an entity that is not loaded' => ['reference'];
        yield 'an entity in the trash' => ['trashed'];
        yield 'an entity in a collection' => ['collection'];
        yield 'an entity in a collection that is not loaded' => ['collection reference'];
    }

    #[DataProvider('provideRelations')]
    public function testANewEntityCannotPointToAnotherTenant(string $relation): void
    {
        $this->boot(relations: true);
        $this->relate($this->link(), $relation);

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
        self::assertSame(0, $this->rows('tenant_aware_link', $this->tenantA));
    }

    #[DataProvider('provideRelations')]
    public function testASavedEntityCannotBePointedToAnotherTenant(string $relation): void
    {
        $this->boot(relations: true);
        $link = $this->link();
        $this->em->flush();
        $this->relate($link, $relation);

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
    }

    public function testTheCollectionOfAnotherTenantsEntityCannotBeChanged(): void
    {
        $this->boot(relations: true);
        $this->context->setTenant($this->tenantB);
        $link = $this->link();
        $this->em->flush();
        $this->context->setTenant($this->tenantA);

        $link->items->add($this->own(TenantAwareItem::class));

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
    }

    public function testManyRelationsCostOneQueryForEachClass(): void
    {
        $this->boot(relations: true);
        $ids = [];
        for ($i = 0; $i < 20; ++$i) {
            $item = new TenantAwareItem('item ' . $i, $this->ulid());
            $this->em->persist($item);
            $ids[] = $item->getId();
        }

        $this->em->flush();
        $this->em->clear();

        $link = $this->link();
        $link->first = $this->em->getReference(TenantAwareItem::class, $ids[0]);
        $link->second = $this->em->getReference(TenantAwareItem::class, $ids[1]);
        $link->trashable = $this->em->getReference(SoftDeletableItem::class, $this->ids[SoftDeletableItem::class]['own']);
        foreach ($ids as $id) {
            $link->items->add($this->reference($id));
        }

        $this->selects = 0;
        $this->em->flush();

        self::assertSame(2, $this->selects);
        self::assertSame(1, $this->rows('tenant_aware_link', $this->tenantA));
        self::assertTrue($this->em->getFilters()->isEnabled(TenantFilter::NAME));
        self::assertTrue($this->em->getFilters()->isEnabled(SoftDeletableInterface::FILTER));
    }

    public function testAnEntityWithoutATenantIsRefusedWhenRequired(): void
    {
        $this->boot(requireTenant: true);
        $this->context->setTenant(null);
        $this->em->persist(new TenantAwareItem('orphan', $this->ulid()));

        self::assertThrows(CrossTenantOperationException::class, $this->em->flush(...));
    }

    public function testAnEntityThatNamesItsTenantNeedsNoneInScope(): void
    {
        $this->boot(requireTenant: true);
        $this->context->setTenant(null);
        $item = new TenantAwareItem('named', $this->ulid());
        $item->setTenant($this->em->getReference(Tenant::class, $this->tenantB));
        $this->em->persist($item);
        $this->em->flush();

        self::assertSame(2, $this->rows('tenant_aware_item', $this->tenantB));
    }

    #[Override]
    protected function openConnection(?Configuration $config = null): Connection
    {
        $logger = new class(function (string $sql): void {
            $this->selects += str_starts_with($sql, 'SELECT') ? 1 : 0;
        }) extends AbstractLogger {

            /**
             * @param \Closure(string): void $onQuery
             */
            public function __construct(
                private readonly \Closure $onQuery,
            ) {
            }

            /**
             * @param array<mixed> $context
             */
            #[Override]
            public function log(mixed $level, string | Stringable $message, array $context = []): void
            {
                if (isset($context['sql']) && \is_string($context['sql'])) {
                    ($this->onQuery)($context['sql']);
                }
            }
        };
        $config?->setMiddlewares([new Middleware($logger)]);

        return parent::openConnection($config);
    }

    /**
     * @var array<class-string, array{own: Ulid, foreign: Ulid}>
     */
    private array $ids = [];

    private function boot(bool $deletes = false, bool $relations = false, bool $requireTenant = false): void
    {
        $eventManager = new EventManager();
        $this->em = $this->createTenantEntityManager($eventManager);
        $this->tenantA = $this->persistTenant($this->em, 'A')->getId();
        $this->tenantB = $this->persistTenant($this->em, 'B')->getId();

        foreach ([TenantAwareItem::class, SoftDeletableItem::class] as $class) {
            foreach ([
                'own' => $this->tenantA,
                'foreign' => $this->tenantB,
            ] as $whose => $tenant) {
                $item = new $class($whose, $this->ulid());
                $item->setTenant($this->em->getReference(Tenant::class, $tenant));
                $this->em->persist($item);
                $this->ids[$class][$whose] = $item->getId();
            }
        }

        $this->em->flush();
        $this->em->clear();

        $this->context = new TenantContext(new EventDispatcher());
        $this->context->setTenant($this->tenantA);
        TenantFilter::enableFor($this->em, $this->tenantA);

        $eventManager->addEventListener([Events::prePersist], new TenantAwareListener($this->context));
        $eventManager->addEventListener([Events::onFlush, SoftDeleteableListener::PRE_SOFT_DELETE], new TenantWriteGuardListener(
            $this->context,
            $this->em,
            self::createStub(Security::class),
            self::createStub(UserTenantRepository::class),
            false,
            $deletes,
            $relations,
            $requireTenant,
        ));
    }

    private function link(): TenantAwareLink
    {
        $link = new TenantAwareLink($this->ulid());
        $this->em->persist($link);

        return $link;
    }

    private function relate(TenantAwareLink $link, string $relation): void
    {
        $reference = $this->reference($this->ids[TenantAwareItem::class]['foreign']);

        match ($relation) {
            'loaded' => $link->first = $this->foreign(TenantAwareItem::class),
            'reference' => $link->second = $reference,
            'trashed' => $link->trashable = $this->trashedReference(),
            'collection' => $link->items->add($this->foreign(TenantAwareItem::class)),
            default => $link->items->add($reference),
        };
    }

    private function reference(Ulid $id): TenantAwareItem
    {
        $reference = $this->em->getReference(TenantAwareItem::class, $id);
        self::assertInstanceOf(TenantAwareItem::class, $reference);

        return $reference;
    }

    private function trashedReference(): ?SoftDeletableItem
    {
        $id = $this->ids[SoftDeletableItem::class]['foreign'];
        $this->em->getConnection()->executeStatement("UPDATE soft_deletable_item SET deleted_at = '2026-01-01 00:00:00' WHERE name = 'foreign'");

        return $this->em->getReference(SoftDeletableItem::class, $id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function own(string $class): object
    {
        return $this->load($class, 'own');
    }

    /**
     * Loads past the filter, as code that forgot about tenants would.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function foreign(string $class): object
    {
        $this->em->getFilters()->suspend(TenantFilter::NAME);
        try {
            return $this->load($class, 'foreign');
        } finally {
            $this->em->getFilters()->restore(TenantFilter::NAME);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function load(string $class, string $name): object
    {
        $entity = $this->em->getRepository($class)->findOneBy([
            'name' => $name,
        ]);
        self::assertInstanceOf($class, $entity);

        return $entity;
    }

    private function rows(string $table, Ulid $tenant, string $condition = '1 = 1'): int
    {
        $count = $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $table . ' WHERE tenant_id = :tenant AND ' . $condition,
            [
                'tenant' => $tenant,
            ],
            [
                'tenant' => \Symfony\Bridge\Doctrine\Types\UlidType::NAME,
            ],
        );
        self::assertIsNumeric($count);

        return (int) $count;
    }
}
