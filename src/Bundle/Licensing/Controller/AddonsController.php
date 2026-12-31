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

namespace SolidWorx\Platform\LicensingBundle\Controller;

use Nelmio\SecurityBundle\ExternalRedirect\ExternalRedirectResponse;
use NumberFormatter;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\LicensingBundle\Client\Exception\InvalidRequest;
use SolidWorx\Platform\LicensingBundle\Client\Exception\LicensingException;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotFound;
use SolidWorx\Platform\LicensingBundle\Client\Exception\ProviderError;
use SolidWorx\Platform\LicensingBundle\Client\KeyStatus;
use SolidWorx\Platform\LicensingBundle\Client\LicenseResponse;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Client\ProductOffer;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\LicensingBundle\SubjectResolver;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use function array_filter;
use function array_find;
use function array_map;
use function array_values;
use function extension_loaded;
use function hash_equals;
use function in_array;
use function max;
use function number_format;
use function numfmt_create;
use function numfmt_format_currency;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strlen;
use function trim;

/**
 * The add-ons page: buy a license, come back from checkout, restore a key, manage or remove one.
 *
 * Keys never leave the server through this controller: not in a URL, a flash message or a log.
 * Any licensing failure becomes a flash message on the add-ons page, never a 500.
 */
#[IsGranted(attribute: 'ROLE_USER')]
final class AddonsController extends BaseController
{
    public const string CSRF_TOKEN_ID = 'solidworx_licensing';

    /**
     * How many times the return page claims (2 s apart) before leaving it to the scheduled job.
     */
    public const int MAX_ATTEMPTS = 5;

    private const string INDEX = 'solidworx_licensing_addons';

    private const string RETURN = 'solidworx_licensing_return';

    private const int ACTIVATING_WINDOW = 3600;

    private const int MAX_KEY_LENGTH = 255;

    /**
     * Shorter keys have an empty `key_prefix` (min(8, len/3) characters), so they could never be removed.
     */
    private const int MIN_KEY_LENGTH = 3;

    public function __construct(
        private readonly ProductRegistry $products,
        private readonly ProductCatalog $catalog,
        private readonly Entitlements $entitlements,
        private readonly LicenseRefresher $refresher,
        private readonly LicenseStore $store,
        private readonly LicensingClient $client,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?SubjectResolver $subjects = null,
    ) {
    }

    #[Route(path: '/add-ons', name: self::INDEX, options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['GET'])]
    public function index(): Response
    {
        $status = $this->entitlements->status();
        $keys = $status['response']->keys ?? [];

        $catalog = $this->catalog->offers();

        $items = [];
        $entitlements = [];
        foreach ($this->products->all() as $product) {
            // Bought from the app's own pages, not here: their keys show under "other keys" (with Remove).
            if ($product->isSubjectScoped()) {
                continue;
            }

            $entitlements[] = $product->entitlement;
            $own = array_values(array_filter($keys, static fn (KeyStatus $k): bool => $k->entitlement === $product->entitlement));
            $offers = $catalog === null ? null : array_values(array_filter($catalog, static fn (ProductOffer $o): bool => $o->entitlement === $product->entitlement));

            if ($offers === []) {
                $this->logger->warning('The licensing service sells no product for the configured entitlement "{entitlement}".', [
                    'entitlement' => $product->entitlement,
                ]);
            }

            $items[] = [
                'product' => $product,
                'state' => $this->state($product, $own, $status['pending']),
                'keys' => $own,
                // null: the price list is unavailable, so show one Buy button without prices (SPEC.md).
                'offers' => $offers === null ? null : array_map($this->offerView(...), $offers),
            ];
        }

        return $this->render('@SolidWorxPlatformLicensing/addons/index.html.twig', [
            'products' => $items,
            // Restored keys not yet activated have no entitlement (SPEC.md); they still need a Remove button.
            'other_keys' => array_values(array_filter($keys, static fn (KeyStatus $k): bool => ! in_array($k->entitlement, $entitlements, strict: true))),
            'can_manage' => $this->portalKey($keys) instanceof KeyStatus,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
        ]);
    }

