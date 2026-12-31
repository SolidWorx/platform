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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\Headers;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Security\EventListener\NoStoreListener;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\InMemoryUser;
use function restore_exception_handler;
use function set_exception_handler;

#[CoversClass(NoStoreListener::class)]
final class SecurityHeadersTest extends TestCase
{
    private ?SecurityHeadersTestKernel $kernel = null;

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;

        // Booting a kernel can leave its exception handler behind, which PHPUnit reports as risky.
        while (true) {
            $handler = set_exception_handler(null);
            restore_exception_handler();

            if ($handler === null) {
                break;
            }

            restore_exception_handler();
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function providePages(): iterable
    {
        yield 'a page' => ['/page', 200];
        yield '403' => ['/forbidden', 403];
        yield '404' => ['/nothing-here', 404];
        yield '405' => ['/post-only', 405];
        yield '500' => ['/broken', 500];
    }

    #[DataProvider('providePages')]
    public function testTheHeadersAreOnEveryPageInProduction(string $path, int $status): void
    {
        $response = $this->get($path, signedIn: false, environment: 'prod');

        self::assertSame($status, $response->getStatusCode());
        self::assertStringContainsString("default-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('max-age=31536000', (string) $response->headers->get('Strict-Transport-Security'));
        self::assertTrue($response->headers->has('Referrer-Policy'));
        self::assertTrue($response->headers->has('Permissions-Policy'));
    }

    #[DataProvider('providePages')]
    public function testNothingASignedInUserSeesIsStored(string $path, int $status): void
    {
        $response = $this->get($path, signedIn: true);

        self::assertSame($status, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    public function testASignedOutPageIsNotChanged(): void
    {
        self::assertFalse($this->get('/page', signedIn: false)->headers->hasCacheControlDirective('no-store'));
    }

    public function testAPublicResponseKeepsItsCaching(): void
    {
        self::assertFalse($this->get('/public', signedIn: true)->headers->hasCacheControlDirective('no-store'));
    }

    public function testItIsOffByDefault(): void
    {
        self::assertFalse($this->get('/page', signedIn: true, noStore: false)->headers->hasCacheControlDirective('no-store'));
    }

    private function get(string $path, bool $signedIn, string $environment = 'test', bool $noStore = true): Response
    {
        $this->kernel = new SecurityHeadersTestKernel($environment, $noStore);
        $this->kernel->boot();
        $browser = new KernelBrowser($this->kernel, [
            'HTTPS' => true,
        ]);

        if ($signedIn) {
            $browser->loginUser(new InMemoryUser('user', 'unused', ['ROLE_USER']));
        }

        $browser->request('GET', $path);

        return $browser->getResponse();
    }
}
