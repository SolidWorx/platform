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

namespace SolidWorx\Platform\PlatformBundle\Logger\Processor;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Uid\Ulid;

/**
 * Adds the id of the current tenant to log records.
 *
 * It must not query: anything can log, including a query, a failed transaction, or a migration that
 * runs before the tenants table has every mapped column.
 */
#[AutoconfigureTag(name: 'monolog.processor')]
final readonly class TenantLoggingProcessor implements ProcessorInterface
{
    public function __construct(
        private TenantContext $tenantContext,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $tenantId = $this->tenantContext->getTenantId();

        if ($tenantId instanceof Ulid) {
            $record->extra['tenant'] = [
                'id' => $tenantId->toHex(),
            ];
        }

        return $record;
    }
}
