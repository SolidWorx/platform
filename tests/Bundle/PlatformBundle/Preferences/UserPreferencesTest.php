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

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Preferences\PlatformPreferences;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceProviderInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferencesRegistry;
use SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;

#[CoversClass(UserPreferences::class)]
#[CoversClass(PlatformPreferences::class)]
final class UserPreferencesTest extends TestCase
{
    public function testAnUnsetPreferenceReturnsItsDefault(): void
    {
        self::assertSame('mon', $this->preferences()->get(new ClockTestUser(), 'week_start'));
        self::assertSame('24', $this->preferences()->get(new ClockTestUser(), PlatformPreferences::TIME_FORMAT));
    }

    public function testAStoredValueIsReturnedWithItsType(): void
    {
        $user = new ClockTestUser()->setPreferences([
            'digest' => '1',
            'week_start' => 'sun',
        ]);

        self::assertTrue($this->preferences()->get($user, 'digest'));
        self::assertSame('sun', $this->preferences()->get($user, 'week_start'));
    }

    public function testAStaleValueFallsBackToTheDefault(): void
    {
        $user = new ClockTestUser()->setPreferences([
            'week_start' => 'someday',
        ]);

        self::assertSame('mon', $this->preferences()->get($user, 'week_start'));
    }

    public function testSettingStoresTheValueAndNullRestoresTheDefault(): void
    {
        $user = new ClockTestUser();
        $preferences = $this->preferences();

        $preferences->set($user, 'week_start', 'sun');
        $preferences->set($user, 'digest', false);

        self::assertSame([
            'week_start' => 'sun',
            'digest' => false,
        ], $user->getPreferences());

        $preferences->set($user, 'week_start', null);

        self::assertSame([
            'digest' => false,
        ], $user->getPreferences());
        self::assertSame('mon', $preferences->get($user, 'week_start'));
    }

    public function testAnInvalidValueIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->preferences()->set(new ClockTestUser(), 'week_start', 'someday');
    }

    public function testAnUnregisteredPreferenceIsRefused(): void
    {
        $this->expectException(LogicException::class);

        $this->preferences()->get(new ClockTestUser(), 'missing');
    }

    public function testAllReturnsEveryRegisteredPreferenceWithDefaultsApplied(): void
    {
        $user = new ClockTestUser()->setPreferences([
            'digest' => false,
        ]);

        self::assertSame(
            [
                PlatformPreferences::TIME_FORMAT => '24',
                'week_start' => 'mon',
                'digest' => false,
            ],
            $this->preferences()->all($user),
        );
    }

    private function preferences(): UserPreferences
    {
        return new UserPreferences(new PreferencesRegistry([
            new PlatformPreferences('24'),
            new readonly class implements PreferenceProviderInterface {
                public function getPreferences(): iterable
                {
                    yield PreferenceDefinition::choice('week_start', 'Week starts on', [
                        'Monday' => 'mon',
                        'Sunday' => 'sun',
                    ], 'mon');
                    yield PreferenceDefinition::bool('digest', 'Digest', true);
                }
            },
        ]));
    }
}