    #[Route(path: '/add-ons/{entitlement}/buy', name: 'solidworx_licensing_buy', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function buy(Request $request, string $entitlement): Response
    {
        if (! $this->validCsrf($request)) {
            return $this->back(Flash::Error, 'flash.session_expired');
        }

        $product = $this->products->get($entitlement) ?? throw $this->createNotFoundException();
        $returnTo = $this->localPath($request->getPayload()->getString('return_to'));

        $subject = null;
        if ($product->isSubjectScoped()) {
            $subject = $this->subjects?->current();
            if ($subject === null || $subject === '') {
                throw $this->createNotFoundException();
            }

            // The page named another subject (switched in another tab since): the key would bind to the wrong one.
            if ($request->getPayload()->has('subject') && $request->getPayload()->getString('subject') !== $subject) {
                return $this->back(Flash::Warning, 'licensing.flash.subject_changed', $returnTo);
            }
        }

        if (! $this->refresher->hasRoomForKey()) {
            return $this->back(Flash::Error, 'licensing.flash.too_many_keys', $returnTo);
        }

        // Which of the entitlement's products (e.g. monthly or yearly). The service rejects one it doesn't sell.
        $offer = $request->getPayload()->getString('product');

        try {
            $checkout = $this->client->startCheckout(
                $product->entitlement,
                preg_match('/^[A-Za-z0-9_-]{1,64}$/', $offer) === 1 ? $offer : null,
                $this->getUser()?->getEmail(),
                $this->generateUrl(self::RETURN, [], UrlGeneratorInterface::ABSOLUTE_URL),
                $subject,
            );
        } catch (LicensingException $licensingException) {
            return $this->failed($licensingException, $returnTo);
        }

        $pending = new PendingPurchase($checkout->sessionId, $checkout->claimSecret, $product->entitlement, $this->clock->now()->getTimestamp(), $subject, $returnTo);

        try {
            $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([...$s->pending, $pending]));
        } catch (Throwable $throwable) {
            return $this->storeFailed($throwable, $returnTo);
        }

