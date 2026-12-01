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

namespace SolidWorx\Platform\LicensingBundle\Feature;

use Override;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Feature\UpgradeOptions;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Features backed by a licensed product follow the install's entitlement ($for is ignored: licenses are install-scoped).
 * Every other feature goes to the decorated gate.
 */
#[AsDecorator(decorates: FeatureGate::class)]
final readonly class LicensedFeatureGate implements FeatureGate
{
    public function __construct(
        #[AutowireDecorated]
        private FeatureGate $inner,
        private ProductRegistry $products,
        private Entitlements $entitlements,
    ) {
    }

    #[Override]
    public function resolve(string $featureKey, ?SubscribableInterface $for = null): FeatureValue
    {
        return $this->licensed($featureKey) === null
            ? $this->inner->resolve($featureKey, $for)
            : new FeatureValue($featureKey, FeatureType::BOOLEAN, $this->licensed($featureKey));
    }

    #[Override]
    public function isEnabled(string $featureKey, ?SubscribableInterface $for = null): bool
    {
        return $this->licensed($featureKey) ?? $this->inner->isEnabled($featureKey, $for);
    }

    #[Override]
    public function canUse(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): bool
    {
        return $this->licensed($featureKey) ?? $this->inner->canUse($featureKey, $currentUsage, $for);
    }

    #[Override]
    public function remaining(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): ?int
    {
        return $this->licensed($featureKey) === null ? $this->inner->remaining($featureKey, $currentUsage, $for) : null;
    }

    #[Override]
    public function upgradeOptions(string $featureKey): UpgradeOptions
    {
        return $this->licensed($featureKey) === null ? $this->inner->upgradeOptions($featureKey) : new UpgradeOptions([]);
    }

    /**
     * Null when the feature is not licensed-product backed.
     */
    private function licensed(string $featureKey): ?bool
    {
        $product = $this->products->forFeature($featureKey);

        return $product instanceof Product ? $this->entitlements->has($product->entitlement) : null;
    }
}
