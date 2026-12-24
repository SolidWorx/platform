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

namespace SolidWorx\Platform\PlatformBundle\DatePicker;

use Closure;
use DateTimeImmutable;
use Override;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A range preset of the application's own:
 *
 *     new CustomDateRangePreset(
 *         'last_quarter',
 *         new TranslatableMessage(message: 'report.range.last_quarter', domain: 'messages'),
 *         static fn (DateTimeImmutable $now, WeekStart $weekStart): DateRange => …,
 *     );
 */
final readonly class CustomDateRangePreset implements DateRangePresetInterface
{
    /**
     * @param Closure(DateTimeImmutable, WeekStart): DateRange $resolver
     */
    public function __construct(
        private string $key,
        private TranslatableInterface $label,
        private Closure $resolver,
    ) {
    }

    #[Override]
    public function getKey(): string
    {
        return $this->key;
    }

    #[Override]
    public function getLabel(): TranslatableInterface
    {
        return $this->label;
    }

    #[Override]
    public function resolve(DateTimeImmutable $now, WeekStart $weekStart): DateRange
    {
        return ($this->resolver)($now, $weekStart);
    }
}
