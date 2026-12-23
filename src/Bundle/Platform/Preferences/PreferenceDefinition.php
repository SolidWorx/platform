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
use Symfony\Component\Form\FormTypeInterface;
use function in_array;
use function is_bool;
use function is_int;
use function is_string;
use function preg_match;
use function sprintf;

/**
 * Describes one preference an application adds to the profile "Preferences" page.
 *
 * The `key` is what is stored; keep it stable. Use the named constructors:
 *
 *     PreferenceDefinition::bool('digest_emails', 'Send me a weekly digest', default: true);
 *     PreferenceDefinition::choice('landing_page', 'Open the app on', ['Dashboard' => 'dashboard', 'Reports' => 'reports'], default: 'dashboard');
 */
final readonly class PreferenceDefinition
{
    /**
     * @param array<string, string> $choices Label => value, for {@see PreferenceType::Choice}
     * @param class-string<FormTypeInterface<mixed>>|null $formType Overrides the field the type would pick
     * @param array<string, mixed> $formOptions Extra options for the form field
     * @param int $priority Higher comes first on the page
     */
    public function __construct(
        public string $key,
        public PreferenceType $type,
        public string $label,
        public bool | int | string | null $default = null,
        public array $choices = [],
        public ?string $help = null,
        public ?string $formType = null,
        public array $formOptions = [],
        public int $priority = 0,
    ) {
        // Becomes the name of a form field, so it has to be a valid one (no dots).
        if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
            throw new InvalidArgumentException(sprintf('Preference key "%s" must be lowercase letters, digits and underscores, starting with a letter.', $key));
        }

        if ($type === PreferenceType::Choice && $choices === []) {
            throw new InvalidArgumentException(sprintf('Choice preference "%s" needs at least one choice.', $key));
        }

        if ($default !== null && $this->coerce($default) !== $default) {
            throw new InvalidArgumentException(sprintf('The default of preference "%s" is not a valid %s.', $key, $type->value));
        }
    }

    public static function string(string $key, string $label, ?string $default = null, ?string $help = null, int $priority = 0): self
    {
        return new self($key, PreferenceType::String, $label, $default, help: $help, priority: $priority);
    }

    public static function bool(string $key, string $label, ?bool $default = null, ?string $help = null, int $priority = 0): self
    {
        return new self($key, PreferenceType::Bool, $label, $default, help: $help, priority: $priority);
    }

    public static function int(string $key, string $label, ?int $default = null, ?string $help = null, int $priority = 0): self
    {
        return new self($key, PreferenceType::Int, $label, $default, help: $help, priority: $priority);
    }

    /**
     * @param array<string, string> $choices Label => value
     */
    public static function choice(string $key, string $label, array $choices, ?string $default = null, ?string $help = null, int $priority = 0): self
    {
        return new self($key, PreferenceType::Choice, $label, $default, $choices, $help, priority: $priority);
    }

    /**
     * Converts a raw stored value to the definition's type; returns null when it does not fit, so
     * callers fall back to the default instead of trusting a stale or tampered value.
     */
    public function coerce(mixed $value): bool | int | string | null
    {
        return match ($this->type) {
            PreferenceType::Bool => match (true) {
                is_bool($value) => $value,
                $value === 1, $value === '1' => true,
                $value === 0, $value === '0' => false,
                default => null,
            },
            PreferenceType::Int => match (true) {
                is_int($value) => $value,
                is_string($value) && preg_match('/^-?\d+$/', $value) === 1 => (int) $value,
                default => null,
            },
            PreferenceType::String => is_string($value) ? $value : null,
            PreferenceType::Choice => is_string($value) && in_array($value, $this->choices, strict: true) ? $value : null,
        };
    }
}
