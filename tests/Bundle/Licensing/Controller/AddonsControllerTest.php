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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\Controller;

use const JSON_THROW_ON_ERROR;
use Nelmio\SecurityBundle\ExternalRedirect\ExternalRedirectResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Controller\AddonsController;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\LicensingBundle\SubjectResolver;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse as FlashRedirectResponse;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use Symfony\Bridge\Twig\Extension\CsrfExtension;
use Symfony\Bridge\Twig\Extension\CsrfRuntime;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use function array_column;
use function array_map;
use function array_shift;
use function array_values;
use function dirname;
use function is_string;
use function json_decode;
use function json_encode;
use function preg_match;
use function range;
use function str_ends_with;
use function str_repeat;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(AddonsController::class)]
final class AddonsControllerTest extends TestCase
{
    private const int T = 1_800_000_000;

    private const string KEY = 'SI-7Q2M-ABCD-EFGH-SECRET'; // gitleaks:allow

    private const string PREFIX = 'SI-7Q2M-';

    private string $dir;

    private LicenseStore $store;

    private TokenFactory $tokens;

    private MockClock $clock;

    /**
     * @var list<MockResponse>
     */
    private array $responses = [];

    /**
     * @var list<array{url: string, body: array<string, mixed>}>
     */
    private array $requests = [];

    /**
     * Answers `GET /v1/apps/{app}/products`, outside $responses so other tests' request order is unchanged.
     */
    private ?MockResponse $products = null;

