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
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;
use function restore_exception_handler;

#[CoversNothing]
final class ToastComponentTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testAToastWithoutAnAction(): void
    {
        $crawler = $this->render('Ui:Toast', [
            'type' => 'success',
            'title' => 'Saved',
            'message' => 'Your changes were saved.',
            'class' => 'mb-2',
        ]);

        $toast = $crawler->filter('.toast');
        self::assertCount(1, $toast);
        self::assertSame('toast show mb-2', $toast->attr('class'));
        self::assertSame('status', $toast->attr('role'));
        self::assertSame('true', $toast->attr('aria-atomic'));
        self::assertSame('toast', $toast->attr('data-controller'));
        self::assertSame('5000', $toast->attr('data-toast-delay-value'));
        self::assertNull($toast->attr('data-toast-window-value'));

        self::assertSame('Saved', $toast->filter('[data-toast-target="title"]')->text());
        self::assertSame('Your changes were saved.', $toast->filter('[data-toast-target="message"]')->text());
        self::assertCount(1, $toast->filter('.text-success[aria-hidden="true"]'));
        self::assertCount(0, $toast->filter('[data-toast-target="action"]'));

        $close = $toast->filter('button.btn-close');
        self::assertSame('toast#close', $close->attr('data-action'));
        self::assertSame('Close', $close->attr('aria-label'));
    }

    #[TestWith(['success', 'status', 'text-success'])]
    #[TestWith(['info', 'status', 'text-info'])]
    #[TestWith(['warning', 'status', 'text-warning'])]
    #[TestWith(['error', 'alert', 'text-danger'])]
    #[TestWith(['danger', 'alert', 'text-danger'])]
    #[TestWith(['unknown', 'status', 'text-info'])]
    public function testTheTypePicksTheRoleAndColour(string $type, string $role, string $colour): void
    {
        $crawler = $this->render('Ui:Toast', [
            'type' => $type,
            'message' => 'Hello',
        ]);

        self::assertSame($role, $crawler->filter('.toast')->attr('role'));
        self::assertCount(1, $crawler->filter('.toast-body .' . $colour));
    }

    public function testAnUrlActionPostsAFormWithTheCsrfToken(): void
    {
        $crawler = $this->render('Ui:Toast', [
            'type' => 'success',
            'message' => 'Invoice deleted',
            'actionUrl' => '/invoices/42/restore',
            'actionToken' => 'restore-token',
            'actionWindow' => 8000,
        ]);

        $toast = $crawler->filter('.toast');
        self::assertSame('8000', $toast->attr('data-toast-window-value'));

        $form = $toast->filter('[data-toast-target="action"] form');
        self::assertSame('post', $form->attr('method'));
        self::assertSame('/invoices/42/restore', $form->attr('action'));
        self::assertSame('submit->toast#act', $form->attr('data-action'));
        self::assertSame('restore-token', $form->filter('input[name="_token"][data-controller="csrf-protection"]')->attr('value'));
        self::assertSame('Undo', $form->filter('button[type="submit"]')->text());
    }

    public function testAnEventActionDispatchesTheEventWithItsDetail(): void
    {
        $crawler = $this->render('Ui:Toast', [
            'message' => 'Invoice archived',
            'delay' => 6000,
            'actionLabel' => 'Restore',
            'actionEvent' => 'invoice:restore',
            'actionDetail' => [
                'id' => 42,
            ],
        ]);

        $toast = $crawler->filter('.toast');
        // The window defaults to the delay.
        self::assertSame('6000', $toast->attr('data-toast-window-value'));
        self::assertSame('invoice:restore', $toast->attr('data-toast-event-value'));
        self::assertSame('{"id":42}', $toast->attr('data-toast-detail-value'));

        $button = $toast->filter('[data-toast-target="action"] button[type="button"]');
        self::assertSame('toast#act', $button->attr('data-action'));
        self::assertSame('Restore', $button->text());
        self::assertCount(0, $toast->filter('form'));
    }

    public function testAToastThatStaysOpenStillGivesTheActionAWindow(): void
    {
        $crawler = $this->render('Ui:Toast', [
            'message' => 'Invoice archived',
            'delay' => 0,
            'actionEvent' => 'invoice:restore',
        ]);

        self::assertSame('0', $crawler->filter('.toast')->attr('data-toast-delay-value'));
        self::assertSame('10000', $crawler->filter('.toast')->attr('data-toast-window-value'));
    }

    public function testTheMessageIsEscapedAndTheContentBlockReplacesIt(): void
    {
        $escaped = (string) $this->renderTwigComponent('Ui:Toast', [
            'message' => '<script>alert(1)</script>',
        ]);

        self::assertStringNotContainsString('<script>', $escaped);

        $html = (string) $this->renderTwigComponent('Ui:Toast', [
            'message' => 'Ignored',
        ], '<strong>Rich</strong> text');

        self::assertStringContainsString('<strong>Rich</strong> text', $html);
        self::assertStringNotContainsString('Ignored', $html);
    }

    public function testTheContainerHasALiveRegionPerPolitenessAndABlueprintPerType(): void
    {
        $crawler = $this->render('Ui:ToastContainer', []);

        $container = $crawler->filter('.toast-container.position-fixed.top-0.end-0');
        self::assertCount(1, $container);
        self::assertSame('toast-container', $container->attr('data-controller'));
        self::assertSame('toast:show@window->toast-container#show', $container->attr('data-action'));

        self::assertSame('assertive', $container->filter('[data-toast-container-target="assertive"]')->attr('aria-live'));
        self::assertSame('polite', $container->filter('[data-toast-container-target="polite"]')->attr('aria-live'));

        $blueprints = $container->filter('template[data-toast-container-target="blueprint"]');
        self::assertSame(['success', 'info', 'warning', 'error'], $blueprints->each(static fn (Crawler $node): ?string => $node->attr('data-type')));

        // A blueprint carries every part the controller fills in, the action included.
        $error = new Crawler($blueprints->eq(3)->html());
        self::assertSame('alert', $error->filter('.toast')->attr('role'));
        self::assertCount(1, $error->filter('[data-toast-target="title"][hidden]'));
        self::assertCount(1, $error->filter('[data-toast-target="message"]'));
        self::assertSame('Undo', $error->filter('[data-toast-target="action"] button')->text());
    }

    public function testTheContainerCanSitInAnotherCorner(): void
    {
        $crawler = $this->render('Ui:ToastContainer', [
            'position' => 'bottom-start',
        ]);

        self::assertCount(1, $crawler->filter('.toast-container.bottom-0.start-0'));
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
