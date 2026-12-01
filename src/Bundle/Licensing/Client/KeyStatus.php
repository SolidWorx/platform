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

namespace SolidWorx\Platform\LicensingBundle\Client;

final readonly class KeyStatus
{
    /**
     * @param string|null $key plaintext key, set by claim only
     * @param string      $status active|inactive|invalid|activation_limit|wrong_app|revoked
     */
    public function __construct(
        public ?string $key,
        public string $keyPrefix,
        public ?string $entitlement,
        public string $status,
    ) {
    }
}