        return $this->offSite($checkout->checkoutUrl);
    }

    /**
     * Arriving here proves nothing (SPEC.md): only a successful claim of a purchase we started stores a key.
     */
    #[Route(path: '/add-ons/return', name: self::RETURN, options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['GET'])]
    public function return(Request $request): Response
    {
        $sessionId = $request->query->getString('licensing_session');
        $attempt = max(1, $request->query->getInt('attempt', 1));

        $pending = $this->findPending($sessionId);
        if (! $pending instanceof PendingPurchase) {
            return new RedirectResponse($this->generateUrl(self::INDEX));
        }

        try {
            $response = $this->refresher->claim($pending);
        } catch (LicensingException $licensingException) {
            return $this->failed($licensingException, $pending->returnTo);
        } catch (Throwable $throwable) {
            return $this->storeFailed($throwable, $pending->returnTo);
        }

        if ($response instanceof LicenseResponse) {
            return $this->back(Flash::Success, 'licensing.flash.activated', $pending->returnTo);
        }

        // claim() dropped it: the service does not know this purchase.
        if (! $this->findPending($sessionId) instanceof PendingPurchase) {
            return $this->back(Flash::Error, 'licensing.flash.purchase_not_found', $pending->returnTo);
        }

        return $this->render('@SolidWorxPlatformLicensing/addons/activating.html.twig', [
            'next_url' => $attempt < self::MAX_ATTEMPTS ? $this->generateUrl(self::RETURN, [
                'licensing_session' => $sessionId,
                'attempt' => $attempt + 1,
            ]) : null,
        ]);
    }

    #[Route(path: '/add-ons/manage', name: 'solidworx_licensing_manage', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function manage(Request $request): Response
    {
        if (! $this->validCsrf($request)) {
            return $this->back(Flash::Error, 'flash.session_expired');
        }

        $active = $this->portalKey($this->entitlements->status()['response']->keys ?? []);
        // ponytail: matches by prefix; two stored keys sharing a prefix would pick the first, which is still one of ours.
        $key = $active instanceof KeyStatus
            ? array_find($this->store->load()->keys, static fn (string $k): bool => str_starts_with(trim($k), $active->keyPrefix))
            : null;

        if ($key === null) {
            return $this->back(Flash::Error, 'licensing.flash.no_active_key');
        }

        try {
            return $this->offSite($this->client->portalUrl(trim($key)));
        } catch (LicensingException $licensingException) {
            return $this->failed($licensingException);
        }
    }

    #[Route(path: '/add-ons/{keyPrefix}/remove', name: 'solidworx_licensing_remove', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function remove(Request $request, string $keyPrefix): RedirectResponse
    {
        if (! $this->validCsrf($request)) {
            return $this->back(Flash::Error, 'flash.session_expired');
        }

        try {
            $this->refresher->removeKey($keyPrefix);
        } catch (NotFound) {
            return $this->back(Flash::Error, 'licensing.flash.key_not_found');
        } catch (LicensingException $licensingException) {
            return $this->failed($licensingException);
        } catch (Throwable $throwable) {
            return $this->storeFailed($throwable);
        }

        return $this->back(Flash::Success, 'licensing.flash.removed');
    }

    #[Route(path: '/add-ons/restore', name: 'solidworx_licensing_restore', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function restore(Request $request): RedirectResponse
    {
        if (! $this->validCsrf($request)) {
            return $this->back(Flash::Error, 'flash.session_expired');
        }

        $key = trim($request->getPayload()->getString('license_key'));
        if (strlen($key) < self::MIN_KEY_LENGTH || strlen($key) > self::MAX_KEY_LENGTH) {
            return $this->back(Flash::Error, 'licensing.flash.key_invalid');
        }

        try {
            $response = $this->refresher->addKey($key);
        } catch (InvalidRequest) {
            return $this->back(Flash::Error, 'licensing.flash.key_invalid');
        } catch (LicensingException $licensingException) {
            return $this->failed($licensingException);
        } catch (Throwable $throwable) {
            return $this->storeFailed($throwable);
        }

        $status = array_find($response->keys, static fn (KeyStatus $k): bool => $k->keyPrefix !== '' && str_starts_with($key, $k->keyPrefix))?->status;

        return match ($status) {
            'inactive' => $this->back(Flash::Warning, 'licensing.flash.restore.inactive'),
            'activation_limit' => $this->back(Flash::Warning, 'licensing.flash.restore.activation_limit'),
            'active' => $this->back(Flash::Success, 'licensing.flash.restore.active'),
            // No entry matched the key's prefix: it was accepted, but its state is not known.
            default => $this->back(Flash::Warning, 'licensing.flash.restore.unconfirmed'),
        };
    }

    /**
     * @param list<KeyStatus>       $keys    this product's keys
     * @param list<PendingPurchase> $pending
     */
    private function state(Product $product, array $keys, array $pending): string
    {
        foreach (['active', 'activation_limit', 'inactive'] as $state) {
            if (array_find($keys, static fn (KeyStatus $k): bool => $k->status === $state) instanceof KeyStatus) {
                return $state;
            }
        }

        // Past this window the checkout was most likely abandoned: show Buy again. The pending purchase stays
        // stored, so the scheduled job still claims a late payment (it is dropped after 7 days, SPEC.md).
        $since = $this->clock->now()->getTimestamp() - self::ACTIVATING_WINDOW;
        if (array_find($pending, static fn (PendingPurchase $p): bool => $p->entitlement === $product->entitlement && $p->createdAt > $since) instanceof PendingPurchase) {
            return 'activating';
        }

        // Service unreachable: the cached token still knows what was bought.
        return $keys === [] && $this->entitlements->has($product->entitlement) ? 'active' : 'none';
    }

    /**
     * The key to open the portal with: the first active one, else the first inactive one (a lapsed
     * subscription is renewed from the portal, SPEC.md).
     *
     * @param list<KeyStatus> $keys
     */
    private function portalKey(array $keys): ?KeyStatus
    {
        foreach (['active', 'inactive'] as $status) {
            $key = array_find($keys, static fn (KeyStatus $k): bool => $k->status === $status && $k->keyPrefix !== '');
            if ($key instanceof KeyStatus) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array{product: string, name: string, price: string, regular_price: ?string}
     */
    private function offerView(ProductOffer $offer): array
    {
        $price = $this->money($offer->price, $offer->currency);

        if ($offer->interval !== null) {
            $price = $this->translator->trans($offer->intervalCount === 1 ? 'licensing.addons.price.every.' . $offer->interval : 'licensing.addons.price.every_n.' . $offer->interval, [
                '%price%' => $price,
                '%count%' => $offer->intervalCount,
            ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
        }

        return [
            'product' => $offer->product,
            'name' => $offer->name,
            // "From": tax and local-currency pricing can change the total at checkout (SPEC.md).
            'price' => $this->translator->trans('licensing.addons.price.from', [
                '%price%' => $price,
            ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            'regular_price' => $offer->regularPrice === null ? null : $this->money($offer->regularPrice, $offer->currency),
        ];
    }

    private function money(int $minor, string $currency): string
    {
        try {
            $digits = Currencies::getFractionDigits($currency);

            // Where the symbol goes and how digits are grouped differ per language: $1,234.50 is
            // 1.234,50 $ in German.
            if (extension_loaded('intl')) {
                // The digits 0-9 in every language, as in the counts the translated texts hold.
                $formatter = numfmt_create($this->translator->getLocale() . '@numbers=latn', NumberFormatter::CURRENCY);
                $formatted = $formatter instanceof NumberFormatter ? numfmt_format_currency($formatter, $minor / 10 ** $digits, $currency) : false;

                if ($formatted !== false) {
                    return $formatted;
                }
            }

            $symbol = Currencies::getSymbol($currency, $this->translator->getLocale());
        } catch (MissingResourceException) {
            $digits = 2;
            $symbol = $currency . ' ';
        }

        // ponytail: symbol-first, English grouping; install ext-intl for the format of each language.
        return $symbol . number_format($minor / 10 ** $digits, $digits);
    }

    private function findPending(string $sessionId): ?PendingPurchase
    {
        if ($sessionId === '') {
            return null;
        }

        return array_find($this->store->load()->pending, static fn (PendingPurchase $p): bool => hash_equals($p->sessionId, $sessionId));
    }

    private function validCsrf(Request $request): bool
    {
        return $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->getPayload()->getString('_token'));
    }

    private function failed(LicensingException $e, ?string $target = null): RedirectResponse
    {
        return $this->back(Flash::Error, $e instanceof ProviderError ? 'licensing.flash.unavailable' : 'licensing.flash.try_again', $target);
    }

    /**
     * A store write failed (vault, lock): nothing licensing-specific to tell the user.
     */
    private function storeFailed(Throwable $e, ?string $target = null): RedirectResponse
    {
        // Only the class: a vault message may name a path, and nothing here should carry a key.
        $this->logger->error('Saving the license state failed: {class}', [
            'class' => $e::class,
        ]);

        return $this->back(Flash::Error, 'licensing.flash.try_again', $target);
    }

    /**
     * Only a local path, so a posted `return_to` cannot be an open redirect.
     */
    private function localPath(string $path): ?string
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\') && preg_match('/[[:cntrl:]]/', $path) !== 1 ? $path : null;
    }

    private function back(Flash $type, string $message, ?string $target = null): RedirectResponse
    {
        return new RedirectResponse($target ?? $this->generateUrl(self::INDEX))
            ->withFlash($type, $this->translator->trans($message, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    /**
     * The licensing service picks the checkout and portal hosts, so allow exactly the host it
     * returned rather than a fixed list in the redirect guard.
     */
    private function offSite(string $url): ExternalRedirectResponse
    {
        $host = parse_url($url, PHP_URL_HOST);

        return new ExternalRedirectResponse($url, is_string($host) ? [$host] : []);
    }
}
