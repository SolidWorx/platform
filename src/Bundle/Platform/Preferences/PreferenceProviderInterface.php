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

namespace SolidWorx\Platform\PlatformBundle\Preferences;

/**
 * Implement it in a service to add fields to the profile "Preferences" page. It is autoconfigured:
 * the class only has to exist in a directory the application registers as services.
 *
 *     final class AppPreferences implements PreferenceProviderInterface
 *     {
 *         public function getPreferences(): iterable
 *         {
 *             yield PreferenceDefinition::choice('landing_page', 'Open the app on', ['Dashboard' => 'dashboard', 'Reports' => 'reports'], default: 'dashboard');
 *         }
 *     }
 */
interface PreferenceProviderInterface
{
    /**
     * @return iterable<PreferenceDefinition>
     */
    public function getPreferences(): iterable;
}
