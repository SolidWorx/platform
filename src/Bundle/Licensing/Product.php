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

namespace SolidWorx\Platform\LicensingBundle;

final readonly class Product
{
    public function __construct(
        public string $entitlement,
        public ?string $feature,
        public string $scope,
        public string $label,
        public string $description,
    ) {
    }

    public function isSubjectScoped(): bool
    {
        return $this->scope === 'subject';
    }
}
