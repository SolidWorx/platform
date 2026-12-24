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
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use ReflectionClass;
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\DataGridBundle\Column\DoctrineColumnFactory;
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
 */
abstract class AbstractDataGrid extends AbstractDataTable
{
    private ?DoctrineColumnFactory $columnFactory = null;

    final public function setColumnFactory(DoctrineColumnFactory $columnFactory): void
    {
        $this->columnFactory = $columnFactory;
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
