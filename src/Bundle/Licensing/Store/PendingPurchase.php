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

namespace SolidWorx\Platform\LicensingBundle\Store;

use SensitiveParameter;

final readonly class PendingPurchase
{
    public function __construct(
        public string $sessionId,
        #[SensitiveParameter]
        public string $claimSecret,
        public string $entitlement,
        public int $createdAt,
        public ?string $subject = null,
        public ?string $returnTo = null,
    ) {
    }
}
