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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\Client;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionParameter;
use SensitiveParameter;
use SolidWorx\Platform\LicensingBundle\Client\CheckoutSession;
use SolidWorx\Platform\LicensingBundle\Client\Exception\InvalidRequest;
use SolidWorx\Platform\LicensingBundle\Client\Exception\LicensingException;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotFound;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotPaid;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotReady;
use SolidWorx\Platform\LicensingBundle\Client\Exception\ProviderError;
use SolidWorx\Platform\LicensingBundle\Client\KeyStatus;
use SolidWorx\Platform\LicensingBundle\Client\LicenseResponse;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Client\ProductOffer;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function array_filter;
use function array_map;
use function json_decode;
use function json_encode;
use function sprintf;

#[CoversClass(LicensingClient::class)]
#[CoversClass(CheckoutSession::class)]
#[CoversClass(KeyStatus::class)]
#[CoversClass(LicenseResponse::class)]
final class LicensingClientTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, body: array<mixed>, timeout: mixed, max_duration: mixed, max_redirects: mixed, verify_peer: mixed, verify_host: mixed}>
     */
    private array $requests = [];

    public function testStartCheckoutSendsContract(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'session_id' => 'S1',
            'claim_secret' => 'C1',
            'checkout_url' => 'https://pay.test/x',
        ]), [
            'http_code' => 201,
        ]));

        $session = $client->startCheckout('remove_branding', 'pdt_yearly', 'a@b.test', 'https://app.test/return');

        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://licensing.test/v1/checkouts', $this->requests[0]['url']);
        self::assertSame([
            'app_id' => 'app',
            'install_id' => 'inst',
            'entitlement' => 'remove_branding',
            'product' => 'pdt_yearly',
            'email' => 'a@b.test',
            'return_url' => 'https://app.test/return',
        ], $this->requests[0]['body']);
        self::assertSame('S1', $session->sessionId);
        self::assertSame('C1', $session->claimSecret);
        self::assertSame('https://pay.test/x', $session->checkoutUrl);
    }

    public function testClaimMapsKeys(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'token' => 'tok',
            'entitlements' => ['remove_branding'],
            'keys' => [[
                'key' => 'SI-FULL',
                'key_prefix' => 'SI-FULL',
                'entitlement' => 'remove_branding',
                'status' => 'active',
            ]],
        ])));

        $response = $client->claim('S1', 'C1');

        self::assertSame('https://licensing.test/v1/checkouts/S1/claim', $this->requests[0]['url']);
        self::assertSame([
            'claim_secret' => 'C1',
            'install_id' => 'inst',
        ], $this->requests[0]['body']);
        self::assertSame('tok', $response->token);
        self::assertSame(['remove_branding'], $response->entitlements);
        self::assertSame('SI-FULL', $response->keys[0]->key);
        self::assertSame('active', $response->keys[0]->status);
    }

    public function testVerifySendsNameOnlyWhenGivenAndOmitsKey(): void
    {
        $body = self::json([
            'token' => 't',
            'entitlements' => [],
            'keys' => [[
                'key_prefix' => 'BAD-',
                'status' => 'invalid',
            ]],
        ]);
        $client = $this->client(new MockResponse($body), new MockResponse($body));

        $response = $client->verify(['K1'], null);
        $client->verify(['K1'], 'My App');

        self::assertSame([
            'app_id' => 'app',
            'install_id' => 'inst',
            'license_keys' => ['K1'],
        ], $this->requests[0]['body']);
        self::assertSame('My App', $this->requests[1]['body']['name']);
        self::assertNull($response->keys[0]->key);
        self::assertNull($response->keys[0]->entitlement);
    }

    public function testSubjectIsSentOnlyWhenNonEmpty(): void
    {
        $verify = self::json([
            'token' => 't',
            'entitlements' => [],
            'keys' => [],
        ]);
        $checkout = self::json([
            'session_id' => 'S',
            'claim_secret' => 'C',
            'checkout_url' => 'https://pay.test/x',
        ]);
        $client = $this->client(new MockResponse($checkout), new MockResponse($checkout), new MockResponse($checkout), new MockResponse($verify), new MockResponse($verify), new MockResponse($verify));

        $client->startCheckout('e', null, null, 'https://app.test/r', 'tpl-1');
        $client->startCheckout('e', null, null, 'https://app.test/r', '');
        $client->startCheckout('e', null, null, 'https://app.test/r');
        $client->verify(['K1'], null, subject: 'tpl-1');
        $client->verify(['K1'], null, subject: '');
        $client->verify(['K1'], null);

        self::assertSame('tpl-1', $this->requests[0]['body']['subject']);
        self::assertArrayNotHasKey('subject', $this->requests[1]['body']);
        self::assertArrayNotHasKey('subject', $this->requests[2]['body']);
        self::assertSame('tpl-1', $this->requests[3]['body']['subject']);
        self::assertArrayNotHasKey('subject', $this->requests[4]['body']);
        self::assertArrayNotHasKey('subject', $this->requests[5]['body']);
    }

    public function testKeySubjectIsParsedWhenPresent(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'token' => 't',
            'entitlements' => [],
            'keys' => [
                [
                    'key_prefix' => 'A-',
                    'status' => 'active',
                    'entitlement' => 'e',
                    'subject' => 'A',
                ],
                [
                    'key_prefix' => 'B-',
                    'status' => 'active',
                    'entitlement' => 'e',
                ],
            ],
        ])));

        $response = $client->verify(['K1', 'K2'], null);

        self::assertSame('A', $response->keys[0]->subject);
        self::assertNull($response->keys[1]->subject);
    }

    public function testVerifyPassesTimeout(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'token' => 't',
            'entitlements' => [],
            'keys' => [],
        ])));

        $client->verify(['K1'], null, 3.0);

        self::assertSame(3.0, $this->requests[0]['timeout']);
        self::assertSame(3.0, $this->requests[0]['max_duration']);
    }

    public function testDefaultHardCapAndNoRedirects(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'url' => 'https://p.test',
        ])));

        $client->portalUrl('K1');

        self::assertSame(5.0, $this->requests[0]['max_duration']);
        self::assertSame(0, $this->requests[0]['max_redirects']);
        self::assertTrue($this->requests[0]['verify_peer']);
        self::assertTrue($this->requests[0]['verify_host']);
    }

    public function testProductsParsesTheListAndSkipsMalformedEntries(): void
    {
        $client = $this->client(new MockResponse(self::json([
            'products' => [
                [
                    'product' => 'pdt_yearly',
                    'entitlement' => 'remove_branding',
                    'name' => 'Yearly',
                    'price' => 4000,
                    'regular_price' => 5000,
                    'currency' => 'USD',
                    'interval' => 'year',
                    'interval_count' => 1,
                ],
                [
                    'product' => 'pdt_once',
                    'entitlement' => 'templates',
                    'price' => 1999,
                    'currency' => 'EUR',
                ],
                [
                    'product' => 'pdt_bad_price',
                    'entitlement' => 'x',
                    'price' => '19.99',
                    'currency' => 'USD',
                ],
                [
                    'product' => 'pdt_bad_currency',
                    'entitlement' => 'x',
                    'price' => 100,
                    'currency' => 'usd',
                ],
                'not an object',
            ],
        ])));

        $offers = $client->products();

        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://licensing.test/v1/apps/app/products', $this->requests[0]['url']);
        self::assertEquals([
            new ProductOffer('pdt_yearly', 'remove_branding', 'Yearly', 4000, 5000, 'USD', 'year', 1),
            new ProductOffer('pdt_once', 'templates', '', 1999, null, 'EUR', null, 1),
        ], $offers);
    }

    public function testProductsWithoutAListIsProviderError(): void
    {
        $this->expectException(ProviderError::class);

        $this->client(new MockResponse(self::json([
            'items' => [],
        ])))->products();
    }

    public function testInvalidUtf8IsInvalidRequest(): void
    {
        $this->expectException(InvalidRequest::class);

        $this->client()->startCheckout('e', null, "bad\xB1@x.test", 'https://app.test/r');
    }

    public function testLazyResponseFailureIsProviderError(): void
    {
        $this->expectException(ProviderError::class);

        $this->client(new MockResponse('', [
            'error' => 'timeout',
        ]))->claim('S1', 'C1');
    }

    public function testDeactivateAndPortal(): void
    {
        $client = $this->client(new MockResponse('', [
            'http_code' => 204,
        ]), new MockResponse(self::json([
            'url' => 'https://portal.test/p',
        ])));

        $client->deactivate('K1');
        $url = $client->portalUrl('K1');

        self::assertSame('https://licensing.test/v1/licenses/deactivate', $this->requests[0]['url']);
        self::assertSame([
            'license_key' => 'K1',
            'install_id' => 'inst',
        ], $this->requests[0]['body']);
        self::assertSame('https://licensing.test/v1/licenses/portal', $this->requests[1]['url']);
        self::assertSame('https://portal.test/p', $url);
    }

    /**
     * @param class-string<LicensingException> $expected
     */
    #[DataProvider('errors')]
    public function testErrorMapping(int $status, ?string $error, string $expected): void
    {
        $client = $this->client(new MockResponse($error === null ? 'slow down' : self::json([
            'error' => $error,
        ]), [
            'http_code' => $status,
        ]));

        $this->expectException($expected);

        $client->claim('S1', 'C1');
    }

    /**
     * @return iterable<string, array{int, ?string, class-string<LicensingException>}>
     */
    public static function errors(): iterable
    {
        yield '404' => [404, 'not_found', NotFound::class];
        yield '404 html (misrouted)' => [404, null, ProviderError::class];
        yield '404 other code' => [404, 'unknown_app', ProviderError::class];
        yield 'not_paid' => [409, 'not_paid', NotPaid::class];
        yield 'not_ready' => [409, 'not_ready', NotReady::class];
        yield '502' => [502, 'provider_error', ProviderError::class];
        yield '503' => [503, 'entitlement_not_on_sale', ProviderError::class];
        yield '429' => [429, null, ProviderError::class];
        yield '400' => [400, 'invalid_request', InvalidRequest::class];
        yield 'unknown 4xx' => [403, 'nope', InvalidRequest::class];
        yield 'unknown 409' => [409, 'other', InvalidRequest::class];
    }

    public function testTransportErrorIsProviderError(): void
    {
        $client = new LicensingClient(new MockHttpClient(static fn () => throw new TransportException('boom')), 'https://licensing.test', 'app', 'inst');

        $this->expectException(ProviderError::class);

        $client->claim('S1', 'C1');
    }

    public function testInvalidJsonAndMissingFieldsAreProviderError(): void
    {
        foreach ([
            new MockResponse('<html>'), new MockResponse(self::json([
                'entitlements' => [],
            ]))] as $response) {
            $thrown = false;

            try {
                $this->client($response)->verify(['K1'], null);
            } catch (ProviderError) {
                $thrown = true;
            }

            self::assertTrue($thrown);
        }
    }

    public function testMalformedKeyEntryKeepsItsPositionAsAPlaceholder(): void
    {
        $response = $this->client(new MockResponse(self::json([
            'token' => 't',
            'entitlements' => [],
            'keys' => [
                'not-an-object',
                [
                    'status' => 'active',
                ],
                [
                    'key' => 'SI-PAID',
                    'key_prefix' => '',
                    'status' => '',
                ],
                [
                    'key_prefix' => 'GOOD',
                    'status' => 'active',
                ],
            ],
        ])))->verify(['K1', 'K2', 'K3', 'K4'], null);

        self::assertSame('t', $response->token);
        self::assertCount(4, $response->keys);
        self::assertSame(['unknown', 'active', 'unknown', 'active'], array_map(static fn (KeyStatus $k): string => $k->status, $response->keys));
        self::assertSame(['', '', '', 'GOOD'], array_map(static fn (KeyStatus $k): string => $k->keyPrefix, $response->keys));
        self::assertNull($response->keys[1]->entitlement);
        // A plaintext key from claim is kept even when the rest of its entry is malformed.
        self::assertSame('SI-PAID', $response->keys[2]->key);
    }

    /**
     * Secrets must not appear in stack traces (logged exceptions, error pages).
     */
    public function testSecretParametersAreSensitive(): void
    {
        foreach ([['claim', 'claimSecret'], ['verify', 'keys'], ['deactivate', 'key'], ['portalUrl', 'key'], ['post', 'body']] as [$method, $parameter]) {
            $sensitive = array_filter(
                new ReflectionMethod(LicensingClient::class, $method)->getParameters(),
                static fn (ReflectionParameter $p): bool => $p->getName() === $parameter && $p->getAttributes(SensitiveParameter::class) !== [],
            );

            self::assertCount(1, $sensitive, sprintf('%s($%s)', $method, $parameter));
        }
    }

    public function testExceptionMessageHasNoKey(): void
    {
        $client = $this->client(new MockResponse('{"error":"x","echo":"SI-SECRET"}', [
            'http_code' => 500,
        ]));

        try {
            $client->verify(['SI-SECRET'], null);
            self::fail('expected exception');
        } catch (LicensingException $e) {
            self::assertStringNotContainsString('SI-SECRET', $e->getMessage());
            self::assertStringContainsString('500', $e->getMessage());
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<mixed>
     */
    private static function decodeBody(mixed $body): array
    {
        self::assertIsString($body);
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function client(MockResponse ...$responses): LicensingClient
    {
        $this->requests = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses) {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'body' => $method === 'GET' ? [] : self::decodeBody($options['body']),
                'timeout' => $options['timeout'],
                'max_duration' => $options['max_duration'],
                'max_redirects' => $options['max_redirects'],
                'verify_peer' => $options['verify_peer'],
                'verify_host' => $options['verify_host'],
            ];

            return array_shift($responses);
        });

        return new LicensingClient($http, 'https://licensing.test', 'app', 'inst');
    }
}
