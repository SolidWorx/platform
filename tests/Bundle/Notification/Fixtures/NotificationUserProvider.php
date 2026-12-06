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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Fixtures;

use Carbon\CarbonImmutable;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Ulid;
use function is_a;
use function str_contains;

/**
 * Serves one platform user, joined on 2026-01-01, with a ULID SQLite can bind (no NUL byte).
 *
 * @implements UserProviderInterface<User>
 */
final readonly class NotificationUserProvider implements UserProviderInterface
{
    private User $user;

    public function __construct()
    {
        $time = CarbonImmutable::parse('2026-01-01');
        do {
            $id = new Ulid(Ulid::generate($time));
            $time = $time->modify('+1 second');
        } while (str_contains($id->toBinary(), "\0"));

        $this->user = new NotificationUser($id);
    }

    public function user(): NotificationUser
    {
        return $this->user;
    }

    #[Override]
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        return $this->user;
    }

    #[Override]
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (! $user instanceof User) {
            throw new UnsupportedUserException();
        }

        return $this->user;
    }

    #[Override]
    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, allow_string: true);
    }
}
