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

final readonly class LicenseResponse
{
    /**
     * @param list<string>    $entitlements
     * @param list<KeyStatus> $keys
     */
    public function __construct(
        public string $token,
        public array $entitlements,
        public array $keys,
    ) {
    }
}
