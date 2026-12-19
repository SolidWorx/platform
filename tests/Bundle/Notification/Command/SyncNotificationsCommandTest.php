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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\NotificationBundle\Command\SyncNotificationsCommand;
use SolidWorx\Platform\NotificationBundle\Fact\FactCollector;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use SolidWorx\Platform\Tests\Bundle\Notification\NotificationOrmTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(SyncNotificationsCommand::class)]
final class SyncNotificationsCommandTest extends NotificationOrmTestCase
{
    public function testDisabledPrintsNoteAndSucceeds(): void
    {
        [$status, $display] = $this->execute(enabled: false);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('disabled', $display);
    }

    public function testPrintsCounts(): void
    {
        [$status, $display] = $this->execute(enabled: true);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Upserted 0, revoked 0.', $display);
    }

    /**
     * @return array{int, string}
     */
    private function execute(bool $enabled): array
    {
        $tokens = new TokenFactory();
        $http = new MockHttpClient(static fn (): MockResponse => new MockResponse($tokens->sign([
            'app' => 'app',
            'ins' => 'inst',
            'iat' => 1765000000,
            'notifications' => [],
            'revoked' => [],
        ], 'test')));

        $command = new SyncNotificationsCommand(new FeedSynchronizer(
            $this->createEntityManager(),
            new FactCollector([], []),
            new FeedClient($http, new SignedPayloadVerifier($tokens->publicKeys()), 'https://feed.test/', 'app', 'inst'),
            [],
            $enabled,
            multiTenancyEnabled: false,
            tenantClass: null,
            appVersion: '1.0.0',
            lockFactory: new LockFactory(new InMemoryStore()),
        ));
        $output = new BufferedOutput();
        $command->setIo(new IO(new ArrayInput([]), $output));
        $status = $command->run(new ArrayInput([]), $output);

        return [$status, $output->fetch()];
    }
}
