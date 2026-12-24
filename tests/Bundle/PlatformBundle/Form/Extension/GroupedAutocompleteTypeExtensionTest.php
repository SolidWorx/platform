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

use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceRenderData;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceSections;
use SolidWorx\Platform\PlatformBundle\Autocomplete\StimulusAttributes;
use SolidWorx\Platform\PlatformBundle\Form\Extension\EntityAutocompleteTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\GroupedAutocompleteTypeExtension;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\AutocompleteKernelTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\Item;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormView;
use function array_column;
use function array_count_values;
use function array_keys;
use function array_map;
use function array_values;
use function explode;

#[CoversClass(GroupedAutocompleteTypeExtension::class)]
#[CoversClass(EntityAutocompleteTypeExtension::class)]
#[CoversClass(ChoiceSections::class)]
#[CoversClass(ChoiceRenderData::class)]
final class GroupedAutocompleteTypeExtensionTest extends AutocompleteKernelTestCase
{
    public function testRemoteResultsReturnGroupsWithTheRecentSectionFirst(): void
    {
        $this->sections()->recent = [3];
        $this->sections()->favourites = [1, 3];

        $results = $this->fetchResults('item_autocomplete_field');

        $this->assertIsArray($results['optgroups'] ?? null);
        $this->assertSame(['Recent', 'Favourites', 'Alpha', 'Beta'], array_column($results['optgroups'], 'label'));

        $groups = [];

        foreach (self::optionsOf($results) as $option) {
            $this->assertIsString($option['text'] ?? null);
            $this->assertIsArray($option['group_by'] ?? null);
            $groups[$option['text']] = $option['group_by'];
        }

        // Recent first, then the favourites, each choice once: the recent favourite only under Recent.
        $this->assertSame([
            'Banana' => ['Recent'],
            'Apple' => ['Favourites'],
            'Avocado' => ['Alpha'],
            'Blueberry' => ['Beta'],
        ], $groups);
    }

    public function testRemoteResultsAreGroupedWithoutSections(): void
    {
        $results = $this->fetchResults('item_autocomplete_field');

        $this->assertIsArray($results['optgroups'] ?? null);
        $this->assertSame(['Alpha', 'Beta'], array_column($results['optgroups'], 'label'));
        $this->assertSame(['Apple', 'Avocado', 'Banana', 'Blueberry'], array_column(self::optionsOf($results), 'text'));
    }

    public function testASearchKeepsTheMatchingRecentChoicesFirst(): void
    {
        $this->sections()->recent = [4];

        $results = $this->fetchResults('item_autocomplete_field', [
            'query' => 'b',
        ]);

        $this->assertIsArray($results['optgroups'] ?? null);
        $this->assertSame(['Recent', 'Beta'], array_column($results['optgroups'], 'label'));
        $this->assertSame(['Blueberry', 'Banana'], array_column(self::optionsOf($results), 'text'));
    }

    public function testRemoteResultsCarryTheColourAndTheSecondaryLabel(): void
    {
        $options = [];

        foreach (self::optionsOf($this->fetchResults('item_autocomplete_field')) as $option) {
            $this->assertIsString($option['text'] ?? null);
            $options[$option['text']] = $option;
        }

        $this->assertSame('#206bc4', $options['Apple'][ChoiceRenderData::COLOR] ?? null);
        $this->assertSame('A-1', $options['Apple'][ChoiceRenderData::SECONDARY_LABEL] ?? null);
        $this->assertSame('green', $options['Avocado'][ChoiceRenderData::COLOR] ?? null);
        $this->assertSame('B-2', $options['Blueberry'][ChoiceRenderData::SECONDARY_LABEL] ?? null);

        // A value that is not a colour never reaches the browser.
        $this->assertArrayNotHasKey(ChoiceRenderData::COLOR, $options['Blueberry']);
    }

