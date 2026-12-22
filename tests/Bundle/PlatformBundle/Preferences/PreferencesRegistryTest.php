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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Preferences;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceProviderInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferencesRegistry;
use function array_values;

#[CoversClass(PreferencesRegistry::class)]
final class PreferencesRegistryTest extends TestCase
{
    public function testItCollectsTheDefinitionsOfEveryProviderHighestPriorityFirst(): void
    {
        $registry = new PreferencesRegistry([
            self::provider(PreferenceDefinition::bool('digest', 'Digest')),
            self::provider(PreferenceDefinition::bool('urgent', 'Urgent', priority: 10), PreferenceDefinition::bool('quiet', 'Quiet')),
        ]);

        self::assertSame(['urgent', 'digest', 'quiet'], array_keys($registry->all()));
        self::assertTrue($registry->has('digest'));
        self::assertFalse($registry->has('missing'));
        self::assertSame('Urgent', $registry->get('urgent')->label);
    }

    public function testAKeyRegisteredTwiceIsAnError(): void
    {
        $registry = new PreferencesRegistry([
            self::provider(PreferenceDefinition::bool('digest', 'Digest')),
            self::provider(PreferenceDefinition::bool('digest', 'Digest again')),
        ]);

        $this->expectException(LogicException::class);

        $registry->all();
    }

    public function testAnUnknownKeyIsAnError(): void
    {
        $this->expectException(LogicException::class);

        new PreferencesRegistry([])->get('missing');
    }

    private static function provider(PreferenceDefinition ...$definitions): PreferenceProviderInterface
    {
        return new readonly class(array_values($definitions)) implements PreferenceProviderInterface {
            /**
             * @param list<PreferenceDefinition> $definitions
             */
            public function __construct(
                private array $definitions
            ) {
            }

            public function getPreferences(): iterable
            {
                return $this->definitions;
            }
        };
    }
}
