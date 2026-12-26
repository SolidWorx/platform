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
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use LogicException;
use Override;
use Pentiminax\UX\DataTables\Contracts\DataProviderInterface;
use Pentiminax\UX\DataTables\Contracts\IdentifierDataProviderInterface;
use Pentiminax\UX\DataTables\Contracts\RowMapperInterface;
use Pentiminax\UX\DataTables\DataProvider\DoctrineDataProvider;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Enum\DataSourceFeature;
use Pentiminax\UX\DataTables\Model\DataTableResult;
use Pentiminax\UX\DataTables\RowMapper\RowContext;
use function array_keys;
use function array_map;
use function array_reverse;
use function array_slice;
use function array_values;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_object;
use function is_string;
use function sprintf;

/**
 * Pages a Doctrine entity by keyset (`WHERE (started_at, id) < (:last_started_at, :last_id)`)
 * instead of LIMIT/OFFSET, so a deep page costs the same as the first and a row inserted meanwhile
 * does not shift the pages.
 *
 * Each page reads one row more than it shows to know whether another page follows, and answers
 * the cursors of its neighbours under the `summaries._keyset` key of the response, which the
 * platform's grid controller reads to drive its previous and next buttons.
 *
 * Every query goes through the entity manager, so Doctrine filters, the platform's tenant filter
 * included, apply as they do to the offset provider. Selecting every matching row and exporting are
 * delegated to upstream's {@see DoctrineDataProvider} over the same scoped query.
 */
