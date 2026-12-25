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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\Tool\ActorProviderInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The signed-in user, for Gedmo's blameable fields. Null when nobody is signed in (a command, a worker).
 *
 * The user comes back as a managed reference, so a user loaded by another entity manager, or detached
 * by `clear()`, does not trip the unit of work.
 */
final readonly class SecurityActorProvider implements ActorProviderInterface
{
    public function __construct(
        private Security $security,
        private ManagerRegistry $registry,
    ) {
    }

    public function getActor(): ?UserInterface
    {
        $user = $this->security->getUser();

        if (! $user instanceof UserInterface) {
            return null;
        }

        $entityManager = $this->registry->getManagerForClass($user::class);
        $reference = $entityManager instanceof EntityManagerInterface ? $entityManager->getReference($user::class, $user->getId()) : null;

        return $reference instanceof UserInterface ? $reference : $user;
    }
}
