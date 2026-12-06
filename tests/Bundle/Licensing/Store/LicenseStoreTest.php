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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\Store;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use Stringable;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(LicenseStore::class)]
#[CoversClass(LicenseState::class)]
#[CoversClass(PendingPurchase::class)]
final class LicenseStoreTest extends TestCase
{
    private string $dir;

    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('licensing_vault_', true) . '/prod';
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->dir));
    }

    public function testEmptyVaultLoadsEmptyState(): void
    {
        $state = $this->store()->load();

        self::assertSame([], $state->keys);
        self::assertNull($state->token);
        self::assertSame([], $state->pending);
    }

    public function testUpdatePersistsAcrossInstances(): void
    {
        $pending = new PendingPurchase('cs_1', 'secret', 'remove_branding', 1700000000);

        $this->store()->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['K1'])->withToken('v1.t')->withPending([$pending]));

        $state = $this->store()->load();
        self::assertSame(['K1'], $state->keys);
        self::assertSame('v1.t', $state->token);
        self::assertEquals([$pending], $state->pending);
    }

    public function testPendingSubjectAndReturnToRoundTrip(): void
    {
        $pending = new PendingPurchase('cs_1', 'secret', 'template_pack', 1700000000, 'tpl-1', '/templates/tpl-1');

        $this->store()->update(static fn (LicenseState $s): LicenseState => $s->withPending([$pending]));

        self::assertEquals([$pending], $this->store()->load()->pending);
    }

    public function testOldPendingEntryWithoutSubjectDecodesWithNulls(): void
    {
        $vault = new SodiumVault($this->dir);
        $vault->generateKeys();
        $vault->seal('SOLIDWORX_LICENSING_PENDING', '[{"sessionId":"cs_1","claimSecret":"s","entitlement":"e","createdAt":1700000000}]');

        self::assertEquals([new PendingPurchase('cs_1', 's', 'e', 1700000000)], $this->store()->load()->pending);
    }

    public function testPendingEntryWithWrongSubjectTypeIsCorrupt(): void
    {
        $vault = new SodiumVault($this->dir);
        $vault->generateKeys();
        $vault->seal('SOLIDWORX_LICENSING_PENDING', '[{"sessionId":"cs_1","claimSecret":"s","entitlement":"e","createdAt":1700000000,"subject":5}]');

        self::assertSame([], $this->store()->load()->pending);
    }

    public function testSecondStoreInstanceSeesWriteAfterReset(): void
    {
        $a = $this->store();
        $b = $this->store();

        self::assertSame([], $b->load()->keys);

        $a->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['K1']));

        self::assertSame([], $b->load()->keys);

        $b->reset();

        self::assertSame(['K1'], $b->load()->keys);
    }

    public function testUpdateIsReadModifyWriteUnderLock(): void
    {
        $a = $this->store();
        $b = $this->store();
        $b->load();

        $pending = new PendingPurchase('cs_1', 'secret', 'remove_branding', 1700000000);
        $a->update(static fn (LicenseState $s): LicenseState => $s->withPending([$pending]));

        $result = $b->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['K2']));

        self::assertSame(['K2'], $result->keys);
        self::assertEquals([$pending], $result->pending);
        self::assertEquals($result, $this->store()->load());
    }

    public function testCorruptJsonLoadsEmpty(): void
    {
        $vault = new SodiumVault($this->dir);
        $vault->generateKeys();
        $vault->seal('SOLIDWORX_LICENSING_KEYS', '{not json');
        $vault->seal('SOLIDWORX_LICENSING_PENDING', '[{"sessionId":"cs_1"}]');

        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $messages = [];

            public function log($level, string | Stringable $message, array $context = []): void
            {
                $this->messages[] = $message . json_encode($context);
            }
        };

        $state = $this->store($logger)->load();

        self::assertSame([], $state->keys);
        self::assertSame([], $state->pending);
        self::assertCount(2, $logger->messages);
        self::assertStringNotContainsString('cs_1', implode('', $logger->messages));
    }

    public function testInvalidatesSealedFilesAndList(): void
    {
        $invalidated = [];
        $store = $this->store(invalidate: static function (string $file) use (&$invalidated): void {
            $invalidated[] = $file;
        });

        $store->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['K1']));

        $prefix = $this->dir . '/prod.';
        self::assertSame([$prefix . 'SOLIDWORX_LICENSING_KEYS.' . substr(md5('SOLIDWORX_LICENSING_KEYS'), 0, 6) . '.php', $prefix . 'list.php'], $invalidated);

        foreach ($invalidated as $file) {
            self::assertFileExists($file);
        }
    }

    private function store(?AbstractLogger $logger = null, ?\Closure $invalidate = null): LicenseStore
    {
        return new LicenseStore(new SodiumVault($this->dir), $this->lockFactory, $this->dir, $logger ?? new \Psr\Log\NullLogger(), $invalidate);
    }
}
