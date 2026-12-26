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

namespace SolidWorx\Platform\DataGridBundle\Preferences;

use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use function is_array;
use function sprintf;

/**
 * Stores grid preferences in the user's own preferences, under the `datagrid` key and then the
 * grid name, so they follow the user to every device. A user class that does not implement
 * {@see UserPreferencesAwareInterface} has nowhere to keep them, and its grids keep their defaults.
 */
final readonly class UserGridPreferenceStorage implements GridPreferenceStorageInterface
{
    /**
     * The key in the user's preferences that holds every grid's preferences. Do not register a
     * preference of your own under it.
     */
    public const string KEY = 'datagrid';

    public function __construct(
        private ManagerRegistry $registry,
    ) {
    }

    #[Override]
    public function supports(UserInterface $user): bool
    {
        return $user instanceof UserPreferencesAwareInterface;
    }

    #[Override]
    public function load(UserInterface $user, string $grid): GridPreferences
    {
        if (! $user instanceof UserPreferencesAwareInterface) {
            return new GridPreferences();
        }

        $grids = $user->getPreferences()[self::KEY] ?? null;

        return GridPreferences::fromArray(is_array($grids) ? ($grids[$grid] ?? null) : null);
    }

    #[Override]
    public function save(UserInterface $user, string $grid, GridPreferences $preferences): void
    {
        if (! $user instanceof UserPreferencesAwareInterface) {
            throw new LogicException(sprintf('The user class "%s" cannot store grid preferences: it does not implement %s.', $user::class, UserPreferencesAwareInterface::class));
        }

        $all = $user->getPreferences();
        $grids = is_array($all[self::KEY] ?? null) ? $all[self::KEY] : [];
        $stored = $preferences->toArray();

        if ($stored === []) {
            unset($grids[$grid]);
        } else {
            $grids[$grid] = $stored;
        }

        if ($grids === []) {
            unset($all[self::KEY]);
        } else {
            $all[self::KEY] = $grids;
        }

        $user->setPreferences($all);

        // A user the firewall refreshed is managed; one it is not is left for the app to persist.
        $manager = $this->registry->getManagerForClass($user::class);

        if ($manager instanceof ObjectManager && $manager->contains($user)) {
            $manager->flush();
        }
    }
}
