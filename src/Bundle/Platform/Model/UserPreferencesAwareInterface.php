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

namespace SolidWorx\Platform\PlatformBundle\Model;

/**
 * A user that stores its own timezone, locale and app-registered preferences.
 *
 * The mapped {@see User} base implements it. A user class that implements {@see UserInterface}
 * without extending that base opts in by implementing this interface and mapping the three
 * columns; until then the platform falls back to the tenant and application defaults for it.
 */
interface UserPreferencesAwareInterface extends TimezoneAwareInterface
{
    public function setTimezone(?string $timezone): static;

    /**
     * The user's locale as an ICU identifier such as `en` or `pt_BR`, or null to use the application's.
     */
    public function getLocale(): ?string;

    public function setLocale(?string $locale): static;

    /**
     * The stored preference values, keyed by preference name. Prefer
     * {@see \SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences}, which applies types and defaults.
     *
     * @return array<string, mixed>
     */
    public function getPreferences(): array;

    /**
     * @param array<string, mixed> $preferences
     */
    public function setPreferences(array $preferences): static;
}
