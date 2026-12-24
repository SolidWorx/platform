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

use const JSON_THROW_ON_ERROR;
use Symfony\Component\Form\FormView;
use function explode;
use function in_array;
use function is_array;
use function is_string;
use function json_encode;
use function preg_replace;
use function trim;

/**
 * Mounts the `@solidworx/platform/autocomplete` Stimulus controller on a field, next to the one of
 * Symfony UX Autocomplete, and sets its values.
 */
final class StimulusAttributes
{
    /**
     * Stimulus identifier of `@solidworx/platform/autocomplete`, as `stimulus_controller()` renders it.
     */
    public const string CONTROLLER = 'solidworx--platform--autocomplete';

    /**
     * @param array<string, scalar|array<string, mixed>|null> $values Stimulus values, keyed by their kebab-case name; an
     *                                                          array is an Object value, encoded as a JSON object
     */
    public static function mount(FormView $view, array $values = []): void
    {
        $attr = is_array($view->vars['attr'] ?? null) ? $view->vars['attr'] : [];
        $controllers = is_string($attr['data-controller'] ?? null) ? trim($attr['data-controller']) : '';
        $tokens = explode(' ', (string) preg_replace('/\s+/', ' ', $controllers));

        if (! in_array(self::CONTROLLER, $tokens, strict: true)) {
            $attr['data-controller'] = trim($controllers . ' ' . self::CONTROLLER);
        }

        foreach ($values as $name => $value) {
            $attr['data-' . self::CONTROLLER . '-' . $name . '-value'] = is_array($value) ? json_encode((object) $value, JSON_THROW_ON_ERROR) : $value;
        }

        $view->vars['attr'] = $attr;
    }
}