    private int $productRequests = 0;

    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('licensing_addons_', true) . '/prod';
        $this->store = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new InMemoryStore()), $this->dir);
        $this->tokens = new TokenFactory();
        $this->clock = new MockClock('@' . self::T);
        $this->cache = new ArrayAdapter();
        $this->products = self::json([
            'products' => [
                [
                    'product' => 'pdt_yearly',
                    'entitlement' => 'remove_branding',
                    'name' => 'Remove branding (yearly)',
                    'price' => 4000,
                    'currency' => 'USD',
                    'interval' => 'year',
                    'interval_count' => 1,
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->dir));
    }

    public function testBuyStoresPendingAndRedirectsToCheckout(): void
    {
        $this->responses = [self::json([
            'session_id' => 'SESS1',
            'claim_secret' => 'CLAIMSECRET',
            'checkout_url' => 'https://checkout.example.com/session/cks_1',
        ], 201)];

        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
            'product' => 'pdt_yearly',
        ]), 'remove_branding');

        // The redirect guard allows exactly the host the licensing service returned.
        self::assertInstanceOf(ExternalRedirectResponse::class, $response);
        self::assertSame(['checkout.example.com'], $response->getAllowedHosts());
        self::assertSame('https://checkout.example.com/session/cks_1', $response->getTargetUrl());
        self::assertStringEndsWith('/v1/checkouts', $this->requests[0]['url']);
        self::assertSame('remove_branding', $this->requests[0]['body']['entitlement']);
        self::assertSame('pdt_yearly', $this->requests[0]['body']['product']);
        self::assertSame('ada@example.com', $this->requests[0]['body']['email']);
        self::assertSame('https://app.example.com/add-ons/return', $this->requests[0]['body']['return_url']);

        $this->store->reset();
        self::assertEquals([new PendingPurchase('SESS1', 'CLAIMSECRET', 'remove_branding', self::T)], $this->store->load()->pending);
    }

    public function testBuyDoesNotSendAMalformedProduct(): void
    {
        $this->responses = [self::json([
            'session_id' => 'SESS1',
            'claim_secret' => 'CLAIMSECRET',
            'checkout_url' => 'https://checkout.example.com/session/cks_1',
        ], 201)];

        $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
            'product' => '../pdt"x',
        ]), 'remove_branding');

        self::assertArrayNotHasKey('product', $this->requests[0]['body']);
    }

    public function testIndexShowsEachProductWithItsPriceFromTheService(): void
    {
        $this->products = self::json([
            'products' => [
                [
                    'product' => 'pdt_monthly',
                    'entitlement' => 'remove_branding',
                    'name' => 'Remove branding (monthly)',
                    'price' => 500,
                    'currency' => 'USD',
                    'interval' => 'month',
                    'interval_count' => 1,
                ],
                [
                    'product' => 'pdt_yearly',
                    'entitlement' => 'remove_branding',
                    'name' => 'Remove branding (yearly)',
                    'price' => 4000,
                    'regular_price' => 5000,
                    'currency' => 'USD',
                    'interval' => 'year',
                    'interval_count' => 1,
                ],
                [
                    'product' => 'pdt_other',
                    'entitlement' => 'something_else',
                    'name' => 'Not configured here',
                    'price' => 100,
                    'currency' => 'USD',
                ],
            ],
        ]);

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('name="product" value="pdt_monthly"', $content);
        self::assertStringContainsString('name="product" value="pdt_yearly"', $content);
        self::assertStringNotContainsString('pdt_other', $content);
        self::assertStringContainsString('Remove branding (monthly)', $content);
        self::assertStringContainsString('licensing.addons.price.from', $content);
        self::assertStringContainsString('<del class="text-secondary ms-1">$50.00</del>', $content);
    }

    public function testIndexKeepsOneBuyButtonWithoutPricesWhenThePriceListIsUnavailable(): void
    {
        $this->products = self::json([
            'error' => 'provider_error',
        ], 502);

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('action="/add-ons/remove_branding/buy"', $content);
        self::assertStringNotContainsString('name="product"', $content);
        self::assertStringNotContainsString('licensing.addons.price.from', $content);
    }

    public function testIndexHidesBuyWhenTheServiceSellsNothingForTheEntitlement(): void
    {
        $this->products = self::json([
            'products' => [],
        ]);

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('licensing.addons.not_on_sale', $content);
        self::assertStringNotContainsString('action="/add-ons/remove_branding/buy"', $content);
    }

    public function testThePriceListIsFetchedOnceAndCached(): void
    {
        $this->controller()->index();
        $this->controller()->index();

        self::assertSame(1, $this->productRequests);
    }

    public function testAFailedPriceListIsNotCached(): void
    {
        $this->products = self::json([
            'error' => 'provider_error',
        ], 502);
        $this->controller()->index();

        $this->products = self::json([
            'products' => [],
        ]);
        $this->controller()->index();

        self::assertSame(2, $this->productRequests);
    }

    public function testBuyRejectsBadCsrf(): void
    {
        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
            '_token' => 'forged',
        ]), 'remove_branding');

        self::assertSame([], $this->requests);
        self::assertSame('/add-ons', self::target($response));
        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->store->load()->pending);
    }

    public function testBuyUnknownEntitlement404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller()->buy($this->post('/add-ons/nope/buy'), 'nope');
    }

    public function testProviderErrorFlashesInsteadOf500(): void
    {
        $this->responses = [new MockResponse('{"error":"provider_error"}', [
            'http_code' => 502,
        ])];

        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy'), 'remove_branding');

        self::assertSame('/add-ons', self::target($response));
        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->store->load()->pending);
    }

    public function testStoreFailureAfterCheckoutFlashesInsteadOf500(): void
    {
        $this->store = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new class() implements PersistingStoreInterface {
            public function save(Key $key): void
            {
                throw new LockStorageException('lock backend down');
            }

            public function delete(Key $key): void
            {
            }

            public function exists(Key $key): bool
            {
                return false;
            }

            public function putOffExpiration(Key $key, float $ttl): void
            {
            }
        }), $this->dir);
        $this->responses = [self::json([
            'session_id' => 'SESS1',
            'claim_secret' => 'CLAIMSECRET',
            'checkout_url' => 'https://checkout.example.com/session/cks_1',
        ], 201)];

        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy'), 'remove_branding');

        self::assertSame('/add-ons', self::target($response));
        self::assertSame(['error'], self::flashTypes($response));
    }

    public function testReturnIgnoresUnknownSession(): void
    {
        $this->pending();

        $response = $this->controller()->return(Request::create('/add-ons/return?licensing_session=OTHER'));

        self::assertInstanceOf(FlashRedirectResponse::class, $response);
        self::assertSame('/add-ons', $response->getTargetUrl());
        self::assertSame([], $response->getFlashes());
        self::assertSame([], $this->requests);
    }

    public function testReturnClaimsAndStoresKey(): void
    {
        $this->pending();
        $this->responses = [$this->license(self::KEY), $this->license(null)];

        $response = $this->controller()->return(Request::create('/add-ons/return?licensing_session=SESS1'));

        self::assertInstanceOf(FlashRedirectResponse::class, $response);
        self::assertSame(['success'], self::flashTypes($response));
        self::assertStringEndsWith('/v1/checkouts/SESS1/claim', $this->requests[0]['url']);
        self::assertStringEndsWith('/v1/licenses/verify', $this->requests[1]['url']);

        $this->store->reset();
        self::assertSame([self::KEY], $this->store->load()->keys);
        self::assertSame([], $this->store->load()->pending);
    }

    public function testReturnKeepsReloadingWhileNotPaid(): void
    {
        $this->pending();
        $this->responses = [self::notPaid()];

        $response = $this->controller()->return(Request::create('/add-ons/return?licensing_session=SESS1&attempt=4'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('http-equiv="refresh" content="2;url=/add-ons/return?licensing_session=SESS1&amp;attempt=5"', (string) $response->getContent());
    }

    public function testReturnAttemptCapStopsReloading(): void
    {
        $this->pending();
        $this->responses = [self::notPaid()];

        $response = $this->controller()->return(Request::create('/add-ons/return?licensing_session=SESS1&attempt=5'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringNotContainsString('http-equiv="refresh"', (string) $response->getContent());
        self::assertStringContainsString('href="/add-ons"', (string) $response->getContent());
    }

    public function testManageRedirectsToPortalOfActiveKey(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null), self::json([
            'url' => 'https://portal.example.com/x',
        ])];

        $response = $this->controller()->manage($this->post('/add-ons/manage'));

        self::assertSame('https://portal.example.com/x', self::target($response));
        self::assertInstanceOf(ExternalRedirectResponse::class, $response);
        self::assertSame(['portal.example.com'], $response->getAllowedHosts());
        self::assertSame(self::KEY, $this->requests[1]['body']['license_key']);
    }

    public function testManageWithoutActiveKeyFlashes(): void
    {
        $response = $this->controller()->manage($this->post('/add-ons/manage'));

        self::assertSame('/add-ons', self::target($response));
        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->requests);
    }

    public function testRestoreRejectsOverlongKeyWithoutCallingService(): void
    {
        $response = $this->controller()->restore($this->post('/add-ons/restore', [
            'license_key' => str_repeat('A', 256),
        ]));

        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->requests);
    }

    public function testRestoreRejectsKeyTooShortForAPrefixWithoutCallingService(): void
    {
        $response = $this->controller()->restore($this->post('/add-ons/restore', [
            'license_key' => ' AB ',
        ]));

        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->requests);
    }

    public function testIndexRendersPlaceholderForMalformedEntryWithoutRemoveForm(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [self::json([
            'token' => $this->token(),
            'entitlements' => [],
            'keys' => ['garbage'],
        ])];

        $response = $this->controller()->index();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('licensing.addons.status.unknown', (string) $response->getContent());
        self::assertStringNotContainsString('/remove"', (string) $response->getContent());
    }

    public function testRestoreWithoutAMatchingStatusIsNotReportedActive(): void
    {
        $this->responses = [$this->license(null, prefix: 'OTHER-')];

        $response = $this->controller()->restore($this->post('/add-ons/restore', [
            'license_key' => self::KEY,
        ]));

        self::assertSame(['warning'], self::flashTypes($response));
    }

    public function testFlashNeverContainsKey(): void
    {
        $this->responses = [
            $this->license(null),
            self::json([
                'token' => $this->token(),
                'entitlements' => [],
                'keys' => [[
                    'key_prefix' => self::PREFIX,
                    'status' => 'invalid',
                ]],
            ]),
        ];

        $accepted = $this->controller()->restore($this->post('/add-ons/restore', [
            'license_key' => '  ' . self::KEY . ' ',
        ]));
        self::assertSame(['success'], self::flashTypes($accepted));

        $this->store->update(static fn (LicenseState $s): LicenseState => new LicenseState());
        $rejected = $this->controller()->restore($this->post('/add-ons/restore', [
            'license_key' => self::KEY,
        ]));
        self::assertSame(['error'], self::flashTypes($rejected));

        foreach ([$accepted, $rejected] as $response) {
            self::assertStringNotContainsString(self::KEY, $response->getTargetUrl());
            foreach (array_column($response->getFlashes(), 'message') as $message) {
                self::assertStringNotContainsString(self::KEY, $message);
            }
        }
    }

    public function testRemoveDeactivatesKey(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [new MockResponse('', [
            'http_code' => 204,
        ])];

        $response = $this->controller()->remove($this->post('/add-ons/SI-7Q2M-/remove'), self::PREFIX);

        self::assertSame(['success'], self::flashTypes($response));
        $this->store->reset();
        self::assertSame([], $this->store->load()->keys);
    }

    public function testIndexRendersEachProductWithItsStatus(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null)];

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('licensing.product.remove_branding.label', $content);
        self::assertStringContainsString('SI-7Q2M', $content);
        self::assertStringContainsString('licensing.addons.status.active', $content);
        self::assertStringContainsString('action="/add-ons/manage"', $content);
        self::assertStringNotContainsString(self::KEY, $content);
    }

    public function testIndexShowsActivatingWhileCheckoutIsRecent(): void
    {
        $this->pending();
        $this->clock->modify('+59 minutes');

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('licensing.addons.status.activating', $content);
        self::assertStringNotContainsString('action="/add-ons/remove_branding/buy"', $content);
    }

    public function testIndexOffersBuyAgainAfterAnAbandonedCheckout(): void
    {
        $this->pending();
        $this->clock->modify('+61 minutes');

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringNotContainsString('licensing.addons.status.activating', $content);
        self::assertStringContainsString('action="/add-ons/remove_branding/buy"', $content);
        self::assertCount(1, $this->store->load()->pending);
    }

    public function testIndexListsKeysMatchingNoProductWithRemoveForm(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null, 'activation_limit', null)];

        $content = (string) $this->controller()->index()->getContent();

        self::assertStringContainsString('licensing.addons.other.title', $content);
        self::assertStringContainsString('licensing.addons.status.activation_limit', $content);
        self::assertStringContainsString('action="/add-ons/SI-7Q2M-/remove"', $content);
    }

    public function testManageUsesInactiveKeyWhenNoneIsActive(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null, 'inactive')];

        self::assertStringContainsString('action="/add-ons/manage"', (string) $this->controller()->index()->getContent());

        $this->responses = [$this->license(null, 'inactive'), self::json([
            'url' => 'https://portal.example.com/renew',
        ])];

        $response = $this->controller()->manage($this->post('/add-ons/manage'));

        self::assertSame('https://portal.example.com/renew', self::target($response));
        self::assertSame(self::KEY, $this->requests[2]['body']['license_key']);
    }

    public function testIndexRendersWithPrefixTheRemoveRouteCannotCarry(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null, 'active', 'remove_branding', 'SI/7Q2M')];

        $response = $this->controller()->index();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('licensing.addons.key', (string) $response->getContent());
        self::assertStringNotContainsString('/remove"', (string) $response->getContent());
    }

    public function testIndexRendersWithEmptyPrefix(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null, 'active', 'remove_branding', ''), $this->license(null, 'active', 'remove_branding', '')];

        $response = $this->controller()->index();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringNotContainsString('/remove"', (string) $response->getContent());
    }

    public function testRemoveWithPrefixRenderedOnIndex(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null)];

        self::assertSame(1, preg_match('#action="/add-ons/([^/"]+)/remove"#', (string) $this->controller()->index()->getContent(), $m));

        $this->responses = [new MockResponse('', [
            'http_code' => 204,
        ])];
        $response = $this->controller()->remove($this->post('/add-ons/' . $m[1] . '/remove'), $m[1]);

        self::assertSame(['success'], self::flashTypes($response));
        $this->store->reset();
        self::assertSame([], $this->store->load()->keys);
    }

    public function testBuySubjectProductPassesSubject(): void
    {
        $this->responses = [self::json([
            'session_id' => 'SESS1',
            'claim_secret' => 'CLAIMSECRET',
            'checkout_url' => 'https://checkout.example.com/session/cks_1',
        ], 201)];

        $this->controller(self::subject('modern-1'))->buy($this->post('/add-ons/template_modern/buy', [
            'return_to' => '/settings#design',
        ]), 'template_modern');

        self::assertSame('modern-1', $this->requests[0]['body']['subject']);

        $this->store->reset();
        self::assertEquals([new PendingPurchase('SESS1', 'CLAIMSECRET', 'template_modern', self::T, 'modern-1', '/settings#design')], $this->store->load()->pending);
    }

    public function testBuySubjectProductWithMatchingPostedSubjectStartsCheckout(): void
    {
        $this->responses = [self::json([
            'session_id' => 'SESS1',
            'claim_secret' => 'CLAIMSECRET',
            'checkout_url' => 'https://checkout.example.com/session/cks_1',
        ], 201)];

        $response = $this->controller(self::subject('modern-1'))->buy($this->post('/add-ons/template_modern/buy', [
            'subject' => 'modern-1',
        ]), 'template_modern');

        self::assertSame('https://checkout.example.com/session/cks_1', self::target($response));
        self::assertSame('modern-1', $this->requests[0]['body']['subject']);
    }

    public function testBuySubjectProductRefusedWhenThePostedSubjectIsNoLongerCurrent(): void
    {
        $response = $this->controller(self::subject('modern-2'))->buy($this->post('/add-ons/template_modern/buy', [
            'subject' => 'modern-1',
            'return_to' => '/settings#design',
        ]), 'template_modern');

        self::assertInstanceOf(FlashRedirectResponse::class, $response);
        self::assertSame(['warning'], self::flashTypes($response));
        self::assertSame(['licensing.flash.subject_changed'], array_column($response->getFlashes(), 'message'));
        self::assertSame('/settings#design', self::target($response));
        self::assertSame([], $this->requests);
        $this->store->reset();
        self::assertSame([], $this->store->load()->pending);
    }

    public function testBuySubjectProductWithoutSubject404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(self::subject(null))->buy($this->post('/add-ons/template_modern/buy'), 'template_modern');
    }

    public function testBuySubjectProductWithoutResolver404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller()->buy($this->post('/add-ons/template_modern/buy'), 'template_modern');
    }

    public function testBuyRefusedAtKeyLimit(): void
    {
        $keys = array_map(static fn (int $i): string => 'KEY-' . str_repeat('X', 6) . $i, range(1, 100));
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys($keys));

        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy'), 'remove_branding');

        self::assertSame(['error'], self::flashTypes($response));
        self::assertSame([], $this->requests);
    }

    public function testReturnRedirectsToStoredTarget(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([
            new PendingPurchase('SESS1', 'CLAIMSECRET', 'remove_branding', self::T, null, '/settings#design'),
        ]));
        $this->responses = [$this->license(self::KEY), $this->license(null)];

        $response = $this->controller()->return(Request::create('/add-ons/return?licensing_session=SESS1'));

        self::assertSame(['success'], self::flashTypes($response));
        self::assertSame('/settings#design', self::target($response));
    }

    public function testReturnToRejectsExternal(): void
    {
        foreach (['//evil.example', 'https://evil.example', '/ok\\evil', "/ok\nevil"] as $bad) {
            $this->requests = [];
            $this->responses = [self::json([
                'session_id' => 'SESS1',
                'claim_secret' => 'CLAIMSECRET',
                'checkout_url' => 'https://checkout.example.com/session/cks_1',
            ], 201)];

            $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
                'return_to' => $bad,
            ]), 'remove_branding');

            $this->store->reset();
            self::assertNull($this->store->load()->pending[0]->returnTo, $bad);
            $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([]));
        }
    }

    public function testRejectedReturnToRedirectsToTheIndex(): void
    {
        foreach (['//evil.com', '/\\evil', 'https://evil.com'] as $bad) {
            $this->responses = [new MockResponse('{"error":"provider_error"}', [
                'http_code' => 502,
            ])];

            $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
                'return_to' => $bad,
            ]), 'remove_branding');

            self::assertSame('/add-ons', self::target($response), $bad);
        }
    }

    public function testEncodedSlashesInReturnToStayASameOriginPath(): void
    {
        $this->responses = [new MockResponse('{"error":"provider_error"}', [
            'http_code' => 502,
        ])];

        $response = $this->controller()->buy($this->post('/add-ons/remove_branding/buy', [
            'return_to' => '/%2F%2Fevil',
        ]), 'remove_branding');

        self::assertSame('/%2F%2Fevil', self::target($response));
    }

    public function testIndexListsSubjectKeysAsOtherKeys(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY]));
        $this->responses = [$this->license(null, 'active', 'template_modern')];

        $content = (string) $this->controller(self::subject('modern-1'))->index()->getContent();

        self::assertStringContainsString('licensing.addons.other.title', $content);
        self::assertStringContainsString('action="/add-ons/SI-7Q2M-/remove"', $content);
        self::assertStringNotContainsString('licensing.product.template_modern.label', $content);
        self::assertStringNotContainsString('/add-ons/template_modern/buy', $content);
    }

    private static function subject(?string $subject): SubjectResolver
    {
        return new readonly class($subject) implements SubjectResolver {
            public function __construct(
                private ?string $subject
            ) {
            }

            public function current(): ?string
            {
                return $this->subject;
            }
        };
    }

    private function controller(?SubjectResolver $subjects = null): AddonsController
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            if ($method === 'GET' && str_ends_with($url, '/v1/apps/solidinvoice/products')) {
                ++$this->productRequests;

                return $this->products ?? self::fail('Unexpected request to ' . $url);
            }

            /** @var array<string, mixed> $body */
            $body = is_string($options['body'] ?? null) && $options['body'] !== '' ? json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR) : [];
            $this->requests[] = [
                'url' => $url,
                'body' => $body,
            ];

            return array_shift($this->responses) ?? self::fail('Unexpected request to ' . $url);
        });

        $client = new LicensingClient($http, 'https://licensing.test', 'solidinvoice', 'install-1');
        $verifier = new TokenVerifier($this->tokens->publicKeys(), 'solidinvoice', 'install-1', $this->clock);
        $refresher = new LicenseRefresher($this->store, $client, $verifier, $this->clock, new RequestContext(), 'App');
        $entitlements = new Entitlements($this->store, $refresher, $verifier, $this->clock, new ArrayAdapter());
        $products = new ProductRegistry([
            new Product('remove_branding', 'branding', 'install', 'licensing.product.remove_branding.label', 'licensing.product.remove_branding.description'),
            new Product('template_modern', 'modern', 'subject', 'licensing.product.template_modern.label', 'licensing.product.template_modern.description'),
        ]);

        // Without a locale it takes the machine's, and prices are formatted for that.
        $translator = new IdentityTranslator();
        $translator->setLocale('en');

        $controller = new AddonsController($products, new ProductCatalog($client, $this->cache), $entitlements, $refresher, $this->store, $client, $this->clock, $translator, subjects: $subjects);
        $controller->setContainer($this->container());

        return $controller;
    }

    private function container(): Container
    {
        $user = new ProfileUser();
        $user->setEmail('ada@example.com');

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(
            static fn (CsrfToken $token): bool => $token->getId() === 'solidworx_licensing' && $token->getValue() === 'valid',
        );
        $csrf->method('getToken')->willReturn(new CsrfToken('solidworx_licensing', 'valid'));

        $loader = new AttributeRouteControllerLoader();
        $router = new UrlGenerator($loader->load(AddonsController::class), RequestContext::fromUri('https://app.example.com'));

        $views = new FilesystemLoader();
        $views->addPath(dirname(__DIR__, 4) . '/src/Bundle/Licensing/Resources/views', 'SolidWorxPlatformLicensing');
        $twig = new Environment(new ChainLoader([new ArrayLoader([
            'layout.html.twig' => '{% block content %}{% endblock %}',
        ]), $views]), [
            'strict_variables' => true,
        ]);
        $twig->addGlobal('ui_layout_app', 'layout.html.twig');
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addExtension(new RoutingExtension($router));
        $twig->addExtension(new CsrfExtension());
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            CsrfRuntime::class => static fn (): CsrfRuntime => new CsrfRuntime($csrf),
        ]));

        $container = new Container();
        $container->set('request_stack', new RequestStack());
        $container->set('security.token_storage', $tokenStorage);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('twig', $twig);

        return $container;
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(string $path, array $fields = []): Request
    {
        return Request::create($path, 'POST', $fields + [
            '_token' => 'valid',
        ]);
    }

    private static function target(Response $response): string
    {
        self::assertInstanceOf(RedirectResponse::class, $response);

        return $response->getTargetUrl();
    }

    private function pending(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([
            new PendingPurchase('SESS1', 'CLAIMSECRET', 'remove_branding', self::T),
        ]));
    }

    /**
     * @return list<string>
     */
    private static function flashTypes(Response $response): array
    {
        self::assertInstanceOf(FlashRedirectResponse::class, $response);

        return array_values(array_map(static fn (array $f): string => $f['type']->value, $response->getFlashes()));
    }

    /**
     * The default prefix is what LicenseRefresher computes for KEY: min(8, len/3) characters.
     */
    private function license(?string $key, string $status = 'active', ?string $entitlement = 'remove_branding', string $prefix = self::PREFIX): MockResponse
    {
        return self::json([
            'token' => $this->token(),
            'entitlements' => ['remove_branding'],
            'keys' => [[
                'key' => $key,
                'key_prefix' => $prefix,
                'entitlement' => $entitlement,
                'status' => $status,
            ]],
        ]);
    }

    private function token(): string
    {
        return $this->tokens->sign([
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => [
                'remove_branding' => [
                    'until' => null,
                ],
            ],
            'iat' => self::T,
            'rfa' => self::T + 86400,
            'exp' => self::T + 604800,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data, JSON_THROW_ON_ERROR), [
            'http_code' => $status,
        ]);
    }

    private static function notPaid(): MockResponse
    {
        return new MockResponse('{"error":"not_paid"}', [
            'http_code' => 409,
        ]);
    }
}
