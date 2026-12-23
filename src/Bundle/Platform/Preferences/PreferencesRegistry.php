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

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use function sprintf;
use function uasort;

/**
 * Every preference known to the application, collected from the {@see PreferenceProviderInterface}
 * services. The "Preferences" page builds its form from it, and {@see UserPreferences} uses it to
 * type values and supply defaults.
 */
final class PreferencesRegistry
{
    /**
     * @var array<string, PreferenceDefinition>|null
     */
    private ?array $definitions = null;

    /**
     * @param iterable<PreferenceProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(tag: 'platform.preference_provider')]
        private readonly iterable $providers,
    ) {
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function get(string $key): PreferenceDefinition
    {
        return $this->all()[$key] ?? throw new LogicException(sprintf('Preference "%s" is not registered. Register it from a PreferenceProviderInterface service.', $key));
    }

    /**
     * @return array<string, PreferenceDefinition> Highest priority first, then in registration order
     */
    public function all(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->getPreferences() as $definition) {
                if (isset($definitions[$definition->key])) {
                    throw new LogicException(sprintf('Preference "%s" is registered more than once.', $definition->key));
                }

                $definitions[$definition->key] = $definition;
            }
        }

        // uasort keeps the original order of equal priorities (PHP 8 sorts are stable).
        uasort($definitions, static fn (PreferenceDefinition $a, PreferenceDefinition $b): int => $b->priority <=> $a->priority);

        return $this->definitions = $definitions;
    }
}
