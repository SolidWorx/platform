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

namespace SolidWorx\Platform\DataGridBundle\Grid;

use LogicException;
use Override;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Contracts\DataProviderInterface;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\Filters;
use ReflectionClass;
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\DataGridBundle\Column\DoctrineColumnFactory;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetCursor;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProviderFactory;
use function iterator_to_array;
use function sprintf;

/**
 * Base class for every platform data grid.
 *
 * A grid is an upstream table that can be addressed by name (see
 * {@see GridNameResolver}) and that builds its columns from the entity's
 * Doctrine mapping when it declares none, neither in configureColumns() nor
 * through `#[DataTableColumn]` attributes.
 *
 * The platform's table defaults come from {@see DataGridDefaultsConfigurator},
 * which applies them to every table, so they need no hook here.
 *
 * `#[GridOptions(sortable: [...])]` limits sorting to the listed columns. It
 * applies to the columns this class builds; a grid that overrides
 * configureColumns() without calling the parent sets `orderable()` on its own
 * columns.
 *
 * `#[GridOptions(keyset: [...])]` pages the grid by keyset through
 * {@see KeysetDataProviderFactory}; createDataProvider() builds that provider.
 */
abstract class AbstractDataGrid extends AbstractDataTable
{
    private ?DoctrineColumnFactory $columnFactory = null;

    private ?KeysetDataProviderFactory $keysetDataProviderFactory = null;

    final public function setColumnFactory(DoctrineColumnFactory $columnFactory): void
    {
        $this->columnFactory = $columnFactory;
    }

    final public function setKeysetDataProviderFactory(KeysetDataProviderFactory $keysetDataProviderFactory): void
    {
        $this->keysetDataProviderFactory = $keysetDataProviderFactory;
    }

    /**
     * @return list<AbstractColumn>
     */
    #[Override]
    public function configureColumns(): iterable
    {
        $columns = iterator_to_array(parent::configureColumns(), preserve_keys: false);

        if ($columns === []) {
            $columns = $this->createDoctrineColumns();
        }

        $options = GridOptions::of(static::class);

        foreach ($columns as $column) {
            // Upstream drops an order on a column that is not orderable before it reaches the
            // query, so this is what keeps a crafted request from sorting by another column.
            $column->orderable($options->allowsSorting($column->getName(), $column->isOrderable()));
        }

        return $columns;
    }

    /**
     * A keyset grid reads its rows through the platform's keyset provider; any other grid keeps
     * upstream's offset-paged Doctrine provider.
     */
    #[Override]
    protected function createDataProvider(): ?DataProviderInterface
    {
        $keyset = GridOptions::of(static::class)->keyset;

        if ($keyset === null) {
            return parent::createDataProvider();
        }

        $entityClass = $this->resolveEntityClass() ?? throw new LogicException(sprintf('The keyset grid "%s" needs #[AsDataTable] to name the entity it pages.', static::class));

        $factory = $this->keysetDataProviderFactory ?? throw new LogicException(sprintf(
            'The keyset data provider factory was never injected into "%s". Grids must be registered as services so that the container can call setKeysetDataProviderFactory().',
            static::class,
        ));

        $filters = $this->configureFilters(new Filters());

        return $factory->create(
            entityClass: $entityClass,
            keyset: $keyset,
            rowMapper: $this->createRowMapper(),
            customizeQueryBuilder: $this->customizeQueryBuilder(...),
            columns: $this->getResolvedColumns(),
            // Filters declared through #[DataTableFilter] are not visible from here. Leaving them
            // out makes the provider refuse a request that sets one, rather than ignore it.
            filters: $filters->isEmpty() ? null : $filters,
            searchStrategies: $this->createSearchStrategyRegistry(),
            predicateBuilder: $this->createSearchPredicateBuilder(),
            cursor: KeysetCursor::fromRequest($this->getHttpRequest()),
            pageProjector: $this->projectPage(...),
        );
    }

    /**
     * @return list<AbstractColumn>
     */
    private function createDoctrineColumns(): array
    {
        $entityClass = $this->resolveEntityClass();

        if ($entityClass === null) {
            return [];
        }

        $columnFactory = $this->columnFactory ?? throw new LogicException(sprintf(
            'The Doctrine column factory was never injected into "%s". Grids must be registered as services so that the container can call setColumnFactory().',
            static::class,
        ));

        return $columnFactory->createForEntity($entityClass);
    }

    /**
     * @return class-string|null
     */
    private function resolveEntityClass(): ?string
    {
        $attributes = new ReflectionClass(static::class)->getAttributes(AsDataTable::class);

        if ($attributes === []) {
            return null;
        }

        return $attributes[0]->newInstance()->entityClass;
    }
}
