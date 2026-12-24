---
title: "Grouped autocomplete"
description: "Recent and Favourites sections, groups, colour dots, secondary labels and cascading (dependent) fields for every searchable choice and entity field, preloaded or loaded over Ajax."
---

**Extends:** `ChoiceType` and everything built on it (`EntityType`, `EnumType`, …), and the
`#[AsEntityAutocompleteField]` types of Symfony UX Autocomplete
**Extended by:** `SolidWorx\Platform\PlatformBundle\Form\Extension\GroupedAutocompleteTypeExtension`,
`DependentChoiceTypeExtension` and `EntityAutocompleteTypeExtension`
**Stores:** the same data as the field it extends

## Overview

Every choice field is already a [searchable dropdown](./index.md#searchable-dropdowns). These form
extensions add options to it for long lists:

- **Sections**: "Recent" and "Favourites" at the top, then the normal groups from `group_by`.
- **Render hooks**: a colour dot and a secondary label (a code, a reference) next to each option.
- **Cascading fields**: a field that only offers the choices of the value picked in another field,
  such as the items of the selected category.

Key properties:

- **Preloaded and Ajax alike**: the options work on fields that render all their choices, and on
  `#[AsEntityAutocompleteField]` fields that load them from UX Autocomplete's endpoint.
- **Checked on the server**: a cascading field rejects a choice of another parent, whatever the
  browser sends.
- **Graceful degradation**: the groups are real `<optgroup>`s, so a plain `<select>` still shows them.
- **Zero wiring**: the extensions are auto-registered by `PlatformBundle`, and the
  [`autocomplete` Stimulus controller](../frontend/controllers.md#autocomplete) is mounted next to UX
  Autocomplete's only on the fields that use these options.

## Requirements

Symfony UX Autocomplete must be set up as described in [Searchable dropdowns](./index.md#searchable-dropdowns),
including its route for Ajax fields. The frontend assets must be built:

```bash
cd assets
bun install
bun run build
```

## Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `group_by` | Symfony's option | `null` | Groups the choices under headings, as in any choice field. |
| `recent_choices` | `iterable` \| `callable` \| `null` | `null` | The choices to list first, under "Recent". A callable returning one is called once, when the field is built. |
| `favourite_choices` | `iterable` \| `callable` \| `null` | `null` | The choices to list next, under "Favourites". |
| `choice_color` | `string` (property path) \| `PropertyPath` \| `callable` \| `null` | `null` | A choice's colour, drawn as a dot: a hex code (`#206bc4`) or a Tabler colour name (`blue`, `green-lt`, `primary`). Anything else is dropped. |
| `choice_secondary_label` | `string` (property path) \| `PropertyPath` \| `callable` \| `null` | `null` | Text shown after the label, such as a code. |
| `depends_on` | `string` \| `null` | `null` | The name of the parent field, a sibling added **before** this one. |
| `choice_parent` | `string` (property path) \| `PropertyPath` \| `callable` \| `null` | the `depends_on` name | The parent choice of a choice. With `'depends_on' => 'category'` it reads `$item->getCategory()`. |
| `filter_by_parent` | `callable` \| `null` | `null` | `#[AsEntityAutocompleteField]` only: `callable(QueryBuilder $qb, string $parentValue, string $rootAlias): void`, restricting the Ajax results to the parent value. |

Callables for `choice_color`, `choice_secondary_label` and `choice_parent` receive the choice (and its
key and value), like Symfony's `choice_label`.

## Sections

The examples use two entities: a `Category` with a `name`, and an `Item` with a `name`, a `code`, a
`color` and a `category` (a many-to-one association).

```php
use Symfony\Bridge\Doctrine\Form\Type\EntityType;

$builder->add('item', EntityType::class, [
    'class' => Item::class,
    'choice_label' => 'name',
    'group_by' => 'category.name',
    'recent_choices' => $this->recentItems->forUser($user),
    'favourite_choices' => fn (): array => $this->favourites->itemsOf($user),
    'choice_color' => 'color',
    'choice_secondary_label' => 'code',
]);
```

The dropdown then lists:

1. **Recent**: the recent choices, in the order given;
2. **Favourites**: the favourite choices, in the order given;
3. the normal groups from `group_by`, with every remaining choice.

Each choice appears **once**, in the first place it belongs: a recent favourite shows under Recent
only, and neither section repeats its choices in their normal group. The order stays while the user
searches, so a matching recent choice stays on top. The section headings are translated
(`autocomplete.recent` and `autocomplete.favourites` in the `SolidWorxPlatform` domain).

Sections work without `group_by` too: the sections come first, then the other choices without a
heading.

Choices are matched strictly (`===`), so pass the choices the field offers: the entities of an entity
field (loaded from the same entity manager, which keeps them identical), or the values of a
`ChoiceType`:

```php
$builder->add('size', ChoiceType::class, [
    'choices' => ['Small' => 's', 'Medium' => 'm', 'Large' => 'l'],
    'recent_choices' => ['m'],
]);
```

The sections are built on Symfony's `preferred_choices`. You can still pass your own: an array is
added after the sections and keeps working over Ajax; a callable or property path only works on
preloaded fields.

## Render hooks

`choice_color` and `choice_secondary_label` draw each option as a colour dot, the label, and the
secondary label at the end, in the dropdown and on the selected item:

```php
$builder->add('category', EntityType::class, [
    'class' => Category::class,
    'choice_label' => 'name',
    'choice_color' => static fn (Category $category): string => $category->isArchived() ? 'secondary' : 'green',
    'choice_secondary_label' => static fn (Category $category): string => (string) $category->getItemCount(),
]);
```

On a preloaded field the values travel as `data-color` and `data-secondary-label` attributes on each
`<option>`, merged with any `choice_attr` you set. Over Ajax they are extra data of every result. An
empty value draws nothing for that choice.

The controller wraps the option and item renderers tom-select already has, so a label rendered by
UX Autocomplete keeps its markup inside the new layout.

## Cascading fields

`depends_on` makes a field depend on another field of the same form. Only the choices of the selected
parent are offered:

```php
$builder
    ->add('category', EntityType::class, [
        'class' => Category::class,
        'choice_label' => 'name',
        'placeholder' => '',
    ])
    ->add('item', EntityType::class, [
        'class' => Item::class,
        'choice_label' => 'name',
        'depends_on' => 'category',  // reads $item->getCategory()
    ]);
```

- **The parent comes first.** Add it to the form before the dependent field; the other way round
  throws a `LogicException` on submit.
- **In the browser**, changing or clearing the parent clears the dependent field, and the field is
  disabled while no parent is selected.
- **On the server**, a submitted choice of another parent, or any choice while no parent is selected,
  is an invalid choice. The error is the field's `invalid_message`, as for any choice Symfony does
  not offer.
- **Parents are compared by their submitted value**: the identifier of an entity field, the value of
  a `ChoiceType`, the text of any other field. A parent with `multiple` allows the choices of every
  selected parent.

`choice_parent` tells the field how to find a choice's parent when the property is not named after
the parent field:

```php
$builder
    ->add('size', ChoiceType::class, [
        'choices' => ['Small' => 's', 'Large' => 'l'],
    ])
    ->add('variant', ChoiceType::class, [
        'choices' => ['Small, red' => 's-red', 'Small, blue' => 's-blue', 'Large, red' => 'l-red'],
        'depends_on' => 'size',
        'choice_parent' => static fn (string $variant): string => $variant[0],
    ]);
```

A dependent field can use sections and render hooks too.

## Preloaded or Ajax

A field built on `EntityType` or `ChoiceType` renders every choice in the page. That is right for
lists of a few hundred. For longer ones, load the choices from UX Autocomplete's endpoint with an
`#[AsEntityAutocompleteField]` type. The endpoint builds the field from the type's own options, so
set the platform's options in its `configureOptions()`:

```php
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

#[AsEntityAutocompleteField]
final class ItemAutocompleteField extends AbstractType
{
    public function __construct(private readonly RecentItems $recentItems)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Item::class,
            'searchable_fields' => ['name', 'code'],
            'group_by' => 'category.name',
            'choice_color' => 'color',
            'choice_secondary_label' => 'code',
            'recent_choices' => $this->recentItems->forCurrentUser(...),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
```

The results come back grouped, with Recent and Favourites first and the colour and secondary label of
each one, the same as a preloaded field. Pass the sections as a callable (as above), so they are read for
the signed-in user each time the field is built.

### Cascading over Ajax

Set `depends_on` on the autocomplete type. The controller sends the parent's value to the endpoint in
the `parent_value` query parameter, and the endpoint only returns the entities of that parent:

```php
#[AsEntityAutocompleteField]
final class CategoryItemAutocompleteField extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Item::class,
            'searchable_fields' => ['name'],
            'depends_on' => 'category',
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}

$builder
    ->add('category', EntityType::class, ['class' => Category::class, 'placeholder' => ''])
    ->add('item', CategoryItemAutocompleteField::class);
```

With `choice_parent` naming an association (`category`) the query matches the identifier of its
target; naming a field, it matches the field's value. An empty or malformed parent value returns
nothing. When the parent is neither (a nested path, a callable `choice_parent`, or a parent not
submitted as its identifier), filter the query yourself with `filter_by_parent`:

```php
use Doctrine\ORM\QueryBuilder;

$resolver->setDefaults([
    'class' => Item::class,
    'depends_on' => 'group',
    'choice_parent' => 'category.group',
    'filter_by_parent' => static function (QueryBuilder $qb, string $parentValue, string $rootAlias): void {
        $qb->join($rootAlias . '.category', 'c')
            ->andWhere('c.group = :group')
            ->setParameter('group', $parentValue);
    },
]);
```

Without `filter_by_parent`, such a field throws a `LogicException` naming the option to set. The
submitted choice is still checked against the selected parent on the server, through
`choice_parent`, as for a preloaded field.
