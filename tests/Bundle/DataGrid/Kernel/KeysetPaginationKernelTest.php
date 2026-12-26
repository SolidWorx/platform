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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Kernel;

use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProvider;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity\Visit;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\VisitDataGrid;
use function array_column;
use function array_map;
use function is_numeric;
use function is_string;

/**
 * A grid declaring `#[GridOptions(keyset: ['startedAt' => 'desc'])]` pages by `(startedAt, id)`
 * through the Ajax data route, with several rows starting at the same moment.
 */
#[CoversNothing]
#[RequiresPhpExtension('pdo_sqlite')]
final class KeysetPaginationKernelTest extends DataGridKernelTestCase
{
    /**
     * Ordered by start time descending, then id descending: 7, 6, 5, 4, 3, 2, 1.
     */
    private const array STARTS = [
        1 => '2026-03-01 10:00:00',
        2 => '2026-03-01 11:00:00',
        3 => '2026-03-01 11:00:00',
        4 => '2026-03-01 11:00:00',
        5 => '2026-03-01 12:00:00',
        6 => '2026-03-01 12:00:00',
        7 => '2026-03-01 13:00:00',
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::STARTS as $id => $startedAt) {
            $this->entityManager->persist(new Visit($id, 'visitor-' . $id, new DateTimeImmutable($startedAt)));
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->logIn('user');
    }

    public function testTheFirstPageStartsAtTheTopAndOffersOnlyTheNextPage(): void
    {
        $page = $this->page();

        $this->assertSame([7, 6, 5], $page['ids']);
        $this->assertNotNull($page['next']);
        $this->assertNull($page['prev']);
        $this->assertSame(7, $page['filtered']);
    }

    public function testNextPagesWalkEveryRowOnceAcrossTies(): void
    {
        $first = $this->page();
        $second = $this->page($first['next'], 'next');
        $third = $this->page($second['next'], 'next');

        $this->assertSame([4, 3, 2], $second['ids']);
        $this->assertSame([1], $third['ids']);
        $this->assertNull($third['next'], 'The last page offers no next page.');
        $this->assertNotNull($third['prev']);
    }

    public function testPreviousPagesWalkBackToTheFirstPage(): void
    {
        $first = $this->page();
        $second = $this->page($first['next'], 'next');
        $third = $this->page($second['next'], 'next');

        $backToSecond = $this->page($third['prev'], 'prev');
        $this->assertSame([4, 3, 2], $backToSecond['ids']);
        $this->assertNotNull($backToSecond['next']);
        $this->assertNotNull($backToSecond['prev']);

        $backToFirst = $this->page($backToSecond['prev'], 'prev');
        $this->assertSame([7, 6, 5], $backToFirst['ids']);
        $this->assertNull($backToFirst['prev'], 'The first page offers no previous page.');
    }

    public function testAPageStaysTheSameWhenARowIsInsertedBeforeIt(): void
    {
        $first = $this->page();

        $this->entityManager->persist(new Visit(8, 'visitor-8', new DateTimeImmutable('2026-03-01 14:00:00')));
        $this->entityManager->flush();

        $this->assertSame([4, 3, 2], $this->page($first['next'], 'next')['ids']);
    }

    public function testAMalformedCursorServesTheFirstPage(): void
    {
        $this->assertSame([7, 6, 5], $this->page('not-a-cursor', 'next')['ids']);
    }

    public function testTheKeysetGridHasNoSortableColumn(): void
    {
        $this->client->request('GET', '/grid/visit');

        $this->assertStringNotContainsString('&quot;orderable&quot;:true', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array{ids: list<int>, next: ?string, prev: ?string, filtered: int}
     */
    private function page(?string $cursor = null, string $direction = 'next'): array
    {
        $request = $this->dataRequest(VisitDataGrid::class)->length(3);

        if ($cursor !== null) {
            $request = $request->query([
                'keyset' => [
                    'cursor' => $cursor,
                    'direction' => $direction,
                ],
            ]);
        }

        $response = $request->fetch();
        $payload = $response->raw();

        $summaries = $payload['summaries'] ?? null;
        $this->assertIsArray($summaries);
        $meta = $summaries[KeysetDataProvider::META] ?? null;
        $this->assertIsArray($meta);

        $next = $meta['next'] ?? null;
        $prev = $meta['prev'] ?? null;
        $this->assertTrue($next === null || is_string($next));
        $this->assertTrue($prev === null || is_string($prev));

        return [
            'ids' => array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, array_column($response->rows(), 'id')),
            'next' => $next,
            'prev' => $prev,
            'filtered' => $response->recordsFiltered(),
        ];
    }
}
