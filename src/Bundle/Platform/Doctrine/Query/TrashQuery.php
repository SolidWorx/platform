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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\Query;

use Doctrine\DBAL\Result;
use Doctrine\ORM\Query;
use Override;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;

/**
 * A query that runs with the soft delete filter lifted, so it sees soft-deleted rows.
 *
 * Only that filter is lifted: the tenant filter still applies, so a trashed row of another tenant
 * stays out of reach. The filter is put back as soon as the SQL has run, also when it throws.
 */
/**
 * @extends Query<mixed, mixed>
 */
final class TrashQuery extends Query
{
    #[Override]
    public function getSQL(): string | array
    {
        return $this->withoutSoftDeleteFilter(parent::getSQL(...));
    }

    #[Override]
    protected function _doExecute(): Result | int
    {
        return $this->withoutSoftDeleteFilter(parent::_doExecute(...));
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function withoutSoftDeleteFilter(callable $callback): mixed
    {
        $filters = $this->getEntityManager()->getFilters();

        if (! $filters->isEnabled(SoftDeletableInterface::FILTER)) {
            return $callback();
        }

        $filters->suspend(SoftDeletableInterface::FILTER);

        try {
            return $callback();
        } finally {
            $filters->restore(SoftDeletableInterface::FILTER);
        }
    }
}
