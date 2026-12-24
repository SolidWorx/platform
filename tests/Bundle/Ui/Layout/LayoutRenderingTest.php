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

namespace SolidWorx\Platform\Tests\Bundle\Ui\Layout;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Twig\Environment;
use Twig\Error\RuntimeError;

/**
 * Renders the layouts shipped by the UI bundle and asserts the Tabler structure they produce, which
 * is a public contract consumed by downstream apps.
 */
#[CoversNothing]
final class LayoutRenderingTest extends KernelTestCase
{
    private Session $session;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->session = new Session(new MockArraySessionStorage());

        $request = Request::create('/dashboard');
        $request->setSession($this->session);

        $this->requestStack()->push($request);
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        // Booting the kernel in debug mode registers a Symfony exception handler that it does not
        // remove; restore it so PHPUnit does not flag the test as risky.
        restore_exception_handler();
    }

    #[TestWith(['en', '<html lang="en" dir="ltr"'])]
    #[TestWith(['pt_BR', '<html lang="pt-BR" dir="ltr"'])]
    #[TestWith(['ar', '<html lang="ar" dir="rtl"'])]
    #[TestWith(['ar_EG', '<html lang="ar-EG" dir="rtl"'])]
    public function testTheDocumentFollowsTheLanguageAndItsDirection(string $locale, string $expected): void
    {
        $this->requestStack()->getCurrentRequest()?->setLocale($locale);

        self::assertStringContainsString($expected, $this->render('@LayoutTest/app_page.html.twig'));
    }

    public function testAppLayoutRendersASidebarAndATopNavbar(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('<aside class="navbar navbar-vertical navbar-expand-lg" data-bs-theme="dark">', $html);
        self::assertStringContainsString('<header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">', $html);
        self::assertStringContainsString('<div class="page-wrapper">', $html);
        self::assertStringContainsString('<div class="page-body">', $html);
    }

    public function testAppLayoutRendersThePageHeaderFromBlocks(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('<div class="page-pretitle">Overview</div>', $html);
        self::assertStringContainsString('<h2 class="page-title">Dashboard</h2>', $html);
        self::assertStringContainsString('<a href="/reports/new" class="btn btn-primary">Create report</a>', $html);
        self::assertStringContainsString('<div class="btn-list">', $html);
    }

    public function testThePageTitleBlockAlsoDrivesTheDocumentTitle(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('<title>Dashboard · Acme Platform</title>', $html);
    }

    public function testDocumentTitleFallsBackToTheApplicationName(): void
    {
        $html = $this->render('@LayoutTest/no_title.html.twig');

        self::assertStringContainsString('<title>Acme Platform</title>', $html);
    }

    public function testAppLayoutRendersTheSidebarMenu(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('<ul class="navbar-nav pt-lg-3">', $html);
        self::assertStringContainsString('href="/dashboard"', $html);
        self::assertStringContainsString('<span class="nav-link-title">', $html);
    }

    public function testAppLayoutRendersAFooterAndTheAssets(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('<footer class="footer footer-transparent d-print-none">', $html);
        self::assertStringContainsString('Acme Platform', $html);
        self::assertStringContainsString('/build/platform.css', $html);
        self::assertStringContainsString('/build/platform.js', $html);
    }

    public function testLayoutOptionsSetByATemplateAreApplied(): void
    {
        $html = $this->render('@LayoutTest/app_customised.html.twig');

        self::assertStringContainsString('class="layout-fluid"', $html);
        self::assertStringContainsString('<div class="container-fluid">', $html);
        self::assertStringContainsString('sticky-top', $html);
        self::assertStringContainsString('<header class="navbar navbar-expand-md sticky-top d-none d-lg-flex d-print-none" data-bs-theme="dark">', $html);
        self::assertStringContainsString('navbar-end', $html);
        self::assertStringContainsString('navbar-transparent', $html);
        self::assertStringNotContainsString('<footer', $html);
    }

    /**
     * `ui_layout()` is the recommended way to set options: Twig matches its named arguments
     * against the PHP signature, so an IDE can complete them and a typo is a hard error.
     */
    public function testOptionsCanBeSetWithNamedArguments(): void
    {
        $html = $this->render('@LayoutTest/app_named_options.html.twig');

        self::assertStringContainsString('class="layout-fluid"', $html);
        self::assertStringContainsString('<div class="container-fluid">', $html);
        self::assertStringContainsString('data-bs-theme="dark"', $html);
        self::assertStringNotContainsString('<footer', $html);
    }

    public function testAnOptionThatDoesNotExistIsRejected(): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIsOrContains('Unknown layout option "navbar_stick". Did you mean "navbar_sticky"?');

        $this->render('@LayoutTest/invalid_option.html.twig');
    }

    public function testBrandBlocksAreOverridableFromThePage(): void
    {
        $html = $this->render('@LayoutTest/app_customised.html.twig');

        self::assertStringContainsString('<a href="/dashboard" aria-label="Acme Platform">', $html);
        self::assertStringContainsString('<img src="/logo.svg" alt="" class="navbar-brand-image" />', $html);
    }

    public function testNavbarBlocksAreOverridableFromThePage(): void
    {
        $html = $this->render('@LayoutTest/app_customised.html.twig');

        self::assertStringContainsString('id="navbar-search"', $html);
    }

    public function testDroppingTheNavbarLeavesTheSidebarOnly(): void
    {
        $html = $this->render('@LayoutTest/app_no_navbar.html.twig');

        self::assertStringContainsString('<aside class="navbar navbar-vertical', $html);
        self::assertStringNotContainsString('<header', $html);
        self::assertStringContainsString('class="layout-fluid"', $html);
    }

    public function testCondensedLayoutRendersAStandaloneNavbarWithoutASidebar(): void
    {
        $html = $this->render('@LayoutTest/condensed_page.html.twig');

        self::assertStringNotContainsString('<aside', $html);
        self::assertStringContainsString('<header class="navbar navbar-expand-md d-print-none">', $html);
        self::assertStringContainsString('class="navbar-brand navbar-brand-autodark d-none-navbar-horizontal pe-0 pe-md-3"', $html);
        self::assertStringContainsString('data-bs-target="#navbar-menu"', $html);
        self::assertStringContainsString('<div class="page-wrapper">', $html);
        self::assertStringContainsString('<p id="condensed-content">Condensed layout content</p>', $html);
    }

    public function testCondensedLayoutRendersTheNavbarMenuHorizontally(): void
    {
        $html = $this->render('@LayoutTest/condensed_page.html.twig');

        self::assertStringContainsString('<ul class="navbar-nav">', $html);
        self::assertStringNotContainsString('pt-lg-3', $html);
        self::assertStringContainsString('data-bs-auto-close="outside"', $html);
    }

    public function testCleanLayoutHasNoNavigation(): void
    {
        $html = $this->render('@LayoutTest/clean_page.html.twig');

        self::assertStringNotContainsString('<aside', $html);
        self::assertStringNotContainsString('<header', $html);
        self::assertStringContainsString('<div class="page-wrapper">', $html);
        self::assertStringContainsString('<h2 class="page-title">Not found</h2>', $html);
        self::assertStringContainsString('<p id="clean-content">Clean layout content</p>', $html);
    }

    public function testSecurityLayoutCentresTheContent(): void
    {
        $html = $this->render('@LayoutTest/security_page.html.twig');

        self::assertStringContainsString('<div class="page page-center">', $html);
        self::assertStringContainsString('<div class="container container-tight py-4">', $html);
        self::assertStringContainsString('<div class="navbar-brand navbar-brand-autodark">', $html);
        self::assertStringNotContainsString('page-wrapper', $html);
        self::assertStringContainsString('id="security-content"', $html);
    }

    public function testFlashMessagesAreRenderedByEveryLayout(): void
    {
        $this->session->getFlashBag()->add('error', 'Something went wrong');
        $this->session->getFlashBag()->add('success', 'Saved');

        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('class="alert alert-danger alert-dismissible no-print"', $html);
        self::assertStringContainsString('Something went wrong', $html);
        self::assertStringContainsString('class="alert alert-success alert-dismissible no-print"', $html);
        self::assertStringContainsString('Saved', $html);

        // Alerts by default: the toast stack is on the page, but holds none of them.
        $pending = new Crawler($html)->filter('template[data-toast-container-target="pending"]');
        self::assertCount(1, $pending);
        self::assertSame('', trim($pending->html()));
    }

    public function testTheToastOptionShowsFlashMessagesAsToasts(): void
    {
        $this->session->getFlashBag()->add('error', 'Something went wrong');
        $this->session->getFlashBag()->add('success', 'Saved');
        $this->session->getFlashBag()->add('notice', 'Heads up');

        $html = $this->render('@LayoutTest/app_toast_flashes.html.twig');
        $crawler = new Crawler($html);

        self::assertCount(0, $crawler->filter('.alert'));
        self::assertCount(1, $crawler->filter('#app-content'));

        $container = $crawler->filter('body > .toast-container[data-controller="toast-container"]');
        self::assertCount(1, $container);

        $toasts = new Crawler($container->filter('template[data-toast-container-target="pending"]')->html())->filter('.toast');
        self::assertCount(3, $toasts);
        self::assertSame('alert', $toasts->eq(0)->attr('role'));
        self::assertSame('Something went wrong', $toasts->eq(0)->filter('[data-toast-target="message"]')->text());
        self::assertCount(1, $toasts->eq(0)->filter('.text-danger'));
        self::assertSame('status', $toasts->eq(1)->attr('role'));
        self::assertSame('Saved', $toasts->eq(1)->filter('[data-toast-target="message"]')->text());
        self::assertCount(1, $toasts->eq(2)->filter('.text-info'));

        // Flash messages are not actions.
        self::assertCount(0, $toasts->filter('[data-toast-target="action"]'));
        // Shown once: reading the flashes empties the bag.
        self::assertSame([], $this->session->getFlashBag()->peekAll());
    }

    public function testTheUserMenuIsOmittedForAnonymousVisitors(): void
    {
        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringNotContainsString('aria-label="Open user menu"', $html);
    }

    public function testTheUserMenuIsRenderedForAuthenticatedUsers(): void
    {
        $this->authenticate();

        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('aria-label="Open user menu"', $html);
        self::assertStringContainsString('<span class="avatar avatar-sm">US</span>', $html);
        self::assertStringContainsString(LayoutTestKernel::USERNAME, $html);
        self::assertStringContainsString('action="/logout"', $html);
    }

    /**
     * The layouts include the notification slots with `ignore_missing`: without the Notification bundle the
     * `@SolidWorxPlatformNotification` namespace does not exist, and the slots render nothing.
     */
    #[DataProvider('layoutPages')]
    public function testNotificationSlotsAreEmptyWithoutTheNotificationBundle(string $page): void
    {
        $this->authenticate();

        $html = $this->render($page);

        self::assertStringNotContainsString('notification', $html);
        // The notice card's toast, not the base layout's own (empty) toast stack.
        self::assertStringNotContainsString('bottom-0 end-0', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function layoutPages(): iterable
    {
        yield 'app' => ['@LayoutTest/app_page.html.twig'];
        yield 'condensed' => ['@LayoutTest/condensed_page.html.twig'];
    }

    public function testTheUserMenuRendersTheUserMenuEntriesAboveTheLogoutLink(): void
    {
        $this->authenticate();

        $html = $this->render('@LayoutTest/app_page.html.twig');

        // Entries are dropdown items, not the sidebar's `<li class="nav-item"><a class="nav-link">`,
        // and the `icon` extra resolves to a Tabler icon.
        self::assertMatchesRegularExpression(
            '#<a href="/profile" class="dropdown-item"><svg [^>]*class="icon dropdown-item-icon"[^>]*>.*?</svg>Profile</a>#s',
            $html,
        );

        // An entry with children groups them under a header rather than nesting a dropdown.
        self::assertStringContainsString('<div class="dropdown-header">Workspace</div>', $html);
        self::assertStringContainsString('<a href="/settings/api-keys" class="dropdown-item">API keys</a>', $html);

        // The `divider` extra draws a separator above its own entry.
        self::assertMatchesRegularExpression(
            '#<div class="dropdown-divider"></div>\s*<div class="dropdown-header">Workspace</div>#',
            $html,
        );

        // …and the partial always puts one between the menu and the logout form.
        self::assertMatchesRegularExpression(
            '#<div class="dropdown-divider"></div>\s*<form method="post" action="/logout">#',
            $html,
        );

        self::assertLessThan(
            strpos($html, 'action="/logout"'),
            strpos($html, '<a href="/profile" class="dropdown-item">'),
            'The menu entries should come before the logout link.',
        );
    }

    /**
     * @param array<array-key, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new LayoutTestKernel('test', true);
    }

    private function authenticate(): void
    {
        $user = new InMemoryUser(LayoutTestKernel::USERNAME, 'password', ['ROLE_USER']);

        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = self::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function render(string $template): string
    {
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');

        return $twig->render($template);
    }

    private function requestStack(): RequestStack
    {
        /** @var RequestStack $requestStack */
        $requestStack = self::getContainer()->get('request_stack');

        return $requestStack;
    }
}
