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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\Feature;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\Feature\LicensedFeatureGate;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\RequestContext;
use function dirname;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(LicensedFeatureGate::class)]
final class LicensedFeatureGateTest extends TestCase
{
    private const int T = 1_800_000_000;

    private string $dir;

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->dir));
    }

    public function testMappedFeatureFollowsEntitlement(): void
    {
        self::assertTrue($this->gate(['remove_branding'])->isEnabled('branding'));
        self::assertTrue($this->gate(['remove_branding'])->canUse('branding', 5));
        self::assertNull($this->gate(['remove_branding'])->remaining('branding', 5));
        self::assertTrue($this->gate(['remove_branding'])->upgradeOptions('branding')->isEmpty());

        self::assertFalse($this->gate([])->isEnabled('branding'));
        self::assertFalse($this->gate([])->canUse('branding'));
    }

    public function testUnmappedDelegates(): void
    {
        $gate = $this->gate([]);

        self::assertTrue($gate->isEnabled('other'));
        self::assertSame(FeatureValue::UNLIMITED, $gate->resolve('other')->value);
    }

    public function testResolveReturnsBooleanValue(): void
    {
        $on = $this->gate(['remove_branding'])->resolve('branding');
        $off = $this->gate([])->resolve('branding');

        self::assertSame(FeatureType::BOOLEAN, $on->type);
        self::assertTrue($on->value);
        self::assertSame('branding', $on->key);
        self::assertFalse($off->value);
    }

    /**
     * @param list<string> $granted
     */
    private function gate(array $granted): LicensedFeatureGate
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('licensed_gate_', true) . '/prod';
        $store = new LicenseStore(new SodiumVault($this->dir), new LockFactory(new InMemoryStore()), $this->dir);
        $tokens = new TokenFactory();
        $clock = new MockClock('@' . self::T);

        $ent = [];
        foreach ($granted as $name) {
            $ent[$name] = [
                'until' => null,
            ];
        }

        $token = $tokens->sign([
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => $ent,
            'iat' => self::T,
            'rfa' => self::T + 86400,
            'exp' => self::T + 604800,
        ]);
        $store->update(static fn (LicenseState $s): LicenseState => new LicenseState(['K1'], $token));

        $verifier = new TokenVerifier($tokens->publicKeys(), 'solidinvoice', 'install-1', $clock);
        $refresher = new LicenseRefresher(
            $store,
            new LicensingClient(new MockHttpClient(), 'https://licensing.test', 'solidinvoice', 'install-1'),
            $verifier,
            $clock,
            new RequestContext(host: 'invoices.acme.test'),
            'App',
            new NullLogger(),
        );
        $entitlements = new Entitlements($store, $refresher, $verifier, $clock, new ArrayAdapter(clock: $clock), new NullLogger());

        $registry = new ProductRegistry([new Product('remove_branding', 'branding', 'install', 'one_time', null, 'Branding', '', '$1')]);

        return new LicensedFeatureGate(new NoopFeatureGate(), $registry, $entitlements);
    }
}
