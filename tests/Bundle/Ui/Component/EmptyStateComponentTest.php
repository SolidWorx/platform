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
final class EmptyStateComponentTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testRendersTheTitleTextAndBothActions(): void
    {
        $crawler = $this->render([
            'icon' => 'tabler:file-invoice',
            'title' => 'No invoices yet',
            'text' => 'Create your first invoice to get paid.',
            'primaryLabel' => 'New invoice',
            'primaryUrl' => '/invoices/new',
            'secondaryLabel' => 'Import',
            'secondaryUrl' => '/invoices/import',
            'class' => 'mt-4',
        ]);

        $empty = $crawler->filter('div.empty');
        self::assertCount(1, $empty);
        self::assertSame('empty mt-4', $empty->attr('class'));
        self::assertSame('true', $crawler->filter('.empty-icon')->attr('aria-hidden'));
        self::assertSame('No invoices yet', $crawler->filter('.empty-title')->text());
        self::assertSame('Create your first invoice to get paid.', $crawler->filter('.empty-subtitle.text-secondary')->text());

        $links = $crawler->filter('.empty-action a');
        self::assertCount(2, $links);
        self::assertSame('/invoices/new', $links->eq(0)->attr('href'));
        self::assertSame('btn btn-primary', $links->eq(0)->attr('class'));
        self::assertSame('New invoice', $links->eq(0)->text());
        self::assertSame('/invoices/import', $links->eq(1)->attr('href'));
        self::assertSame('btn', $links->eq(1)->attr('class'));
    }

    public function testWithoutActionsThereIsNoActionRow(): void
    {
        $crawler = $this->render([
            'title' => 'Nothing here',
        ]);

        self::assertSame('Nothing here', $crawler->filter('.empty-title')->text());
        self::assertCount(0, $crawler->filter('.empty-icon'));
        self::assertCount(0, $crawler->filter('.empty-subtitle'));
        self::assertCount(0, $crawler->filter('.empty-action'));
    }

    public function testAnActionNeedsBothALabelAndAUrl(): void
    {
        $crawler = $this->render([
            'title' => 'Nothing here',
            'primaryLabel' => 'New invoice',
        ]);

        self::assertCount(0, $crawler->filter('.empty-action'));
    }

    public function testTheActionsBlockReplacesTheLinks(): void
    {
        $html = (string) $this->renderTwigComponent('Ui:EmptyState', [
            'title' => 'Nothing here',
            'primaryLabel' => 'New invoice',
            'primaryUrl' => '/invoices/new',
        ], blocks: [
            'actions' => '<button type="button" class="btn btn-primary" id="custom-action">Add</button>',
        ]);

        $crawler = new Crawler($html);
        self::assertCount(1, $crawler->filter('.empty-action #custom-action'));
        self::assertCount(0, $crawler->filter('.empty-action a'));
    }

    public function testTextIsEscaped(): void
    {
        $html = (string) $this->renderTwigComponent('Ui:EmptyState', [
            'title' => '<script>alert(1)</script>',
        ]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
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
    private function render(array $props): Crawler
    {
        return new Crawler((string) $this->renderTwigComponent('Ui:EmptyState', $props));
    }
}
