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

namespace SolidWorx\Platform\DataGridBundle\DataProvider;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Contracts\RowMapperInterface;
use Pentiminax\UX\DataTables\Contracts\SearchPredicateBuilderInterface;
use Pentiminax\UX\DataTables\DataProvider\DoctrineDataProvider;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Model\Filters;
use Pentiminax\UX\DataTables\Query\Builder\QueryFilterPipeline;
use Pentiminax\UX\DataTables\Query\Strategy\SearchStrategyRegistry;
use function array_key_last;
use function sprintf;

/**
 * Builds the {@see KeysetDataProvider} for a grid that declares `#[GridOptions(keyset: [...])]`,
 * running the grid's customizeQueryBuilder() and upstream's search, ColumnControl, SearchBuilder
 * and filter pipeline exactly as the offset provider does.
 */
final readonly class KeysetDataProviderFactory
{
    public function __construct(
        private ManagerRegistry $registry,
        private QueryFilterPipeline $pipeline,
    ) {
    }

    /**
     * @param class-string $entityClass
     * @param array<string, 'asc'|'desc'> $keyset
     * @param Closure(QueryBuilder, DataTableRequest): QueryBuilder $customizeQueryBuilder
     * @param list<AbstractColumn> $columns
     * @param (Closure(list<object>): (list<mixed>|null))|null $pageProjector
     */
    public function create(
        string $entityClass,
        array $keyset,
        RowMapperInterface $rowMapper,
        Closure $customizeQueryBuilder,
        array $columns,
        ?Filters $filters,
        SearchStrategyRegistry $searchStrategies,
        SearchPredicateBuilderInterface $predicateBuilder,
        ?KeysetCursor $cursor = null,
        ?Closure $pageProjector = null,
    ): KeysetDataProvider {
        $entityManager = $this->registry->getManagerForClass($entityClass);

        if (! $entityManager instanceof EntityManagerInterface) {
            throw new LogicException(sprintf('Keyset pagination needs "%s" to be a Doctrine ORM entity.', $entityClass));
        }

        $metadata = $entityManager->getClassMetadata($entityClass);

        if ($metadata->isIdentifierComposite || ! $metadata->hasField($metadata->getSingleIdentifierFieldName())) {
            throw new LogicException(sprintf('Keyset pagination needs "%s" to have a single-column identifier.', $entityClass));
        }

        $identifier = $metadata->getSingleIdentifierFieldName();

        foreach ($keyset as $field => $direction) {
            if (! $metadata->hasField($field) || $metadata->isNullable($field)) {
                throw new LogicException(sprintf('The keyset field "%s" must be a non-nullable column of "%s": a NULL key has no place in the order.', $field, $entityClass));
            }

            if ($field === $identifier && $field !== array_key_last($keyset)) {
                throw new LogicException(sprintf('The identifier "%s" of "%s" is unique, so it must be the last keyset field.', $field, $entityClass));
            }
        }

        // Rows that tie on every other key are ordered by their identifier, so no row repeats or
        // goes missing between pages.
        $last = array_key_last($keyset);
        $keyset[$identifier] ??= $last === null ? 'asc' : $keyset[$last];

        $configureQueryBuilder = fn (QueryBuilder $qb, DataTableRequest $request): QueryBuilder => $this->pipeline->apply(
            qb: $customizeQueryBuilder($qb, $request),
            request: $request,
            columns: $columns,
            filters: $filters,
            registry: $searchStrategies,
            predicateBuilder: $predicateBuilder,
        );

        return new KeysetDataProvider(
            entityManager: $entityManager,
            entityClass: $entityClass,
            identifier: $identifier,
            keys: $keyset,
            rowMapper: $rowMapper,
            identifiers: new DoctrineDataProvider(
                em: $entityManager,
                entityClass: $entityClass,
                rowMapper: $rowMapper,
                configureQueryBuilder: $configureQueryBuilder,
                pageProjector: $pageProjector,
                configureBaseQueryBuilder: $customizeQueryBuilder,
                columns: $columns,
                summarize: false,
            ),
            configureQueryBuilder: $configureQueryBuilder,
            configureBaseQueryBuilder: $customizeQueryBuilder,
            cursor: $cursor,
            pageProjector: $pageProjector,
            configuredFilters: $filters instanceof Filters && ! $filters->isEmpty(),
        );
    }
}
