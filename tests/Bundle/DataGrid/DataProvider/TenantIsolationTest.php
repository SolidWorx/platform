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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\DataProvider;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Pentiminax\UX\DataTables\Contracts\RowMapperInterface;
use Pentiminax\UX\DataTables\DataProvider\DoctrineDataProvider;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Query\Builder\QueryFilterPipeline;
use Pentiminax\UX\DataTables\Query\DefaultSearchPredicateBuilder;
use Pentiminax\UX\DataTables\Query\Intent\DefaultDataTableQueryIntentFactory;
use Pentiminax\UX\DataTables\Query\Strategy\DefaultSearchStrategyRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetCursor;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProvider;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProviderFactory;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Component\Uid\Ulid;
use UnexpectedValueException;
use function is_string;
use function sort;

/**
 * Grid data goes through the entity manager, so the platform's tenant filter keeps another
 * tenant's rows out of a page and out of a "select every matching row" selection, whether the grid
 * pages by offset or by keyset.
 */
#[CoversClass(KeysetDataProvider::class)]
#[CoversClass(KeysetDataProviderFactory::class)]
#[CoversClass(KeysetCursor::class)]
#[RequiresPhpExtension('pdo_sqlite')]
final class TenantIsolationTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    /**
     * @var array<string, string> item name => id, as the database stores it
     */
    private array $ids = [];

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();

        $tenantA = $this->persistTenant($this->entityManager, 'A');
        $tenantB = $this->persistTenant($this->entityManager, 'B');

        // Interleaved by name, so a leak would land in the middle of a page.
        foreach ([
            'a-1' => $tenantA,
            'b-1' => $tenantB,
            'a-2' => $tenantA,
            'b-2' => $tenantB,
            'a-3' => $tenantA,
        ] as $name => $tenant) {
            $item = new TenantAwareItem($name, $this->ulid());
            $item->setTenant($tenant);
            $this->entityManager->persist($item);
            $this->ids[$name] = $item->getId()->toRfc4122();
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        TenantFilter::enableFor($this->entityManager, $tenantA->getId());
    }

    public function testTheOffsetProviderServesOnlyTheTenantsRows(): void
    {
        $result = $this->offsetProvider()->fetchData($this->request(length: 10));

        $this->assertSame(3, $result->recordsTotal);
        $this->assertSame(3, $result->recordsFiltered);
        $this->assertSame(['a-1', 'a-2', 'a-3'], $this->names($result->data));
    }

    public function testSelectingEveryMatchingRowCollectsOnlyTheTenantsIds(): void
    {
        $this->assertSame($this->idsOf('a-1', 'a-2', 'a-3'), $this->rfc4122($this->offsetProvider()->collectIdentifiers($this->request(length: 0))));
        $this->assertSame($this->idsOf('a-1', 'a-2', 'a-3'), $this->rfc4122($this->keysetProvider()->collectIdentifiers($this->request(length: 0))));
    }

    public function testAnotherTenantsIdIsOutOfScope(): void
    {
        $offset = $this->offsetProvider()->collectIdentifiers($this->request(length: 0));

        $this->entityManager->getFilters()->suspend(TenantFilter::NAME);
        $all = $this->offsetProvider()->collectIdentifiers($this->request(length: 0));
        $this->entityManager->getFilters()->restore(TenantFilter::NAME);

        $this->assertCount(5, $all);
        $this->assertSame($offset, $this->offsetProvider()->filterIdentifiersInScope($this->request(length: 0), $all, 'id'));
    }

    public function testTheKeysetProviderPagesOnlyTheTenantsRows(): void
    {
        $first = $this->keysetProvider()->fetchData($this->request(length: 2));

        $this->assertSame(3, $first->recordsTotal);
        $this->assertSame(['a-1', 'a-2'], $this->names($first->data));

        $next = $first->summaries[KeysetDataProvider::META]['next'] ?? null;
        $this->assertTrue(is_string($next));

        $values = KeysetCursor::decode($next);
        $this->assertNotNull($values, 'A binary identifier survives the cursor encoding.');

        $second = $this->keysetProvider(new KeysetCursor($values))->fetchData($this->request(length: 2));

        $this->assertSame(['a-3'], $this->names($second->data));
        $this->assertNull($second->summaries[KeysetDataProvider::META]['next'] ?? null);
    }

    private function offsetProvider(): DoctrineDataProvider
    {
        return new DoctrineDataProvider(
            em: $this->entityManager,
            entityClass: TenantAwareItem::class,
            rowMapper: $this->rowMapper(),
            configureQueryBuilder: static fn (QueryBuilder $qb): QueryBuilder => $qb->orderBy('e.name', 'ASC'),
        );
    }

    private function keysetProvider(?KeysetCursor $cursor = null): KeysetDataProvider
    {
        return new KeysetDataProviderFactory(
            $this->createRegistry($this->entityManager),
            new QueryFilterPipeline(new DefaultDataTableQueryIntentFactory()),
        )->create(
            entityClass: TenantAwareItem::class,
            keyset: [
                'name' => 'asc',
            ],
            rowMapper: $this->rowMapper(),
            customizeQueryBuilder: static fn (QueryBuilder $qb): QueryBuilder => $qb,
            columns: [],
            filters: null,
            searchStrategies: new DefaultSearchStrategyRegistry(),
            predicateBuilder: new DefaultSearchPredicateBuilder(),
            cursor: $cursor,
        );
    }

    private function rowMapper(): RowMapperInterface
    {
        return new class() implements RowMapperInterface {
            /**
             * @return array<string, mixed>
             */
            #[Override]
            public function map(mixed $row): array
            {
                self::assertItem($row);

                return [
                    'name' => $row->getName(),
                ];
            }

            /**
             * @phpstan-assert TenantAwareItem $row
             */
            private static function assertItem(mixed $row): void
            {
                if (! $row instanceof TenantAwareItem) {
                    throw new UnexpectedValueException('Expected a TenantAwareItem.');
                }
            }
        };
    }

    private function request(int $length): DataTableRequest
    {
        return new DataTableRequest(draw: 1, columns: new Columns([]), start: 0, length: $length);
    }

    /**
     * @param iterable<mixed> $rows
     *
     * @return list<mixed>
     */
    private function names(iterable $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            $this->assertIsArray($row);
            $names[] = $row['name'] ?? null;
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function idsOf(string ...$names): array
    {
        $ids = [];

        foreach ($names as $name) {
            $ids[] = $this->ids[$name];
        }

        sort($ids);

        return $ids;
    }

    /**
     * @param list<int|string> $ids
     *
     * @return list<string>
     */
    private function rfc4122(array $ids): array
    {
        $converted = [];

        foreach ($ids as $id) {
            $converted[] = Ulid::fromString((string) $id)->toRfc4122();
        }

        sort($converted);

        return $converted;
    }
}
