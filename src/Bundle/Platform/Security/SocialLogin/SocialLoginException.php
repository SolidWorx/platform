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

use RuntimeException;
use Throwable;

/**
 * Signing in with a provider did not work out.
 */
final class SocialLoginException extends RuntimeException
{
    /**
     * @param string $reason the name of the text under `social_login.error` that says so to the user
     */
    public function __construct(
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Social login failed: ' . $reason, previous: $previous);
    }
}