    public function testPreloadedChoicesListTheRecentSectionFirst(): void
    {
        $view = $this->formFactory()->create(EntityType::class, options: [
            'class' => Item::class,
            'group_by' => 'category.name',
            'recent_choices' => fn (): array => [$this->item(3)],
            'favourite_choices' => fn (): array => [$this->item(1), $this->item(3)],
        ])->createView();

        $this->assertSame([
            'Recent' => ['Banana'],
            'Favourites' => ['Apple'],
        ], self::labels($view->vars['preferred_choices']));

        // The sections do not repeat their choices in the normal groups, nor draw a separator.
        $this->assertSame([
            'Alpha' => ['Avocado'],
            'Beta' => ['Blueberry'],
        ], self::labels($view->vars['choices']));
        $this->assertNull($view->vars['separator']);
    }

    public function testSectionsWorkForAChoiceFieldWithoutGroups(): void
    {
        $view = $this->formFactory()->create(ChoiceType::class, options: [
            'choices' => [
                'One' => 1,
                'Two' => 2,
                'Three' => 3,
            ],
            'recent_choices' => [2],
            'favourite_choices' => static fn (): array => [3],
        ])->createView();

        $this->assertSame([
            'Recent' => ['Two'],
            'Favourites' => ['Three'],
        ], self::labels($view->vars['preferred_choices']));
        $this->assertSame(['One'], self::labels($view->vars['choices']));
    }

    public function testPreloadedChoicesCarryTheColourAndTheSecondaryLabel(): void
    {
        $view = $this->formFactory()->create(EntityType::class, options: [
            'class' => Item::class,
            'choice_color' => static fn (Item $item): string => $item->getColor(),
            'choice_secondary_label' => 'code',
            'choice_attr' => static fn (Item $item): array => [
                'data-name' => $item->getName(),
            ],
        ])->createView();

        $attr = [];

        $choices = $view->vars['choices'];
        $this->assertIsArray($choices);

        foreach ($choices as $choice) {
            $this->assertInstanceOf(ChoiceView::class, $choice);
            $attr[self::labelOf($choice)] = $choice->attr;
        }

        $this->assertSame([
            'data-name' => 'Apple',
            'data-color' => '#206bc4',
            'data-secondary-label' => 'A-1',
        ], $attr['Apple']);
        $this->assertSame([
            'data-name' => 'Blueberry',
            'data-secondary-label' => 'B-2',
        ], $attr['Blueberry']);

        $this->assertSame([StimulusAttributes::CONTROLLER, 'symfony--ux-autocomplete--autocomplete'], self::controllersOf($view));
    }

    public function testAFieldWithoutTheOptionsIsLeftAlone(): void
    {
        $view = $this->formFactory()->create(EntityType::class, options: [
            'class' => Item::class,
        ])->createView();

        $this->assertSame('-------------------', $view->vars['separator']);
        $this->assertSame(['symfony--ux-autocomplete--autocomplete'], self::controllersOf($view));
    }

    public function testAChoiceIsInOneSectionOnly(): void
    {
        $sections = ChoiceSections::from([1, 2, 2], static fn (): array => [2, 3]);

        $this->assertSame([1, 2, 3], $sections->choices());
        $this->assertSame(0, $sections->positionOf(1));
        $this->assertSame(2, $sections->positionOf(3));
        $this->assertFalse($sections->positionOf(4));
    }

    /**
     * The labels of the choice views, keyed by group.
     *
     * @return array<int|string, mixed>
     */
    private static function labels(mixed $views): array
    {
        self::assertIsArray($views);
        $labels = [];

        foreach ($views as $view) {
            if ($view instanceof ChoiceGroupView) {
                self::assertIsString($view->label);
                $labels[$view->label] = array_values(array_map(self::labelOf(...), $view->choices));

                continue;
            }

            $labels[] = self::labelOf($view);
        }

        return $labels;
    }

    private static function labelOf(mixed $view): string
    {
        self::assertInstanceOf(ChoiceView::class, $view);
        self::assertIsString($view->label);

        return $view->label;
    }

    /**
     * @return list<string>
     */
    private static function controllersOf(FormView $view): array
    {
        $attr = $view->vars['attr'];
        self::assertIsArray($attr);
        $controllers = $attr['data-controller'] ?? '';
        self::assertIsString($controllers);

        $tokens = explode(' ', $controllers);
        self::assertSame(array_keys(array_count_values($tokens)), $tokens, 'A controller is mounted twice.');

        return $tokens;
    }
}
