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

namespace SolidWorx\Platform\PlatformBundle\Preferences;

use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The preferences the platform itself registers. The timezone and locale are columns on the user
 * rather than entries here, because they apply before any preference is read.
 */
final readonly class PlatformPreferences implements PreferenceProviderInterface
{
    /**
     * The 12/24 hour clock preference; its value is a {@see TimeFormat} value.
     */
    public const string TIME_FORMAT = 'time_format';

    public function __construct(
        #[Autowire(param: 'solidworx_platform.preferences.default_time_format')]
        private string $defaultTimeFormat,
    ) {
    }

    #[Override]
    public function getPreferences(): iterable
    {
        yield new PreferenceDefinition(
            self::TIME_FORMAT,
            PreferenceType::Choice,
            'preferences.time_format.label',
            $this->defaultTimeFormat,
            [
                'preferences.time_format.hours_24' => TimeFormat::Hours24->value,
                'preferences.time_format.hours_12' => TimeFormat::Hours12->value,
            ],
            // Covers the label and the choices.
            formOptions: [
                'translation_domain' => SolidWorxPlatformBundle::TRANSLATION_DOMAIN,
            ],
            priority: 100,
        );
    }
}
