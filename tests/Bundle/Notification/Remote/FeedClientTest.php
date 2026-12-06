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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Remote;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\FeedException;
use SolidWorx\Platform\NotificationBundle\Remote\FeedResponse;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotification;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function date_default_timezone_get;
use function json_decode;
use function str_repeat;

#[CoversClass(FeedClient::class)]
final class FeedClientTest extends TestCase
{
    private const string TENANT = '01JD0000000000000000000000';

    private TokenFactory $tokens;

    /**
     * @var array{method: string, url: string, options: array<mixed>}
     */
    private array $captured = [
        'method' => '',
        'url' => '',
        'options' => [],
    ];

    protected function setUp(): void
    {
        $this->tokens = new TokenFactory();
    }

    public function testHappyPath(): void
    {
        $client = $this->client($this->token([
            'notifications' => [
                $this->entry([
                    'id' => 'a',
                    'kind' => 'upgrade',
                    'expires_at' => 1765000500,
                ]),
                $this->entry([
                    'id' => 'b',
                    'tenant_id' => self::TENANT,
                    'level' => 'urgent',
                ]),
            ],
            'revoked' => ['old', 5, 'older'],
        ]));

        $response = $client->fetch([
            'app_version' => '1.0',
        ], [[
            'tenant_id' => self::TENANT,
            'facts' => [
                'country' => 'ZA',
            ],
        ]]);

        $this->assertSame(1765000000, $response->issuedAt);
        $this->assertSame(['old', 'older'], $response->revoked);
        $this->assertCount(2, $response->notifications);
        [$a, $b] = $response->notifications;
        $this->assertSame(Level::Notice, $a->level);
        $this->assertSame('upgrade', $a->kind);
        $this->assertNull($a->tenantId);
        $this->assertSame(1764900000, $a->publishedAt->getTimestamp());
        $this->assertSame(1765000500, $a->expiresAt?->getTimestamp());
        $this->assertSame(date_default_timezone_get(), $a->publishedAt->getTimezone()->getName());
        $this->assertEquals(Ulid::fromString(self::TENANT), $b->tenantId);
        $this->assertSame(Level::Urgent, $b->level);

        $this->assertSame('POST', $this->captured['method']);
        $this->assertSame('https://feed.test/v1/feed', $this->captured['url']);
        $this->assertSame(0, $this->captured['options']['max_redirects']);
        $this->assertEqualsWithDelta(5.0, $this->captured['options']['max_duration'], PHP_FLOAT_EPSILON);
        $this->assertTrue($this->captured['options']['verify_peer']);
        $this->assertTrue($this->captured['options']['verify_host']);
        $this->assertSame([
            'app_id' => 'app',
            'install_id' => 'inst',
            'facts' => [
                'app_version' => '1.0',
            ],
            'tenants' => [[
                'tenant_id' => self::TENANT,
                'facts' => [
                    'country' => 'ZA',
                ],
            ]],
        ], json_decode($this->body(), associative: true));
    }

    public function testNoTenantsKeyWithoutTenants(): void
    {
        $this->client($this->token([]))->fetch([], []);

        $this->assertArrayNotHasKey('tenants', (array) json_decode($this->body(), associative: true));
    }

    public function testEmptyFactsEncodeAsObjects(): void
    {
        $this->client($this->token([]))->fetch([], []);

        $this->assertStringContainsString('"facts":{}', $this->body());
    }

    public function testBadSignatureThrows(): void
    {
        $this->expectException(FeedException::class);
        $this->client(new TokenFactory()->sign($this->payload([]), 'test'))->fetch([], []);
    }

    public function testWrongInstallThrows(): void
    {
        $this->expectException(FeedException::class);
        $this->client($this->token([
            'ins' => 'other',
        ]))->fetch([], []);
    }

    public function testWrongAppThrows(): void
    {
        $this->expectException(FeedException::class);
        $this->client($this->token([
            'app' => 'other',
        ]))->fetch([], []);
    }

    public function testMissingIatThrows(): void
    {
        $this->expectException(FeedException::class);
        $this->client($this->token([
            'iat' => '1765000000',
        ]))->fetch([], []);
    }

    public function testNon200Throws(): void
    {
        $this->expectException(FeedException::class);
        $this->client($this->token([]), 503)->fetch([], []);
    }

    public function testTransportErrorThrows(): void
    {
        $client = new FeedClient(
            new MockHttpClient(static fn (): MockResponse => new MockResponse('', [
                'error' => 'boom',
            ])),
            new SignedPayloadVerifier($this->tokens->publicKeys()),
            'https://feed.test',
            'app',
            'inst',
        );

        $this->expectException(FeedException::class);
        $client->fetch([], []);
    }

    public function testOversizedContentLengthHeaderThrows(): void
    {
        $http = new MockHttpClient(new MockResponse(str_repeat('a', 1048577), [
            'response_headers' => ['content-length: 1048577'],
        ]));
        $client = new FeedClient($http, new SignedPayloadVerifier($this->tokens->publicKeys()), 'https://feed.test', 'app', 'inst');

        $this->assertTooLarge(static fn (): FeedResponse => $client->fetch([], []));
    }

    public function testOversizedValidTokenThrows(): void
    {
        $token = $this->token([
            'padding' => str_repeat('a', 1048577),
        ]);

        $this->assertTooLarge(fn (): FeedResponse => $this->client($token)->fetch([], []));
    }

