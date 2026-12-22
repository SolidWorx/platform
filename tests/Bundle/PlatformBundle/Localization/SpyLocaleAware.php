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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Localization;

use Override;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Records the locales it was told about, standing in for the translator.
 */
final class SpyLocaleAware implements LocaleAwareInterface
{
    /**
     * @var list<string>
     */
    public array $locales = [];

    #[Override]
    public function setLocale(string $locale): void
    {
        $this->locales[] = $locale;
    }

    #[Override]
    public function getLocale(): string
    {
        return $this->locales[array_key_last($this->locales) ?? 0] ?? 'en';
    }
}
