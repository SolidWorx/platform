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

namespace SolidWorx\Platform\DataGridBundle\Attribute;

use Attribute;
use InvalidArgumentException;
use ReflectionClass;
use function array_is_list;
use function in_array;
use function is_string;
use function sprintf;
use function strtolower;

/**
 * Platform options for one data grid, declared next to `#[AsDataTable]`:
 *
 *     #[AsDataTable(Session::class)]
 *     #[GridOptions(sortable: ['startedAt'], keyset: ['startedAt' => 'desc'], maxSelection: 1000)]
 *     final class SessionDataGrid extends AbstractDataGrid
 *
 * - `sortable` lists the columns a user may sort by. Every other column the grid builds is made
 *   unsortable, and the server ignores a request that orders by one. Null keeps each column's own
 *   `orderable()` setting.
 * - `keyset` pages the grid with a keyset (cursor) instead of an offset, in the given order. The
 *   entity's identifier is appended as the last key when it is not listed, so rows that tie on the
 *   other keys keep a stable order. A keyset grid has a fixed order: no column is sortable.
 * - `maxSelection` replaces `datagrid.bulk.max_selection` for this grid's bulk actions.
 */
#[Attribute(flags: Attribute::TARGET_CLASS)]
final readonly class GridOptions
{
    /**
     * @var array<string, 'asc'|'desc'>|null
     */
    public ?array $keyset;

    /**
     * @param list<string>|null $sortable
     * @param array<string, string>|null $keyset field => `asc` or `desc`
     */
    public function __construct(
        public ?array $sortable = null,
        ?array $keyset = null,
        public ?int $maxSelection = null,
    ) {
        if ($sortable !== null && ! array_is_list($sortable)) {
            throw new InvalidArgumentException('GridOptions "sortable" must be a list of column names.');
        }

        if ($maxSelection !== null && $maxSelection < 1) {
            throw new InvalidArgumentException(sprintf('GridOptions "maxSelection" must be at least 1, %d given.', $maxSelection));
        }

        if ($keyset === null) {
            $this->keyset = null;

            return;
        }

        if ($keyset === [] || array_is_list($keyset)) {
            throw new InvalidArgumentException('GridOptions "keyset" must map at least one entity field to a direction, e.g. [\'startedAt\' => \'desc\'].');
        }

        $normalized = [];

        foreach ($keyset as $field => $direction) {
            $direction = strtolower($direction);

            if (! is_string($field) || ! in_array($direction, ['asc', 'desc'], strict: true)) {
                throw new InvalidArgumentException(sprintf('GridOptions "keyset" direction for "%s" must be "asc" or "desc".', $field));
            }

            $normalized[$field] = $direction;
        }

        $this->keyset = $normalized;
    }

    /**
     * The options a grid class declares, or the defaults when it declares none.
     *
     * @param class-string $class
     */
    public static function of(string $class): self
    {
        $attributes = new ReflectionClass($class)->getAttributes(self::class);

        return $attributes === [] ? new self() : $attributes[0]->newInstance();
    }

    public function isKeyset(): bool
    {
        return $this->keyset !== null;
    }

    /**
     * Whether a user may sort by the column, given the column's own setting.
     */
    public function allowsSorting(string $column, bool $orderable): bool
    {
        if ($this->keyset !== null) {
            return false;
        }

        return $orderable && ($this->sortable === null || in_array($column, $this->sortable, strict: true));
    }
}
