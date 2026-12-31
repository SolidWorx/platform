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
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;

#[CoversClass(UserPreferences::class)]
#[CoversClass(PlatformPreferences::class)]
final class UserPreferencesTest extends TestCase
{
    public function testAnUnsetPreferenceReturnsItsDefault(): void
    {
        self::assertSame('dashboard', $this->preferences()->get(new ClockTestUser(), 'landing_page'));
        self::assertSame('24', $this->preferences()->get(new ClockTestUser(), PlatformPreferences::TIME_FORMAT));
    }

    public function testTheWeekStartHasNoDefaultOfItsOwnSoTheTenantAndAppDefaultsApply(): void
    {
        $preferences = $this->preferences();
        $user = new ClockTestUser();

        self::assertNull($preferences->get($user, PlatformPreferences::WEEK_START));

        foreach (WeekStart::cases() as $weekStart) {
            $preferences->set($user, PlatformPreferences::WEEK_START, $weekStart->value);

            self::assertSame($weekStart->value, $preferences->get($user, PlatformPreferences::WEEK_START));
        }

        $preferences->set($user, PlatformPreferences::WEEK_START, null);

        self::assertSame([], $user->getPreferences());
    }

    public function testAnUnknownWeekStartIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->preferences()->set(new ClockTestUser(), PlatformPreferences::WEEK_START, 'friday');
    }

    public function testAStoredValueIsReturnedWithItsType(): void
    {
        $user = new ClockTestUser()->setPreferences([
            'digest' => '1',
            'landing_page' => 'reports',
        ]);

        self::assertTrue($this->preferences()->get($user, 'digest'));
        self::assertSame('reports', $this->preferences()->get($user, 'landing_page'));
    }

    public function testAStaleValueFallsBackToTheDefault(): void
    {
        $user = new ClockTestUser()->setPreferences([
            'landing_page' => 'nowhere',
        ]);

        self::assertSame('dashboard', $this->preferences()->get($user, 'landing_page'));
    }

    public function testSettingStoresTheValueAndNullRestoresTheDefault(): void
    {
        $user = new ClockTestUser();
        $preferences = $this->preferences();

        $preferences->set($user, 'landing_page', 'reports');
        $preferences->set($user, 'digest', false);

        self::assertSame([
            'landing_page' => 'reports',
            'digest' => false,
        ], $user->getPreferences());

        $preferences->set($user, 'landing_page', null);

        self::assertSame([
            'digest' => false,
        ], $user->getPreferences());
        self::assertSame('dashboard', $preferences->get($user, 'landing_page'));
    }

    public function testAnInvalidValueIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->preferences()->set(new ClockTestUser(), 'landing_page', 'nowhere');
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
                PlatformPreferences::WEEK_START => null,
                'landing_page' => 'dashboard',
                'digest' => false,
            ],
            $this->preferences()->all($user),
        );
    }

    private function preferences(): UserPreferences
    {
        return new UserPreferences(new PreferencesRegistry([
            new PlatformPreferences('24'),
            new readonly class() implements PreferenceProviderInterface {
                public function getPreferences(): iterable
                {
                    yield PreferenceDefinition::choice('landing_page', 'Opens on', [
                        'Dashboard' => 'dashboard',
                        'Reports' => 'reports',
                    ], 'dashboard');
                    yield PreferenceDefinition::bool('digest', 'Digest', true);
                }
            },
        ]));
    }
}
