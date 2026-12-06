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

namespace SolidWorx\Platform\Tests\Bundle\Licensing;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\RequestContext;
use function array_shift;
use function dirname;
use function json_encode;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(Entitlements::class)]
final class EntitlementsTest extends TestCase
{
    private const int T = 1_800_000_000;

    private const int RFA = self::T + 86400;

    private const int EXP = self::T + 604800;

    private string $dir;

    private LicenseStore $store;

    private TokenFactory $tokens;

    private MockClock $clock;

    private ArrayAdapter $cache;

    /**
     * @var list<MockResponse|RuntimeException>
     */
    private array $responses = [];

    /**
     * @var list<array{url: string, timeout: mixed}>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('licensing_entitlements_', true) . '/prod';
        $this->store = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new InMemoryStore()), $this->dir);
        $this->tokens = new TokenFactory();
        $this->clock = new MockClock('@' . self::T);
        $this->cache = new ArrayAdapter(clock: $this->clock);

        $this->store->update(fn (LicenseState $s): LicenseState => new LicenseState(['K1'], $this->token(['remove_branding'])));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->dir));
    }

    public function testHasWithFreshTokenMakesNoHttpCall(): void
    {
        $entitlements = $this->entitlements();

        self::assertTrue($entitlements->has('remove_branding'));
        self::assertFalse($entitlements->has('invoice_templates'));
        self::assertSame([], $this->requests);
    }

    public function testHasForReadsSubjectGrant(): void
    {
        $this->store->update(fn (LicenseState $s): LicenseState => new LicenseState(['K1'], $this->token(['template_modern@A'])));
        $entitlements = $this->entitlements();

        self::assertTrue($entitlements->hasFor('template_modern', 'A'));
        self::assertFalse($entitlements->hasFor('template_modern', 'B'));
        self::assertFalse($entitlements->has('template_modern'));
        self::assertFalse($entitlements->hasFor('template_modern', ''));
    }

    public function testHasAfterRfaRefreshesWith3sTimeout(): void
    {
        $this->clock->modify('@' . (self::RFA + 1));
        $this->responses = [$this->license($this->token(['invoice_templates'], iat: self::RFA))];

        $entitlements = $this->entitlements();

        self::assertTrue($entitlements->has('invoice_templates'));
        self::assertFalse($entitlements->has('remove_branding'));
        self::assertCount(1, $this->requests);
        self::assertStringEndsWith('/v1/licenses/verify', $this->requests[0]['url']);
        self::assertSame(3.0, $this->requests[0]['timeout']);
    }

    public function testHasKeepsCachedTokenWhenRefreshFails(): void
    {
        $this->clock->modify('@' . (self::EXP - 1));
        $this->responses = [self::providerError()];

        self::assertTrue($this->entitlements()->has('remove_branding'));
        self::assertCount(1, $this->requests);
    }

    public function testBackOffAfterFailedRefreshSkipsHttp(): void
    {
        $this->clock->modify('@' . (self::RFA + 1));
        $this->responses = [self::providerError()];
        $entitlements = $this->entitlements();

        self::assertTrue($entitlements->has('remove_branding'));

        $entitlements->reset();
        $this->store->reset();
        $this->clock->sleep(899);

        self::assertTrue($entitlements->has('remove_branding'));
        self::assertCount(1, $this->requests);

        // Back-off over: the next request refreshes again.
        $this->responses = [self::providerError()];
        $entitlements->reset();
        $this->clock->sleep(2);

        self::assertTrue($entitlements->has('remove_branding'));
        self::assertCount(2, $this->requests);
    }

    public function testUnverifiableTokenKeepsEntitlementAndBacksOff(): void
    {
        $this->clock->modify('@' . (self::RFA + 1));
        $this->responses = [$this->license('v1.test.forged.forged')];
        $entitlements = $this->entitlements();

        self::assertTrue($entitlements->has('remove_branding'));

        $entitlements->reset();
        $this->store->reset();
        $this->clock->sleep(899);

        self::assertTrue($entitlements->has('remove_branding'));
        self::assertCount(1, $this->requests);
    }

    public function testStatusSkipsTheServiceWhileBackingOff(): void
    {
        $this->responses = [self::providerError()];
        $entitlements = $this->entitlements();

        self::assertNull($entitlements->status()['response']);
        self::assertTrue($this->cache->hasItem('solidworx_licensing_backoff'));

        $this->clock->sleep(899);
        self::assertNull($entitlements->status()['response']);
        self::assertCount(1, $this->requests);
    }

    public function testStatusWithoutKeysDoesNotBackOff(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => new LicenseState());

        self::assertNull($this->entitlements()->status()['response']);
        self::assertFalse($this->cache->hasItem('solidworx_licensing_backoff'));
        self::assertSame([], $this->requests);
    }

    public function testHasWithoutKeysDoesNotBackOffAStatusCallAfterAKeyIsAdded(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => new LicenseState());
        $entitlements = $this->entitlements();

        self::assertFalse($entitlements->has('remove_branding'));
        self::assertFalse($this->cache->hasItem('solidworx_licensing_backoff'));

        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['K1']));
        $this->responses = [$this->license($this->token(['remove_branding']))];

        self::assertNotNull($entitlements->status()['response']);
    }

    public function testHasFalseAfterExpEvenIfServiceDown(): void
    {
        $this->clock->modify('@' . self::EXP);
        $this->responses = [self::providerError()];

        self::assertFalse($this->entitlements()->has('remove_branding'));
    }

    public function testHasNeverThrows(): void
    {
        $this->clock->modify('@' . (self::RFA + 1));
        $this->responses = [new RuntimeException('boom')];

        self::assertTrue($this->entitlements()->has('remove_branding'));
        self::assertTrue($this->cache->hasItem('solidworx_licensing_backoff'));
    }

    public function testStatusReturnsLiveResponseAndPending(): void
    {
        $this->responses = [$this->license($this->token(['remove_branding']))];

        $status = $this->entitlements()->status();

        self::assertNotNull($status['response']);
        self::assertSame([], $status['pending']);
    }

    private function entitlements(): Entitlements
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = [
                'url' => $url,
                'timeout' => $options['timeout'],
            ];

            $response = array_shift($this->responses) ?? self::fail('Unexpected request to ' . $url);
            if ($response instanceof RuntimeException) {
                throw $response;
            }

            return $response;
        });

        $verifier = new TokenVerifier($this->tokens->publicKeys(), 'solidinvoice', 'install-1', $this->clock);
        $refresher = new LicenseRefresher(
            $this->store,
            new LicensingClient($http, 'https://licensing.test', 'solidinvoice', 'install-1'),
            $verifier,
            $this->clock,
            new RequestContext(host: 'invoices.acme.test'),
            'App',
            new NullLogger(),
        );

        return new Entitlements($this->store, $refresher, $verifier, $this->clock, $this->cache, new NullLogger());
    }

    /**
     * @param list<string> $entitlements
     */
    private function token(array $entitlements, int $iat = self::T): string
    {
        $ent = [];
        foreach ($entitlements as $name) {
            $ent[$name] = [
                'until' => null,
            ];
        }

        return $this->tokens->sign([
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => $ent,
            'iat' => $iat,
            'rfa' => $iat + 86400,
            'exp' => $iat + 604800,
        ]);
    }

    private function license(string $token): MockResponse
    {
        return new MockResponse(json_encode([
            'token' => $token,
            'entitlements' => [],
            'keys' => [[
                'key_prefix' => 'K',
                'status' => 'active',
            ]],
        ], JSON_THROW_ON_ERROR));
    }

    private static function providerError(): MockResponse
    {
        return new MockResponse('{"error":"provider_error"}', [
            'http_code' => 502,
        ]);
    }
}
