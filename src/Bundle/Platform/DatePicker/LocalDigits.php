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

use IntlChar;
use function preg_replace_callback;
use function str_replace;

/**
 * Typed text as the date and time patterns read it: digits of any script (Arabic-Indic, Devanagari,
 * full width) become 0-9, and the invisible direction marks and no-break spaces ICU puts in some
 * locales' patterns become nothing and plain spaces.
 *
 * @internal
 */
final class LocalDigits
{
    private const array INVISIBLE = ["\u{200E}", "\u{200F}", "\u{061C}"];

    private const array SPACES = ["\u{00A0}", "\u{202F}", "\u{2009}"];

    public static function normalise(string $text): string
    {
        $text = str_replace(self::SPACES, ' ', str_replace(self::INVISIBLE, '', $text));

        return (string) preg_replace_callback('/\p{Nd}/u', static fn (array $digit): string => (string) IntlChar::charDigitValue($digit[0]), $text);
    }
}
