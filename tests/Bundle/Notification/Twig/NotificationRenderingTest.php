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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Twig;

use Carbon\CarbonImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\NotificationBundle\DependencyInjection\SolidWorxPlatformNotificationExtension;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Twig\NotificationExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use function sprintf;

#[CoversClass(NotificationExtension::class)]
#[CoversClass(SolidWorxPlatformNotificationExtension::class)]
final class NotificationRenderingTest extends KernelTestCase
{
    /**
     * @param list<string> $contains
     * @param list<string> $notContains
     */
    #[DataProvider('bodies')]
    public function testRendersBodySafely(Source $source, string $body, array $contains, array $notContains): void
    {
        $html = $this->render($source, $body);

        foreach ($contains as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        foreach ($notContains as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html);
        }
    }

    /**
     * @return iterable<string, array{Source, string, list<string>, list<string>}>
     */
    public static function bodies(): iterable
    {
        $link = static fn (string $url): string => sprintf('href="%s"', $url);

        // Hostile input, remote source.
        yield 'script tag' => [Source::Remote, '<script>alert(1)</script>', [], ['<script']];
        yield 'javascript link' => [Source::Remote, '[x](javascript:alert(1))', [], ['javascript:', 'href']];
        yield 'uppercase javascript link' => [Source::Remote, '[x](JAVASCRIPT:alert(1))', [], ['javascript:', 'href']];
        yield 'data link' => [Source::Remote, '[x](data:text/html;base64,PHNjcmlwdD4=)', [], ['data:', 'href']];
        yield 'markdown image' => [Source::Remote, '![p](https://solidworx.co/p.png)', [], ['<img']];
        yield 'raw image with handler' => [Source::Remote, '<img src=x onerror=alert(1)>', [], ['onerror', '<img']];
        yield 'event attribute on link' => [Source::Remote, '<a href="https://solidworx.co" onclick="x">a</a>', [], ['onclick']];
        yield 'iframe' => [Source::Remote, '<iframe src="https://solidworx.co"></iframe>', [], ['<iframe']];
        yield 'style' => [Source::Remote, '<style>body{}</style>', [], ['<style', 'body{}']];
        yield 'http link' => [Source::Remote, '[x](http://solidworx.co)', ['>x</a>'], ['href']];
        yield 'foreign host' => [Source::Remote, '[x](https://evil.com)', [], ['href', 'evil.com']];
        yield 'host suffix lookalike' => [Source::Remote, '[x](https://evilsolidworx.co)', [], ['href']];
        yield 'host prefix lookalike' => [Source::Remote, '[x](https://solidworx.co.evil.com)', [], ['href']];
        yield 'encoded javascript link' => [Source::Remote, '[x](jav&#x61;script:alert(1))', [], ['href', 'javascript:']];
        yield 'protocol-relative link' => [Source::Remote, '[x](//evil.com)', [], ['href']];
        yield 'protocol-relative link on app' => [Source::App, '[x](//evil.com)', [], ['href']];
        yield 'backslash link on remote' => [Source::Remote, '[c](/\\evil.com)', [], ['href="/\\evil.com', 'href="//evil.com']];
        yield 'backslash link on app' => [Source::App, '[c](/\\evil.com)', [], ['href="/\\evil.com', 'href="//evil.com']];
        yield 'backslash raw anchor on app' => [Source::App, '<a href="/\\evil.com">c</a>', [], ['href="/\\evil.com', 'href="//evil.com']];
        yield 'userinfo host' => [Source::Remote, '[x](https://solidworx.co@evil.com)', [], ['href']];
        yield 'relative link on remote' => [Source::Remote, '[x](/invoices/1)', [], ['href']];
        yield 'style inside block' => [Source::Remote, '<div><style>body{}</style>kept</div>', ['kept'], ['<style', 'body{}', '<div']];
        yield 'script inside block' => [Source::Remote, '<div><script>alert(1)</script>kept</div>', ['kept'], ['<script', 'alert(1)', '<div']];
        yield 'release notes on foreign host' => [Source::Remote, '[Read the release notes](https://evil.com/releases/3.4.0)', ['Read the release notes'], ['href', 'evil.com']];
        yield 'app host on remote' => [Source::Remote, '[x](https://' . NotificationRenderingTestKernel::APP_HOST . '/i/1)', [], ['href']];

        // Allowed output.
        yield 'release notes link' => [Source::Remote, '[Read the release notes](https://solidworx.co/releases/3.4.0)', [$link('https://solidworx.co/releases/3.4.0'), '>Read the release notes</a>', 'rel="noopener noreferrer"'], []];
        yield 'allowed link' => [Source::Remote, '[notes](https://solidworx.co/blog)', [$link('https://solidworx.co/blog'), 'rel="noopener noreferrer"', 'target="_blank"'], []];
        yield 'apex host' => [Source::Remote, '[x](https://solidworx.co)', [$link('https://solidworx.co')], []];
        yield 'subdomain' => [Source::Remote, '[x](https://blog.solidworx.co)', [$link('https://blog.solidworx.co')], []];
        yield 'link with title' => [Source::Remote, '[x](https://solidworx.co "title")', [$link('https://solidworx.co')], ['title=']];
        yield 'bold' => [Source::Remote, '**bold**', ['<strong>bold</strong>'], []];
        yield 'list' => [Source::Remote, "- a\n- b", ['<ul>', '<li>a</li>'], []];
        yield 'heading text' => [Source::Remote, "## Update\n\nBody", ['Update', '<p>Body</p>'], ['<h2']];
        yield 'blockquote text' => [Source::Remote, '> quoted', ['<p>quoted</p>'], ['<blockquote']];
        yield 'fenced code text' => [Source::Remote, "```php\necho 1;\n```", ['<code>echo 1;'], ['<pre', 'class=']];
        yield 'div text' => [Source::Remote, '<div>text</div>', ['text'], ['<div']];
        yield 'relative link on app' => [Source::App, '[x](/invoices/1)', [$link('/invoices/1'), 'rel="noopener noreferrer"'], []];
        yield 'app host on app' => [Source::App, '[x](https://' . NotificationRenderingTestKernel::APP_HOST . '/i/1)', [$link('https://' . NotificationRenderingTestKernel::APP_HOST . '/i/1'), 'rel="noopener noreferrer"'], []];
        yield 'allow-list on app' => [Source::App, '[x](https://solidworx.co)', [$link('https://solidworx.co')], []];
        yield 'foreign host on app' => [Source::App, '[x](https://evil.com)', [], ['href']];
    }

    #[Override]
    protected static function getKernelClass(): string
    {
        return NotificationRenderingTestKernel::class;
    }

    private function render(Source $source, string $body): string
    {
        $twig = self::getContainer()->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);

        $notification = new Notification($source, Level::Quiet, Audience::All, 'Title', $body, CarbonImmutable::now());

        return $twig->createTemplate('{{ notification_body(n) }}')->render([
            'n' => $notification,
        ]);
    }
}
