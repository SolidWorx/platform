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

namespace SolidWorx\Platform\LicensingBundle;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Client\ProductOffer;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;
use function array_filter;
use function array_values;

/**
 * The products on sale, from the licensing service, cached for an hour (SPEC.md: never hard-code a price).
 */
final readonly class ProductCatalog
{
    private const string CACHE_KEY = 'solidworx_licensing_products';

    private const int TTL = 3600;

    private const float TIMEOUT = 3.0;

    public function __construct(
        private LicensingClient $client,
        private CacheInterface $cacheApp,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Null when the service can't be reached: show no prices, keep the buy buttons (SPEC.md).
     *
     * @return list<ProductOffer>|null
     */
    public function offers(): ?array
    {
        try {
            return $this->cacheApp->get(self::CACHE_KEY, function (ItemInterface $item): array {
                $item->expiresAfter(self::TTL);

                return $this->client->products(self::TIMEOUT);
            });
        } catch (Throwable $throwable) {
            // Not cached: a failure throws out of the callback, so the next page view asks again.
            $this->logger->warning('Fetching the licensing product list failed: {class}: {message}', [
                'class' => $throwable::class,
                'message' => $throwable->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return list<ProductOffer>|null
     */
    public function offersFor(string $entitlement): ?array
    {
        $offers = $this->offers();

        return $offers === null ? null : array_values(array_filter($offers, static fn (ProductOffer $o): bool => $o->entitlement === $entitlement));
    }

    /**
     * The first offer for an entitlement; null when there is none or the service can't be reached.
     */
    public function offerFor(string $entitlement): ?ProductOffer
    {
        return $this->offersFor($entitlement)[0] ?? null;
    }
}
