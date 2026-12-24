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
use Stringable;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use function is_scalar;
use function preg_match;
use function trim;

/**
 * The extra data an autocomplete option is drawn with: a colour dot and a secondary label (a code, a
 * reference) shown after the option's label.
 *
 * The keys are the names of the option data tom-select receives, read by the
 * `@solidworx/platform/autocomplete` Stimulus controller.
 */
final readonly class ChoiceRenderData
{
    public const string COLOR = 'color';

    public const string SECONDARY_LABEL = 'secondaryLabel';

    /**
     * @param (Closure(mixed, mixed=, mixed=): mixed)|null $color
     * @param (Closure(mixed, mixed=, mixed=): mixed)|null $secondaryLabel
     */
    public function __construct(
        private ?Closure $color,
        private ?Closure $secondaryLabel,
    ) {
    }

    public static function fromOptions(mixed $color, mixed $secondaryLabel, PropertyAccessorInterface $propertyAccessor): self
    {
        return new self(
            ChoiceCallable::from($color, $propertyAccessor),
            ChoiceCallable::from($secondaryLabel, $propertyAccessor),
        );
    }

    public function isEmpty(): bool
    {
        return ! $this->color instanceof Closure && ! $this->secondaryLabel instanceof Closure;
    }

    /**
     * @return array<self::COLOR|self::SECONDARY_LABEL, string>
     */
    public function for(mixed $choice, mixed $key = null, mixed $value = null): array
    {
        $data = [];

        if ($this->color instanceof Closure && ($color = self::normalizeColor(($this->color)($choice, $key, $value))) !== null) {
            $data[self::COLOR] = $color;
        }

        if ($this->secondaryLabel instanceof Closure && ($label = self::toString(($this->secondaryLabel)($choice, $key, $value))) !== null) {
            $data[self::SECONDARY_LABEL] = $label;
        }

        return $data;
    }

    /**
     * A colour is a hex code (`#206bc4`) or the name of a Tabler colour (`blue`, `green-lt`,
     * `primary`). Anything else is dropped, so a value can never break out of the style it lands in.
     */
    public static function normalizeColor(mixed $color): ?string
    {
        $color = self::toString($color);

        if ($color === null) {
            return null;
        }

        return preg_match('/^(#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|[a-z]+(?:-lt)?)$/i', $color) === 1 ? $color : null;
    }

    private static function toString(mixed $value): ?string
    {
        if (! is_scalar($value) && ! $value instanceof Stringable) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
