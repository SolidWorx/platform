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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\DataProvider;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetCursor;
use Symfony\Component\HttpFoundation\Request;
use function base64_encode;
use function str_repeat;

#[CoversClass(KeysetCursor::class)]
final class KeysetCursorTest extends TestCase
{
    public function testValuesSurviveEncoding(): void
    {
        $values = ['2026-03-01 11:00:00', 42, "\x01\xff\xfe binary", 1.5, true];

        $this->assertSame($values, KeysetCursor::decode(KeysetCursor::encode($values)));
    }

    public function testTheRequestCarriesTheCursorAndDirection(): void
    {
        $cursor = KeysetCursor::fromRequest(new Request([
            'keyset' => [
                'cursor' => KeysetCursor::encode([7]),
                'direction' => 'prev',
            ],
        ]));

        $this->assertNotNull($cursor);
        $this->assertSame([7], $cursor->values);
        $this->assertTrue($cursor->backward);
    }

    public function testARequestWithoutACursorStartsAtTheFirstPage(): void
    {
        $this->assertNull(KeysetCursor::fromRequest(new Request()));
        $this->assertNull(KeysetCursor::fromRequest(null));
        $this->assertNull(KeysetCursor::fromRequest(new Request([
            'keyset' => 'not-an-array',
        ])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCursors(): iterable
    {
        yield 'empty' => [''];
        yield 'not base64' => ['%%%'];
        yield 'not json' => [base64_encode('{')];
        yield 'an object' => [base64_encode('{"a":1}')];
        yield 'an empty list' => [base64_encode('[]')];
        yield 'a null value' => [base64_encode('[null]')];
        yield 'a nested list' => [base64_encode('[[1]]')];
        yield 'too long' => [str_repeat('a', 4096)];
    }

    #[DataProvider('malformedCursors')]
    public function testAMalformedCursorIsRefused(string $cursor): void
    {
        $this->assertNull(KeysetCursor::decode($cursor));
    }
}
