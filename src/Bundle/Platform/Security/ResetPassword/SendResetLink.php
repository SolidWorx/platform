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

namespace SolidWorx\Platform\PlatformBundle\Security\ResetPassword;

/**
 * Mails a reset link if the address has an account. A message, so that the page answers just as fast when it
 * has not.
 */
final readonly class SendResetLink
{
    public function __construct(
        public string $email,
        public string $locale,
    ) {
    }
}
