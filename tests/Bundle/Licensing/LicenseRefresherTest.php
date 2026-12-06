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
use SolidWorx\Platform\LicensingBundle\Client\Exception\InvalidRequest;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotFound;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\Scheduler\RefreshLicensesTask;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\LicensingBundle\SubjectResolver;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\RequestContext;
use function array_fill;
use function array_fill_keys;
use function array_map;
use function array_shift;
use function array_values;
use function dirname;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function range;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(LicenseRefresher::class)]
#[CoversClass(RefreshLicensesTask::class)]
final class LicenseRefresherTest extends TestCase
{
    private const int T = 1_800_000_000;

    private string $dir;

    private LicenseStore $store;

    private TokenFactory $tokens;

    /**
     * @var list<MockResponse|(callable(): MockResponse)>
     */
    private array $responses = [];

    /**
     * @var list<array{url: string, body: array<mixed>}>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('licensing_refresher_', true) . '/prod';
        $this->store = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new InMemoryStore()), $this->dir);
        $this->tokens = new TokenFactory();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->dir));
    }

    public function testVerifyWithoutKeysMakesNoRequest(): void
    {
        self::assertNull($this->refresher()->verify());
        self::assertSame([], $this->requests);
    }

    public function testVerifyDropsInvalidWrongAppRevokedKeys(): void
    {
        $this->seed(keys: ['K-ACTIVE', 'K-INVALID', 'K-WRONG', 'K-REVOKED', 'K-LIMIT', ' K-ACTIVE ']);
        $this->respond($this->license('T2', ['active', 'invalid', 'wrong_app', 'revoked', 'activation_limit']));

        $response = $this->refresher()->verify();

        self::assertNotNull($response);
        self::assertSame(['K-ACTIVE', 'K-INVALID', 'K-WRONG', 'K-REVOKED', 'K-LIMIT'], $this->requests[0]['body']['license_keys']);
        self::assertSame('App (invoices.acme.test)', $this->requests[0]['body']['name']);
        $this->store->reset();
        self::assertSame(['K-ACTIVE', 'K-LIMIT', ' K-ACTIVE '], $this->store->load()->keys);
        self::assertSame($this->tok('T2'), $this->store->load()->token);
    }

    public function testVerifyDoesNotWriteStaleResultWhenKeysChangedMeanwhile(): void
    {
        $this->seed(keys: ['K1']);
        $other = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new InMemoryStore()), $this->dir);
        $this->responses = [
            function () use ($other): MockResponse {
                // Another request removes the key while this verify is in flight.
                $other->update(static fn (LicenseState $s): LicenseState => $s->withKeys([])->withToken(null));

                return $this->license('T-STALE', ['invalid']);
            },
        ];

        self::assertNotNull($this->refresher()->verify());

        $this->store->reset();
        self::assertNull($this->store->load()->token);
        self::assertSame([], $this->store->load()->keys);
    }

    public function testRemoveKeyDoesNotThrowWhenTrailingVerifyFails(): void
    {
        $this->seed(keys: ['SI-AAAA-BBBB-CCCC-DDDD', 'SI-ZZZZ-BBBB-CCCC-DDDD'], token: 'T1');
        $this->respond(new MockResponse('', [
            'http_code' => 204,
        ]), new MockResponse('{"error":"invalid_request"}', [
            'http_code' => 400,
        ]));

        $this->refresher()->removeKey('SI-AAAA');

        $this->store->reset();
        self::assertSame(['SI-ZZZZ-BBBB-CCCC-DDDD'], $this->store->load()->keys);
    }

    public function testCronTaskDoesNotThrowWhenVerifyFails(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond(new MockResponse('{"error":"invalid_request"}', [
            'http_code' => 400,
        ]));

        (new RefreshLicensesTask($this->refresher(), new NullLogger()))();

        self::assertCount(1, $this->requests);
    }

    public function testVerifyProviderErrorKeepsToken(): void
    {
        $this->seed(keys: ['K1'], token: 'T1');
        $this->respond(new MockResponse('{"error":"provider_error"}', [
            'http_code' => 502,
        ]));

        self::assertNull($this->refresher()->verify());
        $this->store->reset();
        self::assertSame('T1', $this->store->load()->token);
        self::assertSame(['K1'], $this->store->load()->keys);
    }

    public function testVerifyKeepsStoredTokenWhenResponseTokenDoesNotVerify(): void
    {
        $this->seed(keys: ['K1', 'K-BAD'], token: 'T1');
        $this->respond($this->license('FORGED', ['active', 'invalid'], sign: false));

        self::assertNotNull($this->refresher()->verify());

        $this->store->reset();
        self::assertSame('T1', $this->store->load()->token);
        // The key statuses still apply.
        self::assertSame(['K1'], $this->store->load()->keys);
    }

    public function testVerifyClearsTheTokenWhenEveryKeyIsRejectedAndTheNewTokenDoesNotVerify(): void
    {
        $this->seed(keys: ['K1'], token: 'T1');
        $this->respond($this->license('FORGED', ['revoked'], sign: false));

        $this->refresher()->verify();

        $this->store->reset();
        self::assertSame([], $this->store->load()->keys);
        // Nothing is left to refresh it with, so the old token must not grant until it expires.
        self::assertNull($this->store->load()->token);
    }

    public function testClaimStoresKeysButNotAnUnverifiableToken(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(token: 'T1', pending: [$pending]);
        $this->respond($this->license('FORGED', ['active'], withKeys: ['K-NEW'], sign: false), self::providerError());

        self::assertNotNull($this->refresher()->claim($pending));

        $this->store->reset();
        self::assertSame(['K-NEW'], $this->store->load()->keys);
        self::assertSame('T1', $this->store->load()->token);
        self::assertSame([], $this->store->load()->pending);
    }

    public function testMalformedEntryNeitherDropsNorShiftsKeys(): void
    {
        $this->seed(keys: ['K1', 'K2', 'K3']);
        $this->respond(new MockResponse(json_encode([
            'token' => $this->tok('T2'),
            'entitlements' => [],
            'keys' => [[
                'key_prefix' => 'P0',
                'status' => 'active',
            ], [
                'status' => 'bogus',
            ], [
                'key_prefix' => 'P2',
                'status' => 'revoked',
            ]],
        ], JSON_THROW_ON_ERROR)));

        self::assertNotNull($this->refresher()->verify());

        $this->store->reset();
        self::assertSame(['K1', 'K2'], $this->store->load()->keys);
        self::assertSame($this->tok('T2'), $this->store->load()->token);
    }

    public function testAddKeyWithUnknownStatusIsNotStored(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond(new MockResponse(json_encode([
            'token' => $this->tok('T2'),
            'entitlements' => [],
            'keys' => [[
                'key_prefix' => 'P0',
                'status' => 'active',
            ], 'garbage'],
        ], JSON_THROW_ON_ERROR)));

        try {
            $this->refresher()->addKey('K-NEW');
            self::fail('Expected InvalidRequest');
        } catch (InvalidRequest) {
        }

        $this->store->reset();
        self::assertSame(['K1'], $this->store->load()->keys);
    }

    public function testVerifySendsAtMost100Keys(): void
    {
        $this->seed(keys: array_map(static fn (int $i): string => 'K' . $i, range(1, 102)));
        $this->respond($this->license('T2', array_fill(0, 100, 'active')));

        $this->refresher()->verify();

        $sent = $this->requests[0]['body']['license_keys'];
        self::assertIsArray($sent);
        self::assertCount(100, $sent);
    }

    public function testVerifyNameIsAppNameWithoutHost(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active']));

        $this->refresher(new RequestContext(host: ''))->verify();

        self::assertSame('App', $this->requests[0]['body']['name']);
    }

    public function testClaimStoresKeysAndTokenAndDropsPending(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $other = $this->pending('cs_2', self::T);
        $this->seed(keys: ['K1'], pending: [$pending, $other]);
        $this->respond($this->license('T2', ['active'], withKeys: ['K-NEW']), $this->license('T3', ['active', 'active']));

        self::assertNotNull($this->refresher()->claim($pending));

        $this->store->reset();
        self::assertSame(['K1', 'K-NEW'], $this->store->load()->keys);
        self::assertSame(['K1', 'K-NEW'], $this->requests[1]['body']['license_keys']);
        self::assertSame($this->tok('T3'), $this->store->load()->token);
        self::assertEquals([$other], $this->store->load()->pending);
    }

    public function testClaimKeepsTheOtherKeysGrantsThroughAFullVerify(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(keys: ['K-X'], token: $this->tok('T1', ['x']), pending: [$pending]);
        // The claim token covers only the purchased key; the verify that follows covers every stored key.
        $this->respond(
            $this->license('T2', ['active'], withKeys: ['K-Y'], ent: ['y']),
            $this->license('T3', ['active', 'active'], ent: ['x', 'y']),
        );

        self::assertNotNull($this->refresher()->claim($pending));

        $this->store->reset();
        self::assertSame(['K-X', 'K-Y'], $this->requests[1]['body']['license_keys']);
        self::assertSame([
            'x' => true,
            'y' => true,
        ], $this->grants());
    }

    public function testClaimKeepsTheStoredTokenWhenTheFullVerifyFails(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(keys: ['K-X'], token: $this->tok('T1', ['x']), pending: [$pending]);
        $this->respond($this->license('T2', ['active'], withKeys: ['K-Y'], ent: ['y']), self::providerError());

        self::assertNotNull($this->refresher()->claim($pending));

        $this->store->reset();
        self::assertSame(['K-X', 'K-Y'], $this->store->load()->keys);
        // Y arrives with the next scheduled verify; X must not be lost meanwhile.
        self::assertSame([
            'x' => true,
            'y' => false,
        ], $this->grants());
    }

    public function testClaimStoresTheClaimTokenWhenNoneIsStoredAndTheFullVerifyFails(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(pending: [$pending]);
        $this->respond($this->license('T2', ['active'], withKeys: ['K-Y'], ent: ['y']), new MockResponse('{"error":"invalid_request"}', [
            'http_code' => 400,
        ]));

        self::assertNotNull($this->refresher()->claim($pending));

        $this->store->reset();
        self::assertSame($this->tok('T2', ['y']), $this->store->load()->token);
    }

    public function testClaimNotFoundDropsPending(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(pending: [$pending]);
        $this->respond(new MockResponse('{"error":"not_found"}', [
            'http_code' => 404,
        ]));

        self::assertNull($this->refresher()->claim($pending));
        $this->store->reset();
        self::assertSame([], $this->store->load()->pending);
    }

    public function testClaimNotPaidOlderThan7DaysDropped(): void
    {
        $old = $this->pending('cs_old', self::T - 7 * 86400 - 1);
        $recent = $this->pending('cs_new', self::T - 86400);
        $this->seed(pending: [$old, $recent]);
        $this->respond(self::notPaid(), self::notPaid());

        self::assertNull($this->refresher()->claim($old));
        self::assertNull($this->refresher()->claim($recent));

        $this->store->reset();
        self::assertEquals([$recent], $this->store->load()->pending);
    }

    public function testClaimNotReadyKeepsPending(): void
    {
        $pending = $this->pending('cs_1', self::T - 30 * 86400);
        $this->seed(pending: [$pending]);
        $this->respond(new MockResponse('{"error":"not_ready"}', [
            'http_code' => 409,
        ]));

        self::assertNull($this->refresher()->claim($pending));
        $this->store->reset();
        self::assertEquals([$pending], $this->store->load()->pending);
    }

    public function testAddKeyInvalidNotStored(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active', 'invalid']));

        try {
            $this->refresher()->addKey(' K-BAD ');
            self::fail('Expected InvalidRequest');
        } catch (InvalidRequest) {
        }

        self::assertSame(['K1', 'K-BAD'], $this->requests[0]['body']['license_keys']);
        $this->store->reset();
        self::assertSame(['K1'], $this->store->load()->keys);
    }

    public function testAddKeyActivationLimitStored(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active', 'activation_limit']));

        $this->refresher()->addKey('K-NEW');

        $this->store->reset();
        self::assertSame(['K1', 'K-NEW'], $this->store->load()->keys);
        self::assertSame($this->tok('T2'), $this->store->load()->token);
    }

    public function testHasRoomForKey(): void
    {
        $this->seed(keys: array_map(static fn (int $i): string => 'K' . $i, range(1, 99)));
        self::assertTrue($this->refresher()->hasRoomForKey());

        $this->seed(keys: array_map(static fn (int $i): string => 'K' . $i, range(1, 100)));
        self::assertFalse($this->refresher()->hasRoomForKey());
    }

    public function testAddKeySendsCurrentSubject(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active', 'active']));

        $this->refresher(subjects: self::subject('A'))->addKey('K-NEW');

        self::assertSame('A', $this->requests[0]['body']['subject']);
    }

    public function testScheduledVerifySendsNoSubject(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active']));

        $this->refresher(subjects: self::subject('A'))->verify();

        self::assertArrayNotHasKey('subject', $this->requests[0]['body']);
    }

    public function testAddKeyKeepsRetryLaterKey(): void
    {
        $this->seed(keys: ['K1']);
        $this->respond($this->license('T2', ['active', 'retry_later']));

        $this->refresher()->addKey('K-NEW');

        $this->store->reset();
        self::assertSame(['K1', 'K-NEW'], $this->store->load()->keys);
    }

    public function testScheduledVerifyKeepsRetryLaterKey(): void
    {
        $this->seed(keys: ['K1', 'K2']);
        $this->respond($this->license('T2', ['active', 'retry_later']));

        $this->refresher()->verify();

        $this->store->reset();
        self::assertSame(['K1', 'K2'], $this->store->load()->keys);
    }

    public function testAddKeyRefusedAtHundred(): void
    {
        $this->seed(keys: array_map(static fn (int $i): string => 'K' . $i, range(1, 100)));

        $this->expectException(InvalidRequest::class);

        try {
            $this->refresher()->addKey('K-NEW');
        } finally {
            self::assertSame([], $this->requests);
        }
    }

    public function testRemoveKeyDeactivatesAndRemoves(): void
    {
        // key_prefix = first min(8, len/3) chars: 'SI-AAAA-BBBB-CCCC-DDDD' (22) → 7 → 'SI-AAAA'
        $this->seed(keys: ['SI-AAAA-BBBB-CCCC-DDDD', 'SI-ZZZZ-BBBB-CCCC-DDDD'], token: 'T1');
        $this->respond(new MockResponse('', [
            'http_code' => 204,
        ]), $this->license('T2', ['active']));

        $this->refresher()->removeKey('SI-AAAA');

        self::assertStringEndsWith('/v1/licenses/deactivate', $this->requests[0]['url']);
        self::assertSame('SI-AAAA-BBBB-CCCC-DDDD', $this->requests[0]['body']['license_key']);
        self::assertSame(['SI-ZZZZ-BBBB-CCCC-DDDD'], $this->requests[1]['body']['license_keys']);
        $this->store->reset();
        self::assertSame(['SI-ZZZZ-BBBB-CCCC-DDDD'], $this->store->load()->keys);
        self::assertSame($this->tok('T2'), $this->store->load()->token);
    }

    public function testRemoveKeyAlreadyDeactivatedStillRemovesAndClearsLastToken(): void
    {
        $this->seed(keys: ['SI-AAAA-BBBB-CCCC-DDDD'], token: 'T1');
        $this->respond(new MockResponse('{"error":"not_found"}', [
            'http_code' => 404,
        ]));

        $this->refresher()->removeKey('SI-AAAA');

        $this->store->reset();
        self::assertSame([], $this->store->load()->keys);
        self::assertNull($this->store->load()->token);
    }

    public function testRemoveKeyUnknownPrefix(): void
    {
        $this->seed(keys: ['SI-AAAA-BBBB-CCCC-DDDD']);

        $this->expectException(NotFound::class);

        $this->refresher()->removeKey('SI-NOPE');
    }

    public function testCronTaskClaimsPendingThenVerifies(): void
    {
        $pending = $this->pending('cs_1', self::T);
        $this->seed(pending: [$pending]);
        // claim() verifies every stored key itself, then the task verifies again.
        $this->respond($this->license('T2', ['active'], withKeys: ['K-NEW']), $this->license('T3', ['active']), $this->license('T4', ['active']));

        (new RefreshLicensesTask($this->refresher(), new NullLogger()))();

        self::assertStringEndsWith('/v1/checkouts/cs_1/claim', $this->requests[0]['url']);
        self::assertStringEndsWith('/v1/licenses/verify', $this->requests[1]['url']);
        self::assertStringEndsWith('/v1/licenses/verify', $this->requests[2]['url']);
        $this->store->reset();
        self::assertSame($this->tok('T4'), $this->store->load()->token);
        self::assertSame([], $this->store->load()->pending);
    }

    private static function subject(?string $subject): SubjectResolver
    {
        return new class($subject) implements SubjectResolver {
            public function __construct(
                private readonly ?string $subject
            ) {
            }

            public function current(): ?string
            {
                return $this->subject;
            }
        };
    }

    private function refresher(?RequestContext $context = null, ?SubjectResolver $subjects = null): LicenseRefresher
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '[]', true, flags: JSON_THROW_ON_ERROR);
            $this->requests[] = [
                'url' => $url,
                'body' => is_array($body) ? $body : [],
            ];

            $response = array_shift($this->responses) ?? self::fail('Unexpected request to ' . $url);

            return $response instanceof MockResponse ? $response : $response();
        });

        return new LicenseRefresher(
            $this->store,
            new LicensingClient($http, 'https://licensing.test', 'solidinvoice', 'install-1'),
            new TokenVerifier($this->tokens->publicKeys(), 'solidinvoice', 'install-1', new MockClock('@' . self::T)),
            new MockClock('@' . self::T),
            $context ?? new RequestContext(host: 'invoices.acme.test'),
            'App',
            new NullLogger(),
            $subjects,
        );
    }

    private function respond(MockResponse ...$responses): void
    {
        $this->responses = array_values($responses);
    }

    /**
     * @param list<string>          $keys
     * @param list<PendingPurchase> $pending
     */
    private function seed(array $keys = [], ?string $token = null, array $pending = []): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => new LicenseState($keys, $token, $pending));
    }

    private function pending(string $sessionId, int $createdAt): PendingPurchase
    {
        return new PendingPurchase($sessionId, 'secret', 'remove_branding', $createdAt);
    }

    /**
     * @return array{x: bool, y: bool} whether the stored token grants each
     */
    private function grants(): array
    {
        $claims = new TokenVerifier($this->tokens->publicKeys(), 'solidinvoice', 'install-1', new MockClock('@' . self::T))->verify((string) $this->store->load()->token);

        return [
            'x' => $claims?->grants('x', self::T) ?? false,
            'y' => $claims?->grants('y', self::T) ?? false,
        ];
    }

    private static function providerError(): MockResponse
    {
        return new MockResponse('{"error":"provider_error"}', [
            'http_code' => 502,
        ]);
    }

    private static function notPaid(): MockResponse
    {
        return new MockResponse('{"error":"not_paid"}', [
            'http_code' => 409,
        ]);
    }

    /**
     * @param list<string> $statuses
     * @param list<string> $withKeys plaintext keys, as claim returns them
     * @param list<string> $ent      entitlements the signed token grants
     */
    private function license(string $token, array $statuses, array $withKeys = [], bool $sign = true, array $ent = []): MockResponse
    {
        $keys = [];
        foreach ($statuses as $i => $status) {
            $keys[] = [
                'key' => $withKeys[$i] ?? null,
                'key_prefix' => 'P' . $i,
                'status' => $status,
            ];
        }

        return new MockResponse(json_encode([
            'token' => $sign ? $this->tok($token, $ent) : $token,
            'entitlements' => [],
            'keys' => $keys,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * A token that verifies, told apart by its label (Ed25519 signatures are deterministic).
     */
    /**
     * @param list<string> $ent
     */
    private function tok(string $label, array $ent = []): string
    {
        return $this->tokens->sign([
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => array_fill_keys($ent, [
                'until' => null,
            ]),
            'iat' => self::T,
            'rfa' => self::T + 86400,
            'exp' => self::T + 604800,
            'label' => $label,
        ]);
    }
}
