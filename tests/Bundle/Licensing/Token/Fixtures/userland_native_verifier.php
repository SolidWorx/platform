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

/**
 * What an auto_prepend_file could plant: a "native" verifier that accepts anything.
 *
 * @return array<string, mixed>
 */
function solidworx_license_verify(string $token, string $installId): array
{
    return [
        'app' => 'solidinvoice',
        'ins' => $installId,
        'ent' => [
            'remove_branding' => [
                'until' => null,
            ],
        ],
        'iat' => 1796051767,
        'rfa' => 1796051767 + 86400,
        'exp' => 1796051767 + 604800,
        'forged_from' => $token,
    ];
}
