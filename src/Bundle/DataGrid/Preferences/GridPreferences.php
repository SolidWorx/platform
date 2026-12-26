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

namespace SolidWorx\Platform\DataGridBundle\Preferences;

use InvalidArgumentException;
use function count;
use function is_array;
use function is_bool;
use function is_string;
use function preg_match;
use function sprintf;

/**
 * What one user chose for one grid: which columns are visible, and the row density. A null
 * value means the user never chose, so the grid's own default applies.
 */
final readonly class GridPreferences
{
    /**
     * More columns than any grid shows; it bounds what one user can store.
     */
    public const int MAX_COLUMNS = 100;

    /**
     * @param array<string, bool>|null $columns column name => visible
     */
    public function __construct(
        public ?array $columns = null,
        public ?Density $density = null,
    ) {
        if ($columns === null) {
            return;
        }

        if (count($columns) > self::MAX_COLUMNS) {
            throw new InvalidArgumentException(sprintf('A grid stores the visibility of at most %d columns.', self::MAX_COLUMNS));
        }

        foreach ($columns as $name => $visible) {
            if (! self::isColumnName($name)) {
                throw new InvalidArgumentException(sprintf('"%s" is not a column name.', $name));
            }
        }
    }

    /**
     * Reads what {@see self::toArray()} stored, dropping anything that no longer fits.
     */
    public static function fromArray(mixed $stored): self
    {
        if (! is_array($stored)) {
            return new self();
        }

        $columns = null;

        if (is_array($stored['columns'] ?? null)) {
            $columns = [];

            foreach ($stored['columns'] as $name => $visible) {
                if (is_string($name) && self::isColumnName($name) && is_bool($visible) && count($columns) < self::MAX_COLUMNS) {
                    $columns[$name] = $visible;
                }
            }
        }

        $density = is_string($stored['density'] ?? null) ? Density::tryFrom($stored['density']) : null;

        return new self($columns, $density);
    }

    public static function isColumnName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $name) === 1;
    }

    /**
     * These preferences with every choice $changes makes replacing the one made before.
     */
    public function merge(self $changes): self
    {
        return new self($changes->columns ?? $this->columns, $changes->density ?? $this->density);
    }

    /**
     * @return array{columns?: array<string, bool>, density?: string}
     */
    public function toArray(): array
    {
        $stored = [];

        if ($this->columns !== null) {
            $stored['columns'] = $this->columns;
        }

        if ($this->density instanceof Density) {
            $stored['density'] = $this->density->value;
        }

        return $stored;
    }
}
