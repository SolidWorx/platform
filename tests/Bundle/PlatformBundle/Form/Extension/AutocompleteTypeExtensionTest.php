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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Form\Extension;

use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Form\Extension\AutocompleteTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\CountryTypeExtension;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\LocaleType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\Test\TypeTestCase;

#[CoversClass(AutocompleteTypeExtension::class)]
#[CoversClass(CountryTypeExtension::class)]
#[AllowMockObjectsWithoutExpectations]
final class AutocompleteTypeExtensionTest extends TypeTestCase
{
    /**
     * @param class-string<FormTypeInterface<mixed>> $type
     */
    #[DataProvider('dropdowns')]
    public function testEveryDropdownIsSearchableByDefault(string $type): void
    {
        self::assertTrue($this->autocompleteOf($type));
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function dropdowns(): iterable
    {
        yield 'choice' => [ChoiceType::class];
        yield 'timezone' => [TimezoneType::class];
        yield 'locale' => [LocaleType::class];
    }

    public function testItCanBeTurnedOffAndSkipsExpandedChoices(): void
    {
        self::assertFalse($this->autocompleteOf(ChoiceType::class, [
            'autocomplete' => false,
        ]));
        self::assertFalse($this->autocompleteOf(ChoiceType::class, [
            'expanded' => true,
        ]));
    }

    /**
     * Two controllers on one select would both mount tom-select, and the second one throws.
     */
    public function testACountryFieldUsesOneOfTheTwoControllers(): void
    {
        self::assertFalse($this->autocompleteOf(CountryType::class));

        $attr = $this->factory->create(CountryType::class, options: [
            'autocomplete' => true,
        ])->createView()->vars['attr'];

        self::assertIsArray($attr);
        self::assertArrayNotHasKey('data-controller', $attr);
    }

    /**
     * @param class-string<FormTypeInterface<mixed>> $type
     * @param array<string, mixed> $options
     */
    private function autocompleteOf(string $type, array $options = []): mixed
    {
        return $this->factory->create($type, options: $options)->getConfig()->getOption('autocomplete');
    }

    /**
     * @return list<FormTypeExtensionInterface<mixed>>
     */
    #[Override]
    protected function getTypeExtensions(): array
    {
        return [new AutocompleteTypeExtension(), new CountryTypeExtension(PlatformTranslator::create())];
    }
}
