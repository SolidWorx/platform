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
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\PropertyAccess\PropertyPathInterface;
use function is_array;
use function is_callable;
use function is_object;
use function is_string;
use function method_exists;

/**
 * Turns a choice option the way Symfony's choice fields accept it (a property path, a callable or a
 * `ChoiceList::*()` cache wrapper) into a closure called with the choice and its key and value.
 */
final class ChoiceCallable
{
    /**
     * @return (Closure(mixed, mixed=, mixed=): mixed)|null
     */
    public static function from(mixed $option, PropertyAccessorInterface $propertyAccessor): ?Closure
    {
        $option = self::unwrap($option);

        // A string is a property path, as Symfony's choice fields read it, even when it names a function.
        if (is_string($option)) {
            $option = $option === '' ? null : new PropertyPath($option);
        } elseif (is_callable($option)) {
            return Closure::fromCallable($option);
        }

        if (! $option instanceof PropertyPathInterface) {
            return null;
        }

        return static function (mixed $choice) use ($option, $propertyAccessor): mixed {
            if (! is_object($choice) && ! is_array($choice)) {
                return null;
            }

            try {
                return $propertyAccessor->getValue($choice, $option);
            } catch (UnexpectedTypeException | AccessException) {
                return null;
            }
        };
    }

    /**
     * The option a `ChoiceList::*()` cache wrapper (such as the `choice_value` of an entity field)
     * holds, or the option itself.
     */
    public static function unwrap(mixed $option): mixed
    {
        return is_object($option) && ! is_callable($option) && method_exists($option, 'getOption') ? $option->getOption() : $option;
    }
}
