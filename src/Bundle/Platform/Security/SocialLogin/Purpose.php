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
 * Why someone was sent to a provider.
 */
enum Purpose: string
{
    case Login = 'login';

    /**
     * A signed-in user wants to sign in with the provider from now on.
     */
    case Connect = 'connect';

    /**
     * A signed-in user proves who they are, see {@see \SolidWorx\Platform\PlatformBundle\Security\RecentLogin\RecentLogin}.
     */
    case Confirm = 'confirm';
}
