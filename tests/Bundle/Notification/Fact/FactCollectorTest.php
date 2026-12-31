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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Fact;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use SolidWorx\Platform\NotificationBundle\Fact\FactCollector;
use SolidWorx\Platform\NotificationBundle\Fact\InstallFactProviderInterface;
use SolidWorx\Platform\NotificationBundle\Fact\TenantFactProviderInterface;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Stringable;

#[CoversClass(FactCollector::class)]
final class FactCollectorTest extends TestCase
{
    public function testDropsInvalidKeysAndValuesWithoutLoggingValues(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $messages = [];

            public function log(mixed $level, string | Stringable $message, array $context = []): void
            {
                $this->messages[] = print_r($level, return: true) . ':' . $message . json_encode($context);
            }
        };

        $collector = new FactCollector(
            [$this->install([
                'Bad-Key' => 'ok',
                'country' => 'South Africa',
                'long' => str_repeat('a', 33),
                'newline' => "ok\n",
                'num' => 5,
                'good' => 'v1.2_3-x',
                "key\n" => 'x',
            ])],
            [],
            $logger,
        );

        $this->assertSame([
            'good' => 'v1.2_3-x',
        ], $collector->installFacts());
        $this->assertCount(6, $logger->messages);
        $this->assertStringStartsWith('warning:', $logger->messages[0]);
        $this->assertStringContainsString('country', $logger->messages[1]);
        $this->assertStringNotContainsString('South Africa', implode('', $logger->messages));
        $this->assertStringNotContainsString('aaaa', implode('', $logger->messages));
    }

    public function testLaterProviderWins(): void
    {
        $collector = new FactCollector([
            $this->install([
                'a' => '1',
                'b' => '1',
            ]), $this->install([
                'b' => '2',
            ])], []);

        $this->assertSame([
            'a' => '1',
            'b' => '2',
        ], $collector->installFacts());
    }

    public function testInstalledAtUnixTimestampPassesThrough(): void
    {
        $this->assertSame([
            'installed_at' => '1764000000',
        ], new FactCollector([$this->install([
            'installed_at' => '1764000000',
        ])], [])->installFacts());
    }

    public function testTenantFacts(): void
    {
        $tenant = self::createStub(TenantInterface::class);
        $provider = new class() implements TenantFactProviderInterface {
            /**
             * @return array<string, string>
             */
            public function provide(TenantInterface $tenant): array
            {
                return [
                    'plan' => 'pro',
                    'Bad' => 'x',
                ];
            }
        };

        $this->assertSame([
            'plan' => 'pro',
        ], new FactCollector([], [$provider])->tenantFacts($tenant));
    }

    /**
     * @param array<array-key, mixed> $facts
     */
    private function install(array $facts): InstallFactProviderInterface
    {
        $provider = self::createStub(InstallFactProviderInterface::class);
        $provider->method('provide')->willReturn($facts);

        return $provider;
    }
}
