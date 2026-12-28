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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\ResetPasswordRequestRepository;

/**
 * Removes a user's open password reset links when their email address changes.
 *
 * Opening a link verifies the account's current address, but only proves who reads mail at the
 * address it was sent to. Removed from the container while password reset is disabled.
 */
#[AsDoctrineListener(event: Events::preUpdate)]
final readonly class ResetLinkRemovalListener
{
    public function __construct(
        private ResetPasswordRequestRepository $requests,
    ) {
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $user = $args->getObject();

        if ($user instanceof UserInterface && $args->hasChangedField('email')) {
            $this->requests->removeRequests($user);
        }
    }
}
