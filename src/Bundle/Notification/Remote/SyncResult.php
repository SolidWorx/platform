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

namespace SolidWorx\Platform\NotificationBundle\Remote;

final readonly class SyncResult
{
    public function __construct(
        public int $upserted = 0,
        public int $revoked = 0,
        public ?string $skipped = null,
    ) {
    }
}
