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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\QueryBuilder;
use Override;
use function is_int;
use function is_string;

/**
 * A query builder whose queries see soft-deleted rows. Made by the repository's `withTrashed()` and
 * `onlyTrashed()`; build further `where`, `join` and `orderBy` parts on it as usual.
 */
final class TrashQueryBuilder extends QueryBuilder
{
    #[Override]
    public function getQuery(): TrashQuery
    {
        $query = parent::getQuery();

        $trashQuery = new TrashQuery($this->getEntityManager());
        $trashQuery->setDQL($query->getDQL() ?? '');

        foreach ($query->getParameters() as $parameter) {
            $type = $parameter->getType();
            $trashQuery->setParameter(
                $parameter->getName(),
                $parameter->getValue(),
                is_string($type) || is_int($type) || $type instanceof ParameterType || $type instanceof ArrayParameterType ? $type : null,
            );
        }

        $trashQuery->setFirstResult($query->getFirstResult());
        $trashQuery->setMaxResults($query->getMaxResults());

        foreach ($query->getHints() as $name => $value) {
            $trashQuery->setHint($name, $value);
        }

        return $trashQuery;
    }
}
