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

namespace SolidWorx\Platform\NotificationBundle\Fact;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Merges fact providers and enforces the privacy boundary: only well-formed
 * key/value strings may leave the install. Offending values are never logged.
 */
final readonly class FactCollector
{
    private const string KEY = '/^[a-z][a-z0-9_]{0,31}\z/';

    private const string VALUE = '/^[A-Za-z0-9._-]{1,32}\z/';

    /**
     * @param iterable<InstallFactProviderInterface> $installProviders
     * @param iterable<TenantFactProviderInterface>  $tenantProviders
     */
    public function __construct(
        #[AutowireIterator(tag: 'solidworx_platform.notification.install_fact')]
        private iterable $installProviders,
        #[AutowireIterator(tag: 'solidworx_platform.notification.tenant_fact')]
        private iterable $tenantProviders,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function installFacts(): array
    {
        $facts = [];
        foreach ($this->installProviders as $provider) {
            $facts = [...$facts, ...$this->validate($provider->provide())];
        }

        return $facts;
    }

    /**
     * @return array<string, string>
     */
    public function tenantFacts(TenantInterface $tenant): array
    {
        $facts = [];
        foreach ($this->tenantProviders as $provider) {
            $facts = [...$facts, ...$this->validate($provider->provide($tenant))];
        }

        return $facts;
    }

    /**
     * @param array<array-key, mixed> $facts
     *
     * @return array<string, string>
     */
    private function validate(array $facts): array
    {
        $valid = [];
        foreach ($facts as $key => $value) {
            if (\is_string($key) && preg_match(self::KEY, $key) === 1 && \is_string($value) && preg_match(self::VALUE, $value) === 1) {
                $valid[$key] = $value;

                continue;
            }

            $this->logger->warning('Dropped invalid notification fact "{key}".', [
                'key' => \is_string($key) ? mb_substr($key, 0, 64) : 'non-string key',
            ]);
        }

        return $valid;
    }
}
