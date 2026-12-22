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

namespace SolidWorx\Platform\PlatformBundle\Menu;

use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditPreferences;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;

/**
 * The **Preferences** entry in the profile navigation. Its service only exists when
 * `platform.preferences.enabled` is on, which keeps a link to a missing route out of the menu.
 */
final class PreferencesMenuBuilder
{
    #[MenuBuilder(name: ProfileMenu::NAME, priority: ProfileMenu::PRIORITY_ACCOUNT - 10)]
    public function build(ItemInterface $menu): void
    {
        $menu->addChild(
            'Preferences',
            Options::create()
                ->label('preferences.title', SolidWorxPlatformBundle::TRANSLATION_DOMAIN)
                ->route(EditPreferences::ROUTE_NAME)
                ->icon('adjustments')
                ->build(),
        );
    }
}
