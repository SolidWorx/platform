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

use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function sprintf;

final readonly class DefaultInvitedUserFactory implements InvitedUserFactory
{
    /**
     * @param class-string<UserInterface> $userClass
     */
    public function __construct(
        #[Autowire(param: 'solidworx_platform.models.user')]
        private string $userClass,
    ) {
    }

    #[Override]
    public function create(string $email, string $firstName, string $lastName, string $hashedPassword): UserInterface
    {
        $user = new $this->userClass();

        if (! $user instanceof User) {
            throw new LogicException(sprintf('"%s" does not extend "%s", so invited people cannot be signed up with it. Alias your own %s.', $this->userClass, User::class, InvitedUserFactory::class));
        }

        return $user
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setPassword($hashedPassword)
            ->setEnabled(enabled: true)
            ->setVerified(verified: true);
    }
}
