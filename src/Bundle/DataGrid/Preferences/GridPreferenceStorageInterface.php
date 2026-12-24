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

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Keeps what each user chose for each grid. The platform stores it with the user's preferences
 * ({@see UserGridPreferenceStorage}); alias this interface to your own service to keep it
 * elsewhere.
 */
interface GridPreferenceStorageInterface
{
    /**
     * Whether this user has somewhere to keep grid preferences.
     */
    public function supports(UserInterface $user): bool;

    public function load(UserInterface $user, string $grid): GridPreferences;

    public function save(UserInterface $user, string $grid, GridPreferences $preferences): void;
}
