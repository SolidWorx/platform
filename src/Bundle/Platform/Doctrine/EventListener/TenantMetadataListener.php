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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\EventListener;

use const PHP_EOL;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Doctrine\ORM\Mapping\MappingException;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function crc32;
use function dechex;
use function implode;
use function in_array;
use function sprintf;
use function strtoupper;

/**
 * Enforces tenant mapping conventions on every {@see TenantAwareInterface} entity:
 *
 *  - the tenant join column takes the name and nullability set in
 *    `platform.multi_tenancy.tenant_column`, unless the entity overrides the association itself;
 *  - a standalone index on the tenant column is added when none exists, so tenant-scoped
 *    queries are always indexed without per-entity boilerplate;
 *  - any composite index or unique constraint that includes the tenant column is reordered so
 *    it is the leading column, which is optimal for tenant-scoped lookups.
 *
 * Reordering index columns is safe: column order is a read-time optimization and does not affect
 * uniqueness semantics (a unique constraint is defined over the set of columns).
 */
#[AsDoctrineListener(event: Events::loadClassMetadata)]
final readonly class TenantMetadataListener
{
    private const string ASSOCIATION = 'tenant';

    /**
     * The join column name declared by {@see \SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait}.
     */
    private const string DEFAULT_COLUMN = 'tenant_id';

    public function __construct(
        #[Autowire(param: 'solidworx_platform.multi_tenancy.tenant_column.name')]
        private string $columnName = self::DEFAULT_COLUMN,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.tenant_column.nullable')]
        private bool $nullable = true,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();

        if ($metadata->reflClass?->implementsInterface(TenantAwareInterface::class) !== true) {
            return;
        }

        if (! $metadata->hasAssociation(self::ASSOCIATION)) {
            return;
        }

        $this->configureJoinColumn($metadata);

        // A mapped superclass has no table of its own. Each entity extending it gets this event too
        // and indexes its own table; an index added here would be named after the superclass and
        // inherited by every one of them under that name.
        if ($metadata->isMappedSuperclass) {
            return;
        }

        $globallyUniqueFields = [];

        foreach ($metadata->getFieldNames() as $fieldName) {
            try {
                $field = $metadata->getFieldMapping($fieldName);
            } catch (MappingException) {
                continue;
            }

            if ($field->unique === true) {
                if (! ($field->options['forceUnique'] ?? false)) {
                    throw new LogicException(sprintf(
                        'The "%s" entity has a unique constraint on the "%s" field but it is a tenant-scoped entity. ' . PHP_EOL
                        . 'This will cause the field to be globally unique instead of unique per tenant. ' . PHP_EOL . PHP_EOL
                        . 'If this is the intended behaviour, set the "forceUnique" option to true on the field mapping ' . PHP_EOL . '(E.G `#[ORM\Column(unique: true, options: [\'forceUnique\' => true])]`). ' . PHP_EOL . PHP_EOL
                        . 'Otherwise, remove the unique constraint from the field and add a #[ORM\UniqueConstraint()] attribute to the entity class.',
                        $metadata->getName(),
                        $fieldName,
                    ));
                }

                $globallyUniqueFields[] = $fieldName;
            }
        }

        $column = $metadata->getSingleAssociationJoinColumnName(self::ASSOCIATION);

        $indexes = $this->definitions($metadata->table['indexes'] ?? []);
        $uniqueConstraints = $this->definitions($metadata->table['uniqueConstraints'] ?? []);

        foreach ($indexes as $name => $definition) {
            $indexes[$name]['columns'] = $this->lead($definition['columns'] ?? [], $column);
        }

        foreach ($uniqueConstraints as $name => $definition) {
            $columns = $definition['columns'] ?? [];

            if (count($columns) === 1 && in_array($columns[0], $globallyUniqueFields, strict: true)) {
                continue;
            }

            $uniqueConstraints[$name]['columns'] = $this->lead($definition['columns'] ?? [], $column);
        }

        if (! $this->hasStandaloneIndex($indexes, $column)) {
            $hash = implode('', array_map(static fn (string $column): string => dechex(crc32($column)), [$metadata->getTableName(), $column]));

            $indexName = sprintf('idx_%s', $hash);
            $indexes[strtoupper($indexName)] = [
                'columns' => [$column],
            ];
        }

        $metadata->setPrimaryTable([
            'indexes' => $indexes,
            'uniqueConstraints' => $uniqueConstraints,
        ]);
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function configureJoinColumn(ClassMetadata $metadata): void
    {
        $mapping = $metadata->getAssociationMapping(self::ASSOCIATION);

        // An association inherited from a parent entity was configured on the parent already.
        if (! $mapping instanceof ManyToOneAssociationMapping || $mapping->inherited !== null) {
            return;
        }

        $joinColumn = $mapping->joinColumns[0];

        // A name other than the trait's means the entity overrides the association itself.
        if ($joinColumn->name !== self::DEFAULT_COLUMN) {
            return;
        }

        if ($this->columnName === self::DEFAULT_COLUMN && $joinColumn->nullable === $this->nullable) {
            return;
        }

        $metadata->setAssociationOverride(self::ASSOCIATION, [
            'joinColumns' => [[
                'name' => $this->columnName,
                'referencedColumnName' => $joinColumn->referencedColumnName,
                'nullable' => $this->nullable,
                'onDelete' => $joinColumn->onDelete,
            ]],
        ]);
    }

    /**
     * @param list<string> $columns
     *
     * @return list<string>
     */
    private function lead(array $columns, string $column): array
    {
        if ($columns === [] || $columns[0] === $column) {
            return $columns;
        }

        if (in_array($column, $columns, strict: true)) {
            // Index already contains the column, but not as the leading column. Remove it so we can re-add it to the front.
            $columns = array_filter($columns, static fn (string $c): bool => $c !== $column);
        }

        return array_merge([$column], array_values(array_filter($columns, static fn (string $c): bool => $c !== $column)));
    }

    /**
     * @param array<string, array{columns: list<string>}> $indexes
     */
    private function hasStandaloneIndex(array $indexes, string $column): bool
    {
        $columnSets = array_map(static fn (array $definition): array => $definition['columns'] ?? [], $indexes);

        return in_array([$column], $columnSets, strict: true);
    }

    /**
     * Doctrine types index and unique constraint definitions as its `IndexMapping` alias, which
     * PHPStan cannot resolve outside ClassMetadata.
     *
     * @return array<string, array{columns: list<string>}>
     */
    private function definitions(mixed $definitions): array
    {
        assert(is_array($definitions));

        /** @var array<string, array{columns: list<string>}> $definitions */
        return $definitions;
    }
}
