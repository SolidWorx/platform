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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\Filter;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Symfony\Component\Uid\Ulid;
use function bin2hex;
use function sprintf;
use function strtoupper;

/**
 * Restricts queries to the tenant currently in scope:
 *
 * - a {@see TenantAwareInterface} entity to the rows of that tenant;
 * - the user entity to the members of that tenant, so one tenant never lists another's users.
 *
 * Enable it with {@see self::enableFor()}, never with `enable()` and `setParameter()` directly: the
 * tenant id has to be bound in the form this filter expects, and the user constraint needs the
 * membership mapping. With no tenant in scope the filter is disabled and constrains nothing.
 */
final class TenantFilter extends SQLFilter
{
    public const string NAME = 'tenant';

    /**
     * Holds the tenant id as 32 uppercase hex digits: the one form every platform can compare
     * against without binding binary data into the SQL (see {@see self::matches()}).
     */
    public const string PARAMETER = 'tenant_id';

    /**
     * @var array{table: string, user_column: string, tenant_column: string, user_class: string}|null
     */
    private ?array $membership = null;

    public static function enableFor(EntityManagerInterface $entityManager, Ulid $tenantId): void
    {
        $filter = $entityManager->getFilters()->enable(self::NAME);

        if (! $filter instanceof self) {
            return;
        }

        $filter->setParameter(self::PARAMETER, strtoupper(bin2hex($tenantId->toBinary())));

        $metadata = $entityManager->getClassMetadata(UserTenantInterface::class);
        $platform = $entityManager->getConnection()->getDatabasePlatform();
        $quoteStrategy = $entityManager->getConfiguration()->getQuoteStrategy();

        $filter->membership = [
            'table' => $quoteStrategy->getTableName($metadata, $platform),
            'user_column' => $metadata->getSingleAssociationJoinColumnName('user'),
            'tenant_column' => $metadata->getSingleAssociationJoinColumnName('tenant'),
            'user_class' => $metadata->getAssociationTargetClass('user'),
        ];
    }

    /**
     * @param string $targetTableAlias
     * @param ClassMetadata<object> $targetEntity
     */
    #[Override]
    public function addFilterConstraint(ClassMetadata $targetEntity, $targetTableAlias): string
    {
        if (! $this->hasParameter(self::PARAMETER)) {
            return '';
        }

        if ($targetEntity->reflClass?->implementsInterface(TenantAwareInterface::class) === true && $targetEntity->hasAssociation('tenant')) {
            return $this->matches(sprintf('%s.%s', $targetTableAlias, $targetEntity->getSingleAssociationJoinColumnName('tenant')));
        }

        if ($this->membership !== null && $targetEntity->rootEntityName === $this->membership['user_class']) {
            return sprintf(
                '%s.%s IN (SELECT %s FROM %s WHERE %s)',
                $targetTableAlias,
                $targetEntity->getSingleIdentifierColumnName(),
                $this->membership['user_column'],
                $this->membership['table'],
                $this->matches($this->membership['tenant_column']),
            );
        }

        return '';
    }

    /**
     * Compares a ULID column with the tenant id, as each platform stores the ULID type.
     *
     * Binding the binary form instead is not portable: SQLFilter quotes parameters as strings,
     * which the PostgreSQL driver cannot do for binary data, and SQLite truncates them at the first
     * NUL byte. The literal is decoded rather than the column encoded wherever possible, so the
     * comparison stays sargable and keeps using the index on the column.
     */
    private function matches(string $column): string
    {
        $tenantId = $this->getParameter(self::PARAMETER);
        $platform = $this->getConnection()->getDatabasePlatform();

        return match (true) {
            // Native uuid column; PostgreSQL accepts the 32 hex digits without hyphens.
            $platform instanceof PostgreSQLPlatform => sprintf('%s = %s', $column, $tenantId),
            // BINARY(16) column; UNHEX() on a literal is folded to a constant.
            $platform instanceof AbstractMySQLPlatform => sprintf('%s = UNHEX(%s)', $column, $tenantId),
            // SQLite has no hex decoder before 3.41, so the column is encoded instead.
            default => sprintf('HEX(%s) = %s', $column, $tenantId),
        };
    }
}
