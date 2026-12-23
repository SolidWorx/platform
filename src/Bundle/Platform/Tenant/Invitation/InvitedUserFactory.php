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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Invitation;

use SolidWorx\Platform\PlatformBundle\Model\UserInterface;

/**
 * Creates the account of a person who signs up by accepting an invitation.
 *
 * The stock implementation builds the configured user class, which has to extend the platform's
 * {@see \SolidWorx\Platform\PlatformBundle\Model\User}. Alias your own implementation to the interface
 * when the user class has required fields, or to run your own sign-up (and a verification step) instead.
 */
interface InvitedUserFactory
{
    /**
     * A new, enabled user for the address, with the already hashed password. It is not persisted.
     *
     * The invitation was sent to the address, so following it proved the person reads it: the user
     * is created verified.
     */
    public function create(string $email, string $firstName, string $lastName, string $hashedPassword): UserInterface;
}
