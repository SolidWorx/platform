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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;

#[CoversClass(PreferenceDefinition::class)]
final class PreferenceDefinitionTest extends TestCase
{
    #[DataProvider('coercions')]
    public function testStoredValuesAreCoercedToTheDeclaredType(PreferenceDefinition $definition, mixed $raw, bool | int | string | null $expected): void
    {
        self::assertSame($expected, $definition->coerce($raw));
    }

    /**
     * @return iterable<string, array{PreferenceDefinition, mixed, bool|int|string|null}>
     */
    public static function coercions(): iterable
    {
        yield 'bool from bool' => [PreferenceDefinition::bool('a', 'A'), true, true];
        yield 'bool from "1"' => [PreferenceDefinition::bool('a', 'A'), '1', true];
        yield 'bool from 0' => [PreferenceDefinition::bool('a', 'A'), 0, false];
        yield 'bool from junk' => [PreferenceDefinition::bool('a', 'A'), 'yes', null];
        yield 'int from int' => [PreferenceDefinition::int('a', 'A'), 5, 5];
        yield 'int from numeric string' => [PreferenceDefinition::int('a', 'A'), '-12', -12];
        yield 'int from float' => [PreferenceDefinition::int('a', 'A'), 1.5, null];
        yield 'string from string' => [PreferenceDefinition::string('a', 'A'), 'x', 'x'];
        yield 'string from int' => [PreferenceDefinition::string('a', 'A'), 1, null];
        yield 'choice in the list' => [PreferenceDefinition::choice('a', 'A', [
            'One' => 'one',
        ]), 'one', 'one'];
        yield 'choice outside the list' => [PreferenceDefinition::choice('a', 'A', [
            'One' => 'one',
        ]), 'two', null];
    }

    #[DataProvider('invalidKeys')]
    public function testTheKeyMustBeAValidFieldName(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);

        PreferenceDefinition::string($key, 'Label');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'a dot' => ['app.landing_page'];
        yield 'upper case' => ['WeekStart'];
        yield 'leading digit' => ['1st'];
        yield 'empty' => [''];
    }

    public function testAChoiceNeedsChoices(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PreferenceDefinition::choice('landing_page', 'Opens on', []);
    }

    public function testTheDefaultMustFitTheType(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PreferenceDefinition::choice('landing_page', 'Opens on', [
            'Dashboard' => 'dashboard',
        ], default: 'missing');
    }
}
