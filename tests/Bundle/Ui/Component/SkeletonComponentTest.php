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

namespace SolidWorx\Platform\Tests\Bundle\Ui\Component;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;
use function restore_exception_handler;

#[CoversNothing]
final class SkeletonComponentTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testTableRendersTheRequestedRowsAndColumns(): void
    {
        $crawler = $this->render('Ui:Skeleton:Table', [
            'rows' => 3,
            'cols' => 5,
        ]);

        $wrapper = $crawler->filter('div.table-responsive[role="status"][aria-busy="true"]');
        self::assertCount(1, $wrapper);
        self::assertSame('Loading...', $wrapper->filter('.visually-hidden')->text());

        $table = $wrapper->filter('table.table.placeholder-glow[aria-hidden="true"]');
        self::assertCount(1, $table);
        self::assertCount(5, $table->filter('thead th .placeholder'));
        self::assertCount(3, $table->filter('tbody tr'));
        self::assertCount(15, $table->filter('tbody td .placeholder'));
    }

    public function testTableWithoutHeaderAndWithWaveAnimation(): void
    {
        $crawler = $this->render('Ui:Skeleton:Table', [
            'rows' => 2,
            'cols' => 2,
            'header' => false,
            'animation' => 'wave',
        ]);

        self::assertCount(0, $crawler->filter('thead'));
        self::assertCount(1, $crawler->filter('table.placeholder-wave'));
        self::assertCount(4, $crawler->filter('td .placeholder'));
    }

    public function testCardRendersTitleLinesAndAction(): void
    {
        $crawler = $this->render('Ui:Skeleton:Card', [
            'lines' => 4,
            'action' => true,
            'class' => 'h-100',
        ]);

        $card = $crawler->filter('div.card[role="status"][aria-busy="true"]');
        self::assertCount(1, $card);
        self::assertSame('card h-100', $card->attr('class'));
        self::assertSame('Loading...', $card->filter('.visually-hidden')->text());

        $body = $card->filter('.card-body.placeholder-glow[aria-hidden="true"]');
        self::assertCount(1, $body->filter('.placeholder.col-9.mb-3'));
        self::assertCount(4, $body->filter('.placeholder.placeholder-xs'));
        self::assertCount(1, $body->filter('.btn.disabled.placeholder'));
    }

    public function testCardWithoutTitleOrAction(): void
    {
        $crawler = $this->render('Ui:Skeleton:Card', [
            'lines' => 2,
            'title' => false,
        ]);

        self::assertCount(0, $crawler->filter('.placeholder.mb-3'));
        self::assertCount(2, $crawler->filter('.placeholder.placeholder-xs'));
        self::assertCount(0, $crawler->filter('.btn'));
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new AlertComponentTestKernel('test', debug: true);
    }

    /**
     * @param array<string, mixed> $props
     */
    private function render(string $component, array $props): Crawler
    {
        return new Crawler((string) $this->renderTwigComponent($component, $props));
    }
}