    public function testKindLongerThan64BecomesNullButEntryKept(): void
    {
        $response = $this->client($this->token([
            'notifications' => [
                $this->entry([
                    'kind' => str_repeat('k', 65),
                ]), $this->entry([
                    'id' => 'b',
                    'kind' => str_repeat('k', 64),
                ])],
        ]))->fetch([], []);

        $this->assertCount(2, $response->notifications);
        $this->assertNull($response->notifications[0]->kind);
        $this->assertSame(str_repeat('k', 64), $response->notifications[1]->kind);
    }

    public function testNulBytesBlankTitleAndOutOfRangeTimestampsSkipped(): void
    {
        $response = $this->client($this->token([
            'notifications' => [
                $this->entry([
                    'id' => "a\0b",
                ]),
                $this->entry([
                    'id' => 't',
                    'title' => "T\0",
                ]),
                $this->entry([
                    'id' => 'b',
                    'body' => "B\0",
                ]),
                $this->entry([
                    'id' => 'blank',
                    'title' => "  \n",
                ]),
                $this->entry([
                    'id' => 'neg',
                    'published_at' => -1,
                ]),
                $this->entry([
                    'id' => 'far',
                    'published_at' => 4102444801,
                ]),
                $this->entry([
                    'id' => 'far-exp',
                    'expires_at' => 9999999999999,
                ]),
                $this->entry([
                    'id' => 'neg-exp',
                    'expires_at' => -5,
                ]),
                $this->entry([
                    'id' => 'edge',
                    'published_at' => 0,
                    'expires_at' => 4102444800,
                ]),
            ],
        ]))->fetch([], []);

        $this->assertSame(['edge'], array_map(static fn (RemoteNotification $n): string => $n->id, $response->notifications));
    }

    public function testMalformedEntrySkippedOthersKept(): void
    {
        $response = $this->client($this->token([
            'notifications' => [
                $this->entry([
                    'id' => 'ok',
                ]),
                'not-an-array',
                $this->entry([
                    'id' => 'no-title',
                    'title' => 5,
                ]),
                $this->entry([
                    'id' => 'long-title',
                    'title' => str_repeat('a', 121),
                ]),
                $this->entry([
                    'id' => 'long-body',
                    'body' => str_repeat('a', 4097),
                ]),
                $this->entry([
                    'id' => 'bad-tenant',
                    'tenant_id' => 'nope',
                ]),
                $this->entry([
                    'id' => 'int-tenant',
                    'tenant_id' => 5,
                ]),
                $this->entry([
                    'id' => 'bad-time',
                    'published_at' => '1',
                ]),
                $this->entry([
                    'id' => 'bad-expiry',
                    'expires_at' => 'x',
                ]),
                $this->entry([
                    'id' => '',
                ]),
                $this->entry([
                    'id' => str_repeat('a', 256),
                ]),
                $this->entry([
                    'id' => 7,
                ]),
                $this->entry([
                    'id' => 'odd-kind',
                    'kind' => ['x'],
                ]),
            ],
        ]))->fetch([], []);

        $this->assertSame(['ok', 'odd-kind'], array_map(static fn (RemoteNotification $n): string => $n->id, $response->notifications));
        $this->assertNull($response->notifications[1]->kind);
    }

    public function testUnknownLevelSkipped(): void
    {
        $response = $this->client($this->token([
            'notifications' => [
                $this->entry([
                    'id' => 'a',
                    'level' => 'shouting',
                ]),
                $this->entry([
                    'id' => 'b',
                    'audience' => 'admins',
                ]),
                $this->entry([
                    'id' => 'c',
                ]),
            ],
        ]))->fetch([], []);

        $this->assertCount(1, $response->notifications);
        $this->assertSame('c', $response->notifications[0]->id);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function token(array $override): string
    {
        return $this->tokens->sign($this->payload($override), 'test');
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function payload(array $override): array
    {
        return $override + [
            'app' => 'app',
            'ins' => 'inst',
            'iat' => 1765000000,
            'notifications' => [],
            'revoked' => [],
        ];
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function entry(array $override): array
    {
        return $override + [
            'id' => 'n1',
            'level' => 'notice',
            'audience' => 'all',
            'tenant_id' => null,
            'kind' => null,
            'title' => 'Title',
            'body' => 'Body',
            'published_at' => 1764900000,
            'expires_at' => null,
        ];
    }

    /**
     * @param callable(): FeedResponse $fetch
     */
    private function assertTooLarge(callable $fetch): void
    {
        try {
            $fetch();
            self::fail('Expected a FeedException.');
        } catch (FeedException $feedException) {
            $this->assertStringContainsString('too large', $feedException->getMessage());
        }
    }

    private function body(): string
    {
        $body = $this->captured['options']['body'];
        $this->assertIsString($body);

        return $body;
    }

    private function client(string $body, int $status = 200): FeedClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($body, $status): MockResponse {
            $this->captured = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            return new MockResponse("  {$body}\n", [
                'http_code' => $status,
            ]);
        });

        return new FeedClient($http, new SignedPayloadVerifier($this->tokens->publicKeys()), 'https://feed.test/', 'app', 'inst');
    }
}
