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

namespace SolidWorx\Platform\PlatformBundle\Money\Twig;

use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyFormatter;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Backs the `money` Twig filter: `{{ invoice.total|money }}`, `{{ price|money('de_DE') }}`.
 */
final readonly class MoneyRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private MoneyFormatter $formatter,
    ) {
    }

    /**
     * An empty value renders as an empty string, so an optional amount can be printed without a guard.
     */
    public function format(?Money $money, ?string $locale = null, bool $hideFractionIfWhole = false): string
    {
        if (! $money instanceof Money) {
            return '';
        }

        return $this->formatter->format($money, $locale, $hideFractionIfWhole);
    }
}
