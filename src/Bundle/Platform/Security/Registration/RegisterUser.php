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

namespace SolidWorx\Platform\PlatformBundle\Security\Registration;

use SensitiveParameter;

/**
 * Creates the account someone signed up for. A message, so that the page answers just as fast whether or
 * not the address has an account already.
 */
final readonly class RegisterUser
{
    public function __construct(
        public string $email,
        public string $firstName,
        public string $lastName,
        #[SensitiveParameter]
        public string $hashedPassword,
        public string $locale,
        public ?string $timezone = null,
    ) {
    }
}
