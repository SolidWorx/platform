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

namespace SolidWorx\Platform\PlatformBundle\Twig\Extension;

use Override;
use SolidWorx\Platform\PlatformBundle\Twig\Runtime\UserFormatRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * `{{ entry.startedAt|user_datetime }}`, `|user_date` and `|user_time`: stored UTC instants shown in
 * the signed-in user's timezone, locale and 12/24 hour preference. See {@see UserFormatRuntime}.
 */
final class UserFormatExtension extends AbstractExtension
{
    /**
     * @return TwigFilter[]
     */
    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('user_datetime', [UserFormatRuntime::class, 'datetime']),
            new TwigFilter('user_date', [UserFormatRuntime::class, 'date']),
            new TwigFilter('user_time', [UserFormatRuntime::class, 'time']),
        ];
    }
}
