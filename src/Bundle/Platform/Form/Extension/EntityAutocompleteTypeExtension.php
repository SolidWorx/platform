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

namespace SolidWorx\Platform\PlatformBundle\Form\Extension;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceRenderData;
use SolidWorx\Platform\PlatformBundle\Autocomplete\DependentChoices;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyAccess\PropertyPathInterface;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;
use function class_exists;
use function is_array;
use function is_callable;
use function is_string;
use function sprintf;

/**
 * Carries the grouped-autocomplete options over to the results of UX Autocomplete's endpoint, for the
 * `#[AsEntityAutocompleteField]` types:
 *
 *  - `choice_color` and `choice_secondary_label` become extra data of every result;
 *  - a `depends_on` field only returns the entities of the parent value the Stimulus controller sends
 *    (see {@see DependentChoices::restrict()}). Set `filter_by_parent`, a
 *    `callable(QueryBuilder $queryBuilder, string $parentValue, string $rootAlias): void`, when the
 *    parent is not an association or a field of the entity, or is not submitted as its identifier.
 *
 * The groups, and the "Recent" and "Favourites" sections, come from {@see GroupedAutocompleteTypeExtension}.
 */
final class EntityAutocompleteTypeExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public static function getExtendedTypes(): iterable
    {
        return [BaseEntityAutocompleteType::class];
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('filter_by_parent', value: null);
        $resolver->setAllowedTypes('filter_by_parent', ['null', 'callable']);
        $resolver->setInfo('filter_by_parent', 'A callable(QueryBuilder $queryBuilder, string $parentValue, string $rootAlias) restricting the results to the ones of the parent value.');

        $resolver->addNormalizer('additional_attributes', $this->normalizeAdditionalAttributes(...));
        $resolver->addNormalizer('query_builder', $this->normalizeQueryBuilder(...));
    }

    /**
     * @param Options<array<string, mixed>> $options
     */
    private function normalizeAdditionalAttributes(Options $options, mixed $attributes): mixed
    {
        $renderData = ChoiceRenderData::fromOptions($options['choice_color'], $options['choice_secondary_label'], $this->propertyAccessor);

        if ($renderData->isEmpty()) {
            return $attributes;
        }

        return static function (object $entity) use ($attributes, $renderData): array {
            $extra = is_callable($attributes) ? $attributes($entity) : $attributes;

            return [...(is_array($extra) ? $extra : []), ...$renderData->for($entity)];
        };
    }

    /**
     * @param Options<array<string, mixed>> $options
     */
    private function normalizeQueryBuilder(Options $options, mixed $queryBuilder): mixed
    {
        $parentValue = $this->parentValue();

        if (! is_string($options['depends_on']) || $parentValue === null) {
            return $queryBuilder;
        }

        $entityManager = $options['em'];
        $class = $options['class'];

        if (! $entityManager instanceof EntityManagerInterface || ! is_string($class) || ! class_exists($class)) {
            return $queryBuilder;
        }

        $queryBuilder = $queryBuilder instanceof QueryBuilder ? clone $queryBuilder : $entityManager->getRepository($class)->createQueryBuilder('entity');
        $filter = $options['filter_by_parent'];

        if (is_callable($filter)) {
            $filter($queryBuilder, $parentValue, $queryBuilder->getRootAliases()[0]);

            return $queryBuilder;
        }

        $choiceParent = $options['choice_parent'];

        if ($choiceParent instanceof PropertyPathInterface) {
            $choiceParent = (string) $choiceParent;
        }

        if (! is_string($choiceParent)) {
            throw new LogicException(sprintf('The "%s" autocomplete field has a "choice_parent" callable: set the "filter_by_parent" option to restrict its results.', $class));
        }

        DependentChoices::restrict($queryBuilder, $entityManager, $class, $choiceParent, $parentValue);

        return $queryBuilder;
    }

    /**
     * The parent value the Stimulus controller sends; null outside of an autocomplete request.
     */
    private function parentValue(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();

        if (! $request instanceof Request || ! $request->query->has(DependentChoices::PARENT_PARAMETER)) {
            return null;
        }

        $value = $request->query->all()[DependentChoices::PARENT_PARAMETER] ?? null;

        return is_string($value) ? $value : '';
    }
}
