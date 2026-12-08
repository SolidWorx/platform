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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\EventListener;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use stdClass;
use function is_array;

#[CoversClass(TenantMetadataListener::class)]
final class TenantMetadataListenerTest extends TestCase
{
    public function testAddsTenantIndexAndLeadsCompositeIndex(): void
    {
        $metadata = $this->tenantAwareMetadata('tenant_id', ['name', 'tenant_id']);

        $this->listenerFor($metadata, new TenantMetadataListener());

        $indexes = $metadata->table['indexes'] ?? [];
        $this->assertIsArray($indexes);

        // The composite index now leads with tenant_id.
        $this->assertArrayHasKey('idx_item_name_tenant', $indexes);
        $composite = $indexes['idx_item_name_tenant'];
        $this->assertIsArray($composite);
        $this->assertSame(['tenant_id', 'name'], $composite['columns']);

        $this->assertSame(1, $this->standaloneIndexes($indexes, 'tenant_id'));
    }

    public function testConfiguredColumnRenamesTheJoinColumn(): void
    {
        $metadata = $this->tenantAwareMetadata('tenant_id', ['name', 'company_id']);

        $this->listenerFor($metadata, new TenantMetadataListener('company_id', false));

        $mapping = $metadata->getAssociationMapping('tenant');
        $this->assertInstanceOf(ManyToOneAssociationMapping::class, $mapping);
        $joinColumn = $mapping->joinColumns[0];
        $this->assertSame('company_id', $joinColumn->name);
        $this->assertFalse($joinColumn->nullable);
        $this->assertSame('CASCADE', $joinColumn->onDelete);

        $indexes = $metadata->table['indexes'] ?? [];
        $this->assertIsArray($indexes);
        $composite = $indexes['idx_item_name_tenant'] ?? null;
        $this->assertIsArray($composite);
        $this->assertSame(['company_id', 'name'], $composite['columns']);
        $this->assertSame(1, $this->standaloneIndexes($indexes, 'company_id'));
    }

    public function testEntityOverrideWinsOverConfiguredColumn(): void
    {
        $metadata = $this->tenantAwareMetadata('owner_id', []);

        $this->listenerFor($metadata, new TenantMetadataListener('company_id', false));

        $this->assertSame('owner_id', $metadata->getSingleAssociationJoinColumnName('tenant'));
    }

    public function testKeepsIndexesAsDeclaredWhenLeadingIsDisabled(): void
    {
        $metadata = $this->tenantAwareMetadata('tenant_id', ['due', 'status']);
        $metadata->table['uniqueConstraints'] = [
            'uniq_item_name' => [
                'columns' => ['name', 'tenant_id'],
            ],
        ];

        $this->listenerFor($metadata, new TenantMetadataListener(leadIndexes: false));

        $this->assertSame(['due', 'status'], $metadata->table['indexes']['idx_item_name_tenant']['columns'] ?? null);
        $this->assertSame(['name', 'tenant_id'], $metadata->table['uniqueConstraints']['uniq_item_name']['columns'] ?? null);

        // The tenant column is still indexed on its own.
        $indexes = $metadata->table['indexes'] ?? [];
        $this->assertIsArray($indexes);
        $this->assertSame(1, $this->standaloneIndexes($indexes, 'tenant_id'));
    }

    public function testIgnoresNonTenantAwareEntities(): void
    {
        $metadata = new ClassMetadata(stdClass::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        $metadata->setPrimaryTable([
            'name' => 'plain',
        ]);

        $this->listenerFor($metadata, new TenantMetadataListener());

        $this->assertArrayNotHasKey('indexes', $metadata->table);
    }

    /**
     * @param list<string> $indexColumns
     *
     * @return ClassMetadata<TenantAwareItem>
     */
    private function tenantAwareMetadata(string $joinColumn, array $indexColumns): ClassMetadata
    {
        $metadata = new ClassMetadata(TenantAwareItem::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        $metadata->mapManyToOne([
            'fieldName' => 'tenant',
            'targetEntity' => TenantInterface::class,
            'joinColumns' => [[
                'name' => $joinColumn,
                'referencedColumnName' => 'id',
                'nullable' => true,
                'onDelete' => 'CASCADE',
            ]],
        ]);
        $metadata->setPrimaryTable([
            'name' => 'tenant_aware_item',
            'indexes' => $indexColumns === [] ? [] : [
                'idx_item_name_tenant' => [
                    'columns' => $indexColumns,
                ],
            ],
        ]);

        return $metadata;
    }

    /**
     * @param array<mixed> $indexes
     */
    private function standaloneIndexes(array $indexes, string $column): int
    {
        $standalone = 0;

        foreach ($indexes as $definition) {
            if (is_array($definition) && ($definition['columns'] ?? null) === [$column]) {
                ++$standalone;
            }
        }

        return $standalone;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function listenerFor(ClassMetadata $metadata, TenantMetadataListener $listener): void
    {
        $event = self::createStub(LoadClassMetadataEventArgs::class);
        $event->method('getClassMetadata')->willReturn($metadata);

        $listener->loadClassMetadata($event);
    }
}
