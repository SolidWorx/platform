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

use Carbon\CarbonImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;
use function restore_exception_handler;

/**
 * The notification bell, card and banner are props-only Ui components: they get plain values (the body already
 * sanitised to HTML), never NotificationBundle objects.
 */
#[CoversNothing]
final class NotificationComponentsTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testBellRendersTheBadgeAndItems(): void
    {
        $crawler = $this->render('Ui:NotificationBell', [
            'count' => 3,
            'items' => [$this->item('First', 'quiet'), $this->item('Second', 'urgent', id: '02')],
            'history_url' => '/notifications',
        ]);

        $bell = $crawler->filter('[data-controller="notification"]');
        self::assertCount(1, $bell);
        self::assertSame('3', $bell->attr('data-notification-count-value'));
        // Visually-hidden text, not aria-label, which would hide the badge's unread count from screen readers.
        $button = $crawler->filter('button[data-bs-toggle="dropdown"]');
        self::assertNull($button->attr('aria-label'));
        self::assertSame('Show notifications', $button->filter('.visually-hidden')->first()->text());

        // Tabler draws the navbar dot only for an empty .badge.
        $badge = $crawler->filter('[data-notification-target="badge"]');
        self::assertCount(1, $badge);
        self::assertSame('', $badge->html());
        self::assertStringStartsWith('3', $crawler->filter('.visually-hidden[data-notification-target="unread"]')->text());

        self::assertNotNull($crawler->filter('[data-notification-target="empty"]')->attr('hidden'));

        $items = $crawler->filter('[data-notification-target="item"]');
        self::assertCount(2, $items);
        self::assertStringContainsString('First', $items->eq(0)->text());
        self::assertStringContainsString('<p>Body of <strong>First</strong></p>', $items->eq(0)->html());

        $form = $items->eq(1)->filter('form');
        self::assertSame('post', $form->attr('method'));
        self::assertSame('/notifications/02/dismiss', $form->attr('action'));
        self::assertSame('token-02', $form->filter('input[name="_token"]')->attr('value'));
        self::assertCount(1, $form->filter('button[type="submit"][aria-label]'));

        self::assertSame('/notifications', $crawler->filter('.dropdown-menu a[href="/notifications"]')->attr('href'));
    }

    public function testBellWithoutNotificationsHasNoBadge(): void
    {
        $crawler = $this->render('Ui:NotificationBell', [
            'count' => 0,
            'items' => [],
            'history_url' => '/notifications',
        ]);

        self::assertCount(1, $crawler->filter('[data-controller="notification"]'));
        self::assertCount(0, $crawler->filter('[data-notification-target="badge"]'));
        self::assertCount(0, $crawler->filter('.badge'));
        // The same empty state the controller reveals after the last dismiss.
        $empty = $crawler->filter('[data-notification-target="empty"]');
        self::assertNull($empty->attr('hidden'));
        self::assertSame('No new notifications', $empty->text());
    }

    public function testTitlesAreEscaped(): void
    {
        $html = (string) $this->renderTwigComponent('Ui:NotificationBell', [
            'count' => 1,
            'items' => [[
                'body_html' => '<p>Safe body</p>',
            ] + $this->item('<script>alert(1)</script>', 'notice')],
            'history_url' => '/notifications',
        ]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testBannerIsADangerAlertWhoseCloseButtonPostsTheDismissal(): void
    {
        $crawler = $this->render('Ui:NotificationBanner', [
            'item' => $this->item('Outage tonight', 'urgent'),
        ]);

        $alert = $crawler->filter('.alert');
        self::assertCount(1, $alert);
        self::assertStringContainsString('alert-danger', (string) $alert->attr('class'));
        self::assertStringContainsString('alert-dismissible', (string) $alert->attr('class'));
        self::assertSame('notification', $alert->attr('data-controller'));
        self::assertSame('item', $alert->attr('data-notification-target'));
        self::assertStringContainsString('Outage tonight', $alert->text());
        self::assertStringContainsString('<p>Body of <strong>Outage tonight</strong></p>', $alert->html());

        // The close button submits the dismissal instead of only hiding the alert client-side.
        self::assertCount(0, $crawler->filter('[data-bs-dismiss="alert"]'));
        $form = $alert->filter('form');
        self::assertSame('post', $form->attr('method'));
        self::assertSame('/notifications/01/dismiss', $form->attr('action'));
        self::assertSame('token-01', $form->filter('input[name="_token"]')->attr('value'));
        self::assertCount(1, $form->filter('button.btn-close[type="submit"][aria-label]'));
    }

    public function testCardIsABottomCornerToast(): void
    {
        $crawler = $this->render('Ui:NotificationCard', [
            'item' => $this->item('New feature', 'notice'),
        ]);

        $container = $crawler->filter('.toast-container.position-fixed.bottom-0.end-0');
        self::assertCount(1, $container);
        self::assertSame('notification', $container->attr('data-controller'));

        $toast = $container->filter('.toast.show[data-notification-target="item"]');
        self::assertCount(1, $toast);
        self::assertStringContainsString('New feature', $toast->filter('.toast-header')->text());
        self::assertStringContainsString('<p>Body of <strong>New feature</strong></p>', $toast->filter('.toast-body')->html());
        self::assertSame('/notifications/01/dismiss', $toast->filter('form')->attr('action'));
    }

    public function testAlertWithoutADismissUrlKeepsTheClientSideCloseButton(): void
    {
        $crawler = $this->render('Ui:Alert', [
            'type' => 'danger',
            'dismissible' => true,
        ]);

        self::assertCount(1, $crawler->filter('a.btn-close[data-bs-dismiss="alert"]'));
        self::assertCount(0, $crawler->filter('form'));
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

    /**
     * @return array<string, mixed>
     */
    private function item(string $title, string $level, string $id = '01'): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'body_html' => '<p>Body of <strong>' . $title . '</strong></p>',
            'level' => $level,
            'published_at' => CarbonImmutable::parse('2026-05-01 10:00'),
            'dismiss_url' => '/notifications/' . $id . '/dismiss',
            'csrf' => 'token-' . $id,
        ];
    }
}
