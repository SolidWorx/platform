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
final class ConfirmDialogComponentTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testTheControllerGetsTheTranslatedDefaults(): void
    {
        $root = $this->render()->filter('[data-controller="confirm-dialog"]');

        self::assertCount(1, $root);
        self::assertSame('confirm-dialog:open@window->confirm-dialog#open', $root->attr('data-action'));
        self::assertSame('Are you sure?', $root->attr('data-confirm-dialog-title-value'));
        self::assertSame('Confirm', $root->attr('data-confirm-dialog-confirm-label-value'));
        // The placeholder is filled in by the controller, with the text to type in bold.
        self::assertSame('Type %text% to confirm', $root->attr('data-confirm-dialog-prompt-value'));
    }

    public function testTheDialogIsAnAccessibleAlertDialog(): void
    {
        $crawler = $this->render();

        $modal = $crawler->filter('.modal[data-confirm-dialog-target="modal"]');
        self::assertCount(1, $modal);
        self::assertSame('ui-confirm-dialog', $modal->attr('id'));
        self::assertSame('alertdialog', $modal->attr('role'));
        self::assertSame('-1', $modal->attr('tabindex'));
        self::assertSame('true', $modal->attr('aria-hidden'));
        self::assertSame('ui-confirm-dialog-title', $modal->attr('aria-labelledby'));
        self::assertSame('ui-confirm-dialog-message', $modal->attr('aria-describedby'));

        // The ids the dialog points at exist.
        self::assertSame('Are you sure?', $crawler->filter('#ui-confirm-dialog-title[data-confirm-dialog-target="title"]')->text());
        self::assertCount(1, $crawler->filter('#ui-confirm-dialog-message[data-confirm-dialog-target="message"]'));
        self::assertCount(1, $crawler->filter('.modal-dialog.modal-sm.modal-dialog-centered'));
    }

    public function testTheTypedConfirmationIsHiddenUntilAsked(): void
    {
        $crawler = $this->render();

        $typed = $crawler->filter('[data-confirm-dialog-target="typed"]');
        self::assertNotNull($typed->attr('hidden'));
        self::assertSame('ui-confirm-dialog-input', $typed->filter('label[data-confirm-dialog-target="prompt"]')->attr('for'));

        $input = $typed->filter('input#ui-confirm-dialog-input[data-confirm-dialog-target="input"]');
        self::assertSame('off', $input->attr('autocomplete'));
        self::assertSame('input->confirm-dialog#check keydown.enter->confirm-dialog#submit', $input->attr('data-action'));
    }

    public function testTheFooterHasCancelAndConfirm(): void
    {
        $crawler = $this->render([
            'id' => 'delete-dialog',
        ]);

        $cancel = $crawler->filter('.modal-footer button[data-confirm-dialog-target="cancel"]');
        self::assertSame('modal', $cancel->attr('data-bs-dismiss'));
        self::assertSame('Cancel', $cancel->text());

        $confirm = $crawler->filter('.modal-footer button[data-confirm-dialog-target="confirm"]');
        self::assertSame('confirm-dialog#confirm', $confirm->attr('data-action'));
        self::assertSame('btn btn-danger', $confirm->attr('class'));
        self::assertSame('Confirm', $confirm->text());

        self::assertCount(1, $crawler->filter('.modal-status.bg-danger[data-confirm-dialog-target="status"]'));
        self::assertSame('Close', $crawler->filter('.modal-header .btn-close')->attr('aria-label'));
        self::assertSame('delete-dialog-title', $crawler->filter('#delete-dialog')->attr('aria-labelledby'));
        self::assertCount(1, $crawler->filter('#delete-dialog-title'));
    }

    public function testAModalTitleCarriesTheIdItIsLabelledBy(): void
    {
        $crawler = new Crawler((string) $this->renderTwigComponent('Ui:Modal', [
            'id' => 'export',
            'title' => 'Export',
        ]));

        self::assertSame('export-title', $crawler->filter('#export')->attr('aria-labelledby'));
        self::assertSame('Export', $crawler->filter('h5#export-title')->text());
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
    private function render(array $props = []): Crawler
    {
        return new Crawler((string) $this->renderTwigComponent('Ui:ConfirmDialog', $props));
    }
}
