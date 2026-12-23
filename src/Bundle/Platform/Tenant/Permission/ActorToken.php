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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Permission;

use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;

/**
 * A token that carries a user, so voters can be asked about someone who is not the signed-in user.
 */
final class ActorToken extends AbstractToken
{
    public function __construct(UserInterface $user)
    {
        parent::__construct($user->getRoles());
        $this->setUser($user);
    }
}
