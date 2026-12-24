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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Preferences;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Preferences\Density;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferences;
use function array_fill_keys;
use function range;

#[CoversClass(GridPreferences::class)]
final class GridPreferencesTest extends TestCase
{
    public function testAChangeReplacesOnlyWhatItSets(): void
    {
        $stored = new GridPreferences([
            'notes' => false,
        ], Density::Compact);

        $merged = $stored->merge(new GridPreferences(density: Density::Comfortable));

        $this->assertSame([
            'notes' => false,
        ], $merged->columns);
        $this->assertSame(Density::Comfortable, $merged->density);
    }

    public function testWhatIsStoredReadsBack(): void
    {
        $preferences = new GridPreferences([
            'notes' => false,
            'company.name' => true,
        ], Density::Compact);

        $this->assertEquals($preferences, GridPreferences::fromArray($preferences->toArray()));
    }

    public function testAStaleOrTamperedValueIsDropped(): void
    {
        $preferences = GridPreferences::fromArray([
            'columns' => [
                'notes' => 'yes',
                '<b>' => true,
                'seatCount' => false,
            ],
            'density' => 'huge',
        ]);

        $this->assertSame([
            'seatCount' => false,
        ], $preferences->columns);
        $this->assertNull($preferences->density);
        $this->assertSame([], GridPreferences::fromArray('nonsense')->toArray());
    }

    public function testTheNumberOfColumnsIsBounded(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GridPreferences(array_fill_keys(range('a', 'z'), true) + array_fill_keys(range(1000, 1100), true));
    }
}
