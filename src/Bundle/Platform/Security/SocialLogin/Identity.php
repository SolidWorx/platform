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

namespace SolidWorx\Platform\PlatformBundle\Security\SocialLogin;

/**
 * Who a provider says the user is.
 */
final readonly class Identity
{
    public function __construct(
        // Never changes at the provider, unlike the address.
        public string $id,
        public string $email,
        public bool $isEmailVerified,
        public string $firstName = '',
        public string $lastName = '',
    ) {
    }
}
