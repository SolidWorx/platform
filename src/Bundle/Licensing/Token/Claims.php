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

namespace SolidWorx\Platform\LicensingBundle\Token;

final readonly class Claims
{
    /**
     * @param array<string, int|null> $entitlements entitlement => until (null means no end date)
     */
    public function __construct(
        public int $issuedAt,
        public int $refreshAfter,
        public int $expiresAt,
        public array $entitlements,
    ) {
    }

    public function grants(string $entitlement, int $now): bool
    {
        if ($now >= $this->expiresAt || ! array_key_exists($entitlement, $this->entitlements)) {
            return false;
        }

        $until = $this->entitlements[$entitlement];

        return $until === null || $now < $until;
    }

    public function needsRefresh(int $now): bool
    {
        return $now >= $this->refreshAfter;
    }
}
