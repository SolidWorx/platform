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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Layout;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\NotificationBundle\Controller\DismissController;
use SolidWorx\Platform\NotificationBundle\Controller\HistoryController;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\NotificationCenter;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\Notification\Fixtures\NotificationUserProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Ulid;
use Twig\Environment;
use function restore_exception_handler;
use function sprintf;
use function str_contains;

/**
 * The Ui layouts with the Notification bundle enabled render the bell, the urgent banner and the notice card. The
 * same layouts without the bundle are covered by LayoutRenderingTest (no notification markup, no error).
 */
#[CoversNothing]
final class NotificationLayoutTest extends KernelTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $request = Request::create('/dashboard');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'app' => ['@LayoutTest/app_page.html.twig'];
        yield 'condensed' => ['@LayoutTest/condensed_page.html.twig'];
    }

    #[DataProvider('pages')]
    public function testRendersTheBellBannerAndCard(string $page): void
    {
        $urgent = $this->notification('Outage tonight', Level::Urgent, '2026-05-03');
        $notice = $this->notification('New feature', Level::Notice, '2026-05-02');
        $this->notification('Older feature', Level::Notice, '2026-05-01');
        $this->notification('Quiet tip', Level::Quiet, '2026-05-04');
        $this->authenticate();

        $crawler = new Crawler($this->render($page));

        $bell = $crawler->filter('header.navbar [data-controller="notification"].nav-item.dropdown');
        self::assertCount(1, $bell);
        self::assertStringStartsWith('4', $bell->filter('[data-notification-target="unreadCount"]')->text());
        self::assertCount(4, $bell->filter('[data-notification-target="item"]'));
        self::assertSame('/notifications', $bell->filter('a[href="/notifications"]')->attr('href'));

        if ($page === '@LayoutTest/app_page.html.twig') {
            // The top navbar is hidden on phones in the sidebar layout; the sidebar's mobile nav has its own bell.
            $mobileBell = $crawler->filter('aside .navbar-nav.d-lg-none [data-controller="notification"]');
            self::assertCount(1, $mobileBell);
            self::assertStringStartsWith('4', $mobileBell->filter('[data-notification-target="unreadCount"]')->text());
        }

        // The banner sits at the top of the page body, before the content; only the newest urgent one.
        $banner = $crawler->filter('.page-body .alert-danger');
        self::assertCount(1, $banner);
        self::assertStringContainsString('Outage tonight', $banner->text());
        self::assertStringContainsString('<p>Body of Outage tonight</p>', $banner->html());
        self::assertSame(sprintf('/notifications/%s/dismiss', $urgent->getId()), $banner->filter('form')->attr('action'));
        self::assertMatchesRegularExpression('/^\S{20,}$/', (string) $banner->filter('input[name="_token"]')->attr('value'));

        // One card at a time: the newest notice.
        $card = $crawler->filter('.page > .toast-container .toast');
        self::assertCount(1, $card);
        self::assertStringContainsString('New feature', $card->text());
        self::assertStringNotContainsString('Older feature', $card->text());
        self::assertSame(sprintf('/notifications/%s/dismiss', $notice->getId()), $card->filter('form')->attr('action'));
    }

    public function testNothingToShow(): void
    {
        $this->authenticate();

        $crawler = new Crawler($this->render('@LayoutTest/app_page.html.twig'));

        self::assertCount(1, $crawler->filter('header.navbar [data-controller="notification"]'), 'The bell is always there for a signed-in user.');
        self::assertCount(0, $crawler->filter('[data-notification-target="badge"]'));
        // The notice card's toast; the base layout's own toast stack only holds blank blueprints.
        self::assertCount(0, $crawler->filter('.alert-danger, [data-controller="notification"] .toast'));
    }

    public function testAnonymousPagesHaveNoNotificationMarkup(): void
    {
        $this->notification('Outage tonight', Level::Urgent, '2026-05-03');

        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringNotContainsString('data-controller="notification"', $html);
        self::assertStringNotContainsString('Outage tonight', $html);
    }

    /**
     * With multi-tenancy off the platform removes TenantContext; the bundle must still boot, send and render.
     */
    public function testWorksWithoutMultiTenancy(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel([
            'environment' => 'single_tenant',
        ]);
        self::assertFalse(self::getContainer()->has(TenantContext::class));
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $request = Request::create('/dashboard');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);

        $center = self::getContainer()->get(NotificationCenter::class);
        self::assertInstanceOf(NotificationCenter::class, $center);
        $center->send(recipient: null, title: 'Outage tonight', body: 'Body', level: Level::Urgent, tenant: new Ulid());
        self::assertInstanceOf(HistoryController::class, self::getContainer()->get(HistoryController::class));
        self::assertInstanceOf(DismissController::class, self::getContainer()->get(DismissController::class));
        $this->authenticate();

        $crawler = new Crawler($this->render('@LayoutTest/app_page.html.twig'));

        self::assertStringStartsWith('1', $crawler->filter('header.navbar [data-notification-target="unreadCount"]')->text());
        self::assertStringContainsString('Outage tonight', $crawler->filter('.page-body .alert-danger')->text());
    }

    /**
     * Review focus: page rendering never calls the remote feed (or anything else) over HTTP.
     */
    public function testRenderingAPageMakesNoHttpCalls(): void
    {
        $factory = self::getContainer()->get(FailingResponseFactory::class);
        self::assertInstanceOf(FailingResponseFactory::class, $factory);

        $this->notification('Outage tonight', Level::Urgent, '2026-05-03');
        $this->notification('New feature', Level::Notice, '2026-05-02');
        $this->authenticate();

        $html = $this->render('@LayoutTest/app_page.html.twig');

        self::assertStringContainsString('Outage tonight', $html);
        self::assertSame(0, $factory->calls);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        $environment = $options['environment'] ?? 'test';
        self::assertIsString($environment);

        return new NotificationLayoutTestKernel($environment, debug: true);
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render($template);
    }

    private function authenticate(): void
    {
        $provider = self::getContainer()->get(NotificationUserProvider::class);
        self::assertInstanceOf(NotificationUserProvider::class, $provider);
        $user = $provider->user();

        $tokenStorage = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function notification(string $title, Level $level, string $publishedAt): Notification
    {
        // SQLite truncates bound binary strings at NUL, so skip ULIDs containing one.
        do {
            $id = new Ulid();
        } while (str_contains($id->toBinary(), "\0"));

        $notification = new Notification(
            source: Source::App,
            level: $level,
            audience: Audience::All,
            title: $title,
            body: 'Body of ' . $title,
            publishedAt: new DateTimeImmutable($publishedAt),
            id: $id,
        );

        $entityManager = $this->entityManager();
        $entityManager->persist($notification);
        $entityManager->flush();

        return $notification;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
