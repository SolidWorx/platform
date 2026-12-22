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

use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use function sprintf;

/**
 * Reads and writes a user's preferences with the type and default each one was registered with.
 *
 * Writing only changes the entity; flush the entity manager as usual. Setting a preference to
 * `null` removes the stored value, so the default applies again.
 */
final readonly class UserPreferences
{
    public function __construct(
        private PreferencesRegistry $registry,
    ) {
    }

    public function get(UserPreferencesAwareInterface $user, string $key): bool | int | string | null
    {
        $definition = $this->registry->get($key);
        $stored = $user->getPreferences()[$key] ?? null;

        if ($stored === null) {
            return $definition->default;
        }

        return $definition->coerce($stored) ?? $definition->default;
    }

    public function set(UserPreferencesAwareInterface $user, string $key, bool | int | string | null $value): void
    {
        $definition = $this->registry->get($key);
        $preferences = $user->getPreferences();

        if ($value === null) {
            unset($preferences[$key]);
        } else {
            $coerced = $definition->coerce($value);

            if ($coerced === null) {
                throw new InvalidArgumentException(sprintf('"%s" is not a valid value for the %s preference "%s".', (string) $value, $definition->type->value, $key));
            }

            $preferences[$key] = $coerced;
        }

        $user->setPreferences($preferences);
    }

    /**
     * @return array<string, bool|int|string|null> Every registered preference, defaults included
     */
    public function all(UserPreferencesAwareInterface $user): array
    {
        $values = [];

        foreach ($this->registry->all() as $key => $_) {
            $values[$key] = $this->get($user, $key);
        }

        return $values;
    }
}
