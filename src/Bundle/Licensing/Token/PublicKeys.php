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

final class PublicKeys
{
    /**
     * Map of key id => base64 public key.
     */
    // TODO(release): fill from GET https://licensing.solidworx.co/v1/keys (live mode)
    public const array LIVE = [];
}
