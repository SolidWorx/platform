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
     * A placeholder for a malformed entry: neither dropped nor accepted.
     */
    public const string UNKNOWN = 'unknown';

    /**
     * @param string|null $key       plaintext key, set by claim only
     * @param string      $keyPrefix empty for a malformed entry
     * @param string      $status    active|inactive|invalid|activation_limit|wrong_app|revoked|retry_later|unknown
     * @param string|null $subject   what a subject-scoped key is bound to; null for any other key
     */
    public function __construct(
        public ?string $key,
        public string $keyPrefix,
        public ?string $entitlement,
        public string $status,
        public ?string $subject = null,
    ) {
    }
}
