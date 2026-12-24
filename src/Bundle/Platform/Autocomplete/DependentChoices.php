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

namespace SolidWorx\Platform\PlatformBundle\Autocomplete;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use LogicException;
use Stringable;
use Symfony\Component\Form\FormConfigInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Throwable;
use function is_array;
use function is_scalar;
use function is_string;
use function sprintf;
use function str_contains;

/**
 * The shared logic of a dependent (cascading) choice field: a field whose choices each belong to a
 * choice of another field, its parent, and which only offers and accepts the ones of the selected
 * parent.
 *
 * Parents are compared by their submitted value, the one the parent field renders in its `<option>`:
 * the identifier of an entity field, the value of a choice field, the text of any other field.
 */
final class DependentChoices
{
    /**
     * The query parameter the Stimulus controller sends the parent value in, to the autocomplete
     * endpoint of a remote dependent field.
     */
    public const string PARENT_PARAMETER = 'parent_value';

    private const string QUERY_PARAMETER = 'swp_autocomplete_parent';

    /**
     * The value of a parent choice, as the parent field submits it.
     *
     * @param FormConfigInterface<mixed>|null $parentConfig
     */
    public static function valueOf(mixed $parentChoice, ?FormConfigInterface $parentConfig, PropertyAccessorInterface $propertyAccessor): ?string
    {
        if ($parentChoice === null) {
            return null;
        }

        if ($parentConfig instanceof FormConfigInterface && $parentConfig->hasOption('choice_value')) {
            $choiceValue = ChoiceCallable::from($parentConfig->getOption('choice_value'), $propertyAccessor);

            if ($choiceValue instanceof Closure) {
                $parentChoice = $choiceValue($parentChoice);
            }
        }

        if (is_scalar($parentChoice) || $parentChoice instanceof Stringable) {
            return (string) $parentChoice;
        }

        return null;
    }

    /**
     * The values a parent field holds once submitted.
     *
     * @return list<string>
     */
    public static function selectedValues(mixed $viewData): array
    {
        $values = [];

        foreach (is_array($viewData) ? $viewData : [$viewData] as $value) {
            if ((is_scalar($value) || $value instanceof Stringable) && (string) $value !== '') {
                $values[] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * Restricts an entity query to the entities whose `$property` holds the parent with the given value.
     *
     * An association is matched on the identifier of its target, a field on its own value. An empty or
     * malformed value matches nothing: no parent is selected, so no choice is offered.
     *
     * @param class-string $class
     */
    public static function restrict(QueryBuilder $queryBuilder, EntityManagerInterface $entityManager, string $class, string $property, string $parentValue): void
    {
        $alias = $queryBuilder->getRootAliases()[0];
        $metadata = $entityManager->getClassMetadata($class);

        if (str_contains($property, '.') || (! $metadata->hasAssociation($property) && ! $metadata->hasField($property))) {
            throw new LogicException(sprintf('The "choice_parent" option "%s" is not a field or an association of "%s": set the "filter_by_parent" option to restrict its autocomplete results.', $property, $class));
        }

        if ($metadata->hasAssociation($property)) {
            $target = $entityManager->getClassMetadata($metadata->getAssociationTargetClass($property));
            $type = $target->getTypeOfField($target->getSingleIdentifierFieldName());
            $expression = sprintf('IDENTITY(%s.%s) = :%s', $alias, $property, self::QUERY_PARAMETER);
        } else {
            $type = $metadata->getTypeOfField($property);
            $expression = sprintf('%s.%s = :%s', $alias, $property, self::QUERY_PARAMETER);
        }

        $type = is_string($type) ? $type : 'string';

        if ($parentValue === '' || ! self::isConvertible($parentValue, $type, $entityManager)) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $queryBuilder
            ->andWhere($expression)
            ->setParameter(self::QUERY_PARAMETER, $parentValue, $type);
    }

    private static function isConvertible(string $value, string $type, EntityManagerInterface $entityManager): bool
    {
        try {
            $entityManager->getConnection()->convertToDatabaseValue($value, $type);
        } catch (Throwable) {
            return false;
        }

        return true;
    }
}