final readonly class KeysetDataProvider implements DataProviderInterface, IdentifierDataProviderInterface
{
    /**
     * The `summaries` key the neighbouring cursors are answered under.
     */
    public const string META = '_keyset';

    private const string ALIAS = 'e';

    /**
     * @param class-string $entityClass
     * @param array<string, 'asc'|'desc'> $keys the order, ending with the identifier
     * @param Closure(QueryBuilder, DataTableRequest): QueryBuilder $configureQueryBuilder the grid's scope, search and filters
     * @param Closure(QueryBuilder, DataTableRequest): QueryBuilder $configureBaseQueryBuilder the grid's scope alone
     * @param (Closure(list<object>): (list<mixed>|null))|null $pageProjector
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $entityClass,
        private string $identifier,
        private array $keys,
        private RowMapperInterface $rowMapper,
        private DoctrineDataProvider $identifiers,
        private Closure $configureQueryBuilder,
        private Closure $configureBaseQueryBuilder,
        private ?KeysetCursor $cursor = null,
        private ?Closure $pageProjector = null,
        private bool $configuredFilters = false,
    ) {
    }

    #[Override]
    public function fetchData(DataTableRequest $request): DataTableResult
    {
        $qb = ($this->configureQueryBuilder)($this->newQueryBuilder(), $request);

        if ($qb->getDQLPart('groupBy') !== []) {
            throw new LogicException(sprintf('The keyset pagination of "%s" cannot page a grouped query. Remove the GROUP BY from customizeQueryBuilder() or page the grid by offset.', $this->entityClass));
        }

        $recordsTotal = 0;
        $recordsFiltered = 0;

        if (! $request->rowsOnly) {
            $recordsTotal = $this->count(($this->configureBaseQueryBuilder)($this->newQueryBuilder(), $request));
            $recordsFiltered = $this->count($qb);
        }

        // DataTables' "show all" length has no pages to walk.
        $length = $request->length > 0 ? $request->length : null;
        $cursor = $length !== null && $this->cursor instanceof KeysetCursor && count($this->cursor->values) === count($this->keys) ? $this->cursor : null;
        $backward = $cursor instanceof KeysetCursor && $cursor->backward;

        $rows = $this->keyRows($qb, $cursor, $backward, $length);
        $hasMore = $length !== null && count($rows) > $length;

        if ($length !== null) {
            $rows = array_slice($rows, 0, $length);
        }

        if ($backward) {
            $rows = array_reverse($rows);
        }

        $first = $rows[0] ?? null;
        $last = $rows === [] ? null : $rows[count($rows) - 1];

        $next = $backward ? $last : ($hasMore ? $last : null);
        $previous = $backward ? ($hasMore ? $first : null) : ($cursor instanceof KeysetCursor ? $first : null);

        $contexts = $this->project($this->loadEntities($rows));

        return new DataTableResult(
            recordsTotal: $recordsTotal,
            recordsFiltered: $recordsFiltered,
            data: array_map($this->rowMapper->map(...), $contexts),
            summaries: [
                self::META => [
                    'next' => $next === null ? null : KeysetCursor::encode($next),
                    'prev' => $previous === null ? null : KeysetCursor::encode($previous),
                ],
            ],
        );
    }

    #[Override]
    public function supports(DataSourceFeature $feature): bool
    {
        return match ($feature) {
            DataSourceFeature::SearchBuilder,
            DataSourceFeature::ColumnControl,
            DataSourceFeature::RowScope,
            DataSourceFeature::IdentifierCollection => true,
            DataSourceFeature::ConfiguredFilters => $this->configuredFilters,
            DataSourceFeature::Summaries => false,
        };
    }

    #[Override]
    public function iterateRows(DataTableRequest $request): iterable
    {
        return $this->identifiers->iterateRows($request);
    }

    #[Override]
    public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
    {
        return $this->identifiers->collectIdentifiers($request, $field);
    }

    #[Override]
    public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
    {
        return $this->identifiers->filterIdentifiersInScope($request, $ids, $field);
    }

    /**
     * The key values of the page's rows, in the database form a cursor carries, plus one row to
     * tell whether another page follows.
     *
     * @return list<list<bool|float|int|string>>
     */
    private function keyRows(QueryBuilder $qb, ?KeysetCursor $cursor, bool $backward, ?int $length): array
    {
        $fields = array_keys($this->keys);

        // DISTINCT: a search across a to-many association repeats a row once per joined child.
        $keyQb = (clone $qb)
            ->select(...array_map(static fn (string $field, int $index): string => sprintf('%s.%s AS ux_keyset_%d', self::ALIAS, $field, $index), $fields, array_keys($fields)))
            ->distinct()
            ->resetDQLPart('orderBy')
            ->setFirstResult(firstResult: null)
            ->setMaxResults($length === null ? null : $length + 1);

        foreach ($fields as $index => $field) {
            $ascending = ($this->keys[$field] === 'asc') !== $backward;
            $keyQb->addOrderBy('ux_keyset_' . $index, $ascending ? 'ASC' : 'DESC');
        }

        if ($cursor instanceof KeysetCursor) {
            $after = $keyQb->expr()->orX();

            foreach ($fields as $index => $field) {
                $condition = $keyQb->expr()->andX();

                for ($previous = 0; $previous < $index; ++$previous) {
                    $condition->add(sprintf('%s.%s = :ux_keyset_cursor_%d', self::ALIAS, $fields[$previous], $previous));
                }

                $ascending = ($this->keys[$field] === 'asc') !== $backward;
                $condition->add(sprintf('%s.%s %s :ux_keyset_cursor_%d', self::ALIAS, $field, $ascending ? '>' : '<', $index));
                $after->add($condition);
            }

            $keyQb->andWhere($after);

            foreach ($fields as $index => $field) {
                $keyQb->setParameter('ux_keyset_cursor_' . $index, $cursor->values[$index], $this->type($field)?->getBindingType() ?? ParameterType::STRING);
            }
        }

        $rows = [];

        foreach ($keyQb->getQuery()->getScalarResult() as $result) {
            if (! is_array($result)) {
                continue;
            }

            $row = [];

            foreach ($fields as $index => $field) {
                $row[] = $this->databaseValue($field, $result['ux_keyset_' . $index] ?? null);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The entities of the page, in the order of its key rows.
     *
     * @param list<list<bool|float|int|string>> $rows
     *
     * @return list<object>
     */
    private function loadEntities(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $position = count($this->keys) - 1;
        $ids = array_map(static fn (array $row): bool | float | int | string => $row[$position], $rows);

        /** @var list<object> $entities */
        $entities = $this->newQueryBuilder()
            ->andWhere(sprintf('%s.%s IN (:ux_keyset_ids)', self::ALIAS, $this->identifier))
            ->setParameter('ux_keyset_ids', $ids, $this->arrayBindingType())
            ->getQuery()
            ->getResult();

        $metadata = $this->entityManager->getClassMetadata($this->entityClass);
        $byId = [];

        foreach ($entities as $entity) {
            $byId[(string) $this->databaseValue($this->identifier, $metadata->getFieldValue($entity, $this->identifier))] = $entity;
        }

        $ordered = [];

        foreach ($ids as $id) {
            if (isset($byId[(string) $id])) {
                $ordered[] = $byId[(string) $id];
            }
        }

        return $ordered;
    }

    /**
     * Pairs each entity with what projectPage() made of it, as upstream's providers do.
     *
     * @param list<object> $entities
     *
     * @return list<mixed>
     */
    private function project(array $entities): array
    {
        $projected = $this->pageProjector instanceof Closure ? ($this->pageProjector)($entities) : null;

        if ($projected === null) {
            return $entities;
        }

        $projected = array_values($projected);

        if (count($projected) !== count($entities)) {
            throw new LogicException(sprintf('projectPage() returned %d items for a page of %d. A projector must keep the size and order of the page.', count($projected), count($entities)));
        }

        $contexts = [];

        foreach ($entities as $index => $entity) {
            $contexts[] = new RowContext($entity, $projected[$index]);
        }

        return $contexts;
    }

    private function count(QueryBuilder $qb): int
    {
        $result = (clone $qb)
            ->select(sprintf('COUNT(DISTINCT %s.%s)', self::ALIAS, $this->identifier))
            ->resetDQLPart('orderBy')
            ->setFirstResult(firstResult: null)
            ->setMaxResults(maxResults: null)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($result) ? (int) $result : 0;
    }

    private function newQueryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select(self::ALIAS)
            ->from($this->entityClass, self::ALIAS);
    }

    private function type(string $field): ?Type
    {
        $name = $this->entityManager->getClassMetadata($this->entityClass)->getTypeOfField($field);

        return $name === null ? null : $this->entityManager->getConnection()->getConfiguration()->getTypeProvider()->get($name);
    }

    /**
     * The value as the database stores it, which is what a cursor carries and binds.
     */
    private function databaseValue(string $field, mixed $value): bool | float | int | string
    {
        $type = $this->type($field);

        if (is_object($value) && $type instanceof Type) {
            $value = $type->convertToDatabaseValue($value, $this->entityManager->getConnection()->getDatabasePlatform());
        }

        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        throw new LogicException(sprintf('The keyset field "%s" of "%s" holds a value that cannot be a cursor. Keyset fields must be non-nullable scalar columns.', $field, $this->entityClass));
    }

    private function arrayBindingType(): ArrayParameterType
    {
        return match ($this->type($this->identifier)?->getBindingType()) {
            ParameterType::INTEGER => ArrayParameterType::INTEGER,
            ParameterType::BINARY => ArrayParameterType::BINARY,
            ParameterType::ASCII => ArrayParameterType::ASCII,
            default => ArrayParameterType::STRING,
        };
    }
}
