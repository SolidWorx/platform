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

namespace SolidWorx\Platform\PlatformBundle\Money;

use InvalidArgumentException;

/**
 * Thrown when text typed by a person cannot be read as an amount of money.
 */
final class MoneyParseException extends InvalidArgumentException
{
    public const string REASON_MALFORMED = 'malformed';

    public const string REASON_TOO_MANY_DECIMALS = 'too_many_decimals';

    public function __construct(
        string $message,
        public readonly string $reason = self::REASON_MALFORMED
    ) {
        parent::__construct($message);
    }
}
