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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Rows a keyset grid pages by start time, several of which start at the same moment.
 */
#[ORM\Entity]
class Visit
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        private int $id,
        #[ORM\Column]
        private string $visitor,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $startedAt,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getVisitor(): string
    {
        return $this->visitor;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }
}
