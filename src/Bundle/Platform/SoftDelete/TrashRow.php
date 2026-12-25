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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

/**
 * One item in the trash and what the signed-in user may do with it.
 */
final readonly class TrashRow
{
    public function __construct(
        public SoftDeletableInterface $item,
        public string $id,
        public string $name,
        public bool $canRestore,
        public bool $canPurge,
    ) {
    }
}
