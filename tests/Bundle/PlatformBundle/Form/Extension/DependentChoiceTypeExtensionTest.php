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

use const JSON_THROW_ON_ERROR;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Autocomplete\DependentChoices;
use SolidWorx\Platform\PlatformBundle\Autocomplete\StimulusAttributes;
use SolidWorx\Platform\PlatformBundle\Form\Extension\DependentChoiceTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\EntityAutocompleteTypeExtension;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\AutocompleteKernelTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\Category;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\DependentItemAutocompleteField;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete\Item;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use function array_column;
use function json_decode;

#[CoversClass(DependentChoiceTypeExtension::class)]
#[CoversClass(EntityAutocompleteTypeExtension::class)]
#[CoversClass(DependentChoices::class)]
final class DependentChoiceTypeExtensionTest extends AutocompleteKernelTestCase
{
    public function testThePreloadedFieldKnowsTheParentOfEveryChoice(): void
    {
        $view = $this->createForm()->createView()['item'];
        $attr = $view->vars['attr'];
        $this->assertIsArray($attr);

        $prefix = 'data-' . StimulusAttributes::CONTROLLER . '-';

        $this->assertSame('form_category', $attr[$prefix . 'depends-on-value'] ?? null);
        $this->assertIsString($attr[$prefix . 'parents-value'] ?? null);
        $this->assertSame([
            '1' => '1',
            '2' => '1',
            '3' => '2',
            '4' => '2',
        ], json_decode($attr[$prefix . 'parents-value'], associative: true, flags: JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey($prefix . 'parent-parameter-value', $attr);
    }

    public function testItAcceptsAChoiceOfTheSelectedParent(): void
    {
        $form = $this->createForm();
        $form->submit([
            'category' => '2',
            'item' => '3',
        ]);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(deep: true));
        $this->assertSame('Banana', $this->dataOf($form)->getName());
    }

    /**
     * @param array<string, string> $submitted
     */
    #[DataProvider('choicesOfAnotherParent')]
    public function testItRejectsAChoiceOfAnotherParent(array $submitted): void
    {
        $form = $this->createForm();
        $form->submit($submitted);

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $form->get('item')->getErrors());
        $this->assertSame('The selected choice is invalid.', $form->get('item')->getErrors()[0]->getMessage());
        $this->assertCount(0, $form->get('category')->getErrors());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function choicesOfAnotherParent(): iterable
    {
        yield 'another parent' => [[
            'category' => '1',
            'item' => '3',
        ]];
        yield 'no parent' => [[
            'category' => '',
            'item' => '1',
        ]];
    }

    public function testAMultipleFieldOnlyAcceptsChoicesOfTheSelectedParent(): void
    {
        $form = $this->createForm([
            'multiple' => true,
        ]);
        $form->submit([
            'category' => '1',
            'item' => ['1', '3'],
        ]);

        $this->assertCount(1, $form->get('item')->getErrors());

        $form = $this->createForm([
            'multiple' => true,
        ]);
        $form->submit([
            'category' => '1',
            'item' => ['1', '2'],
        ]);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(deep: true));
    }

    public function testAChoiceFieldCanDependOnAnotherChoiceField(): void
    {
        $form = $this->formFactory()->createBuilder(FormType::class)
            ->add('size', ChoiceType::class, [
                'choices' => [
                    'Small' => 's',
                    'Large' => 'l',
                ],
            ])
            ->add('variant', ChoiceType::class, [
                'choices' => [
                    'Small red' => 's-red',
                    'Large red' => 'l-red',
                ],
                'depends_on' => 'size',
                'choice_parent' => static fn (string $variant): string => $variant[0],
            ])
            ->getForm();

        $form->submit([
            'size' => 'l',
            'variant' => 's-red',
        ]);

        $this->assertCount(1, $form->get('variant')->getErrors());
    }

    public function testTheParentMustComeFirst(): void
    {
        $form = $this->formFactory()->createBuilder(FormType::class)
            ->add('item', EntityType::class, [
                'class' => Item::class,
                'depends_on' => 'category',
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
            ])
            ->getForm();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The "item" field depends on the "category" field, which must be added to the form before it.');

        $form->submit([
            'category' => '1',
            'item' => '1',
        ]);
    }

    public function testTheRemoteFieldOnlyReturnsTheChoicesOfTheParent(): void
    {
        $this->assertSame(['Banana', 'Blueberry'], array_column(self::optionsOf($this->fetchResults('dependent_item_autocomplete_field', [
            DependentChoices::PARENT_PARAMETER => '2',
        ])), 'text'));
        $this->assertSame(['Apple', 'Avocado'], array_column(self::optionsOf($this->fetchResults('dependent_item_autocomplete_field', [
            DependentChoices::PARENT_PARAMETER => '1',
        ])), 'text'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noParent(): iterable
    {
        yield 'empty' => [''];
        yield 'unknown' => ['99'];
        yield 'malformed' => ['not-an-id'];
    }

    #[DataProvider('noParent')]
    public function testTheRemoteFieldReturnsNothingWithoutAParent(string $parentValue): void
    {
        $this->assertSame([], self::optionsOf($this->fetchResults('dependent_item_autocomplete_field', [
            DependentChoices::PARENT_PARAMETER => $parentValue,
        ])));
    }

    public function testTheRemoteFieldSendsTheParentToItsEndpoint(): void
    {
        $view = $this->formFactory()->createBuilder(FormType::class)
            ->add('category', EntityType::class, [
                'class' => Category::class,
            ])
            ->add('item', DependentItemAutocompleteField::class)
            ->getForm()
            ->createView()['item'];

        $attr = $view->vars['attr'];
        $this->assertIsArray($attr);

        $prefix = 'data-' . StimulusAttributes::CONTROLLER . '-';

        $this->assertSame('form_category', $attr[$prefix . 'depends-on-value'] ?? null);
        $this->assertSame(DependentChoices::PARENT_PARAMETER, $attr[$prefix . 'parent-parameter-value'] ?? null);
        $this->assertArrayNotHasKey($prefix . 'parents-value', $attr);
    }

    /**
     * @param array<string, mixed> $itemOptions
     *
     * @return FormInterface<mixed>
     */
    private function createForm(array $itemOptions = []): FormInterface
    {
        return $this->formFactory()->createBuilder(FormType::class)
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'required' => false,
            ])
            ->add('item', EntityType::class, [
                'class' => Item::class,
                'depends_on' => 'category',
            ] + $itemOptions)
            ->getForm();
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function dataOf(FormInterface $form): Item
    {
        $item = $form->get('item')->getData();
        $this->assertInstanceOf(Item::class, $item);

        return $item;
    }
}
