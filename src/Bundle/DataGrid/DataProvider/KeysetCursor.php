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

namespace SolidWorx\Platform\DataGridBundle\DataProvider;

use const JSON_THROW_ON_ERROR;
use JsonException;
use Symfony\Component\HttpFoundation\Request;
use function array_is_list;
use function base64_decode;
use function base64_encode;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_check_encoding;
use function rtrim;
use function strlen;
use function strtr;

/**
 * Where a keyset page starts: the key values of the row next to it, and which way to read.
 *
 * The browser sends it back as `keyset[cursor]` and `keyset[direction]` on the data request. The
 * values are the database form of the keys, so a cursor binds as it is; a value that is not valid
 * UTF-8 (a binary identifier) travels base64-encoded. A cursor is not signed: it only moves the
 * window inside the rows the query already allows, and the values are bound as parameters.
 */
final readonly class KeysetCursor
{
    public const string PARAMETER = 'keyset';

    private const int MAX_LENGTH = 2048;

    /**
     * @param list<bool|float|int|string> $values
     */
    public function __construct(
        public array $values,
        public bool $backward = false,
    ) {
    }

    /**
     * The cursor a data request carries, or null for the first page or a malformed cursor.
     */
    public static function fromRequest(?Request $request): ?self
    {
        $parameter = $request?->query->all()[self::PARAMETER] ?? null;

        if (! is_array($parameter) || ! is_string($parameter['cursor'] ?? null)) {
            return null;
        }

        $values = self::decode($parameter['cursor']);

        if ($values === null) {
            return null;
        }

        return new self($values, ($parameter['direction'] ?? null) === 'prev');
    }

    /**
     * @param list<bool|float|int|string> $values
     */
    public static function encode(array $values): string
    {
        $encoded = [];

        foreach ($values as $value) {
            $encoded[] = is_string($value) && ! mb_check_encoding($value, 'UTF-8') ? [
                'b' => base64_encode($value),
            ] : $value;
        }

        return rtrim(strtr(base64_encode(json_encode($encoded, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * @return list<bool|float|int|string>|null
     */
    public static function decode(string $cursor): ?array
    {
        if ($cursor === '' || strlen($cursor) > self::MAX_LENGTH) {
            return null;
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), strict: true);

        if ($json === false) {
            return null;
        }

        try {
            $decoded = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($decoded) || $decoded === [] || ! array_is_list($decoded)) {
            return null;
        }

        $values = [];

        foreach ($decoded as $value) {
            if (is_array($value)) {
                $binary = count($value) === 1 && is_string($value['b'] ?? null) ? base64_decode($value['b'], strict: true) : false;

                if ($binary === false) {
                    return null;
                }

                $value = $binary;
            }

            if (! is_string($value) && ! is_int($value) && ! is_float($value) && ! is_bool($value)) {
                return null;
            }

            $values[] = $value;
        }

        return $values;
    }
}
