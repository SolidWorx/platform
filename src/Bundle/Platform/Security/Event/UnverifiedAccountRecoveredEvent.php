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

namespace SolidWorx\Platform\PlatformBundle\Security\Event;

use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when a password reset proves the email address of an account that was never verified.
 *
 * Someone else may have registered the address before its owner took the account over. Listen to it to
 * remove what still opens the account or receives its data: API tokens, connected apps, notification
 * channels. Changes to the user are saved right after the event.
 */
final class UnverifiedAccountRecoveredEvent extends Event
{
    public function __construct(
        private readonly UserInterface $user,
    ) {
    }

    public function getUser(): UserInterface
    {
        return $this->user;
    }
}
