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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Logger\Processor;

use Carbon\CarbonImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SolidWorx\Platform\PlatformBundle\Logger\Processor\TenantLoggingProcessor;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\TenantSwitchedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Test\Traits\InteractsWithTenantsTrait;
use Symfony\Component\Uid\Ulid;

#[CoversClass(TenantLoggingProcessor::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(TenantSwitchedEvent::class)]
#[UsesTrait(InteractsWithTenantsTrait::class)]
final class TenantLoggingProcessorTest extends TestCase
{
    use InteractsWithTenantsTrait;

    public function testAddsTheTenantIdWithOnlyTheContext(): void
    {
        $context = $this->createTenantContext();
        $tenantId = new Ulid();
        $context->setTenant($tenantId);

        // Only the context: a processor that queries breaks logging while the schema is behind the mapping.
        $parameters = new ReflectionClass(TenantLoggingProcessor::class)->getConstructor()?->getParameters() ?? [];
        $this->assertCount(1, $parameters);

        $record = new TenantLoggingProcessor($context)($this->record());

        $this->assertSame([
            'tenant' => [
                'id' => $tenantId->toHex(),
            ],
        ], $record->extra);
    }

    public function testAddsNothingWithoutATenant(): void
    {
        $record = new TenantLoggingProcessor($this->createTenantContext())($this->record());

        $this->assertSame([], $record->extra);
    }

    private function record(): LogRecord
    {
        return new LogRecord(CarbonImmutable::now(), 'app', Level::Info, 'message');
    }
}
