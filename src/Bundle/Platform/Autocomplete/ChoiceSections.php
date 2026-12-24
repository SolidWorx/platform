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

use function array_filter;
use function array_search;
use function array_values;
use function in_array;
use function is_callable;
use function is_int;
use function is_iterable;
use function iterator_to_array;

/**
 * The "Recent" and "Favourites" sections of an autocomplete.
 *
 * Recent comes first, then Favourites, then the normal groups. A choice is listed once: in the first
 * section it belongs to, so a recent favourite shows under Recent only, and neither section repeats
 * its choices in their normal group.
 *
 * Choices are matched strictly (`===`), so they must be the choices the field offers: the entities
 * of an entity field (which Doctrine's identity map keeps identical), the values of a choice field.
 */
final readonly class ChoiceSections
{
    /**
     * @param list<mixed> $recent
     * @param list<mixed> $favourites
     */
    private function __construct(
        private array $recent,
        private array $favourites,
    ) {
    }

    /**
     * @param mixed $recent     an iterable of choices, a callable returning one, or null
     * @param mixed $favourites an iterable of choices, a callable returning one, or null
     */
    public static function from(mixed $recent, mixed $favourites): self
    {
        $recent = self::toList($recent);
        $favourites = array_values(array_filter(
            self::toList($favourites),
            static fn (mixed $choice): bool => ! in_array($choice, $recent, strict: true),
        ));

        return new self(self::unique($recent), self::unique($favourites));
    }

    public function isEmpty(): bool
    {
        return $this->recent === [] && $this->favourites === [];
    }

    public function sectionOf(mixed $choice): ?ChoiceSection
    {
        if (in_array($choice, $this->recent, strict: true)) {
            return ChoiceSection::Recent;
        }

        if (in_array($choice, $this->favourites, strict: true)) {
            return ChoiceSection::Favourites;
        }

        return null;
    }

    /**
     * The position of the choice in the sections (recent ones first), or false when it is in none.
     */
    public function positionOf(mixed $choice): int | false
    {
        $position = array_search($choice, $this->choices(), strict: true);

        return is_int($position) ? $position : false;
    }

    /**
     * Every choice of the sections, recent ones first.
     *
     * @return list<mixed>
     */
    public function choices(): array
    {
        return [...$this->recent, ...$this->favourites];
    }

    /**
     * @return list<mixed>
     */
    private static function toList(mixed $choices): array
    {
        if (is_callable($choices)) {
            $choices = $choices();
        }

        if (! is_iterable($choices)) {
            return [];
        }

        return array_values(iterator_to_array($choices, preserve_keys: false));
    }

    /**
     * @param list<mixed> $choices
     *
     * @return list<mixed>
     */
    private static function unique(array $choices): array
    {
        $unique = [];

        foreach ($choices as $choice) {
            if ($choice !== null && ! in_array($choice, $unique, strict: true)) {
                $unique[] = $choice;
            }
        }

        return $unique;
    }
}
