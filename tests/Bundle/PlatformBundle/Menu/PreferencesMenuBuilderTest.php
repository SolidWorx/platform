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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Menu;

use Knp\Menu\Integration\Symfony\RoutingExtension;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditPreferences;
use SolidWorx\Platform\PlatformBundle\Menu\Options;
use SolidWorx\Platform\PlatformBundle\Menu\PreferencesMenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\ProfileMenu;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(PreferencesMenuBuilder::class)]
#[UsesClass(ProfileMenu::class)]
#[UsesClass(Options::class)]
final class PreferencesMenuBuilderTest extends TestCase
{
    public function testItAddsThePreferencesPageToTheProfileNavigation(): void
    {
        $urlGenerator = self::createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn(EditPreferences::PATH);

        $factory = new MenuFactory();
        $factory->addExtension(new RoutingExtension($urlGenerator));
        $menu = $factory->createItem('root');

        new PreferencesMenuBuilder()->build($menu);

        $item = $menu->getChild('Preferences');

        self::assertNotNull($item);
        self::assertSame(EditPreferences::PATH, $item->getUri());
        self::assertSame('preferences.title', $item->getLabel());
        self::assertSame('SolidWorxPlatform', $item->getExtra('translation_domain'));
    }

    public function testItSitsBelowThePlatformsOwnAccountEntries(): void
    {
        $attributes = new ReflectionMethod(PreferencesMenuBuilder::class, 'build')->getAttributes(MenuBuilder::class);

        self::assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();

        self::assertSame(ProfileMenu::NAME, $attribute->name);
        self::assertLessThan(ProfileMenu::PRIORITY_ACCOUNT, $attribute->priority);
        self::assertGreaterThan(0, $attribute->priority);
    }
}
