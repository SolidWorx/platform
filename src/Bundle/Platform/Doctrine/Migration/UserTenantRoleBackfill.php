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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\Migration;

use Doctrine\DBAL\Connection;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use function sprintf;

/**
 * The data half of the migration that adds `role` to the membership table: workspaces that exist
 * already get an owner.
 *
 * The column itself is `role VARCHAR(64) NOT NULL DEFAULT 'member'`, so every existing membership
 * starts as a member. Run this right after adding it to make the first member of each workspace
 * (the one who created it) its owner:
 *
 *     public function up(Schema $schema): void
 *     {
 *         $this->addSql("ALTER TABLE platform_user_tenant ADD role VARCHAR(64) DEFAULT 'member' NOT NULL");
 *         $this->addSql("ALTER TABLE platform_user_tenant ADD deactivated_at DATETIME DEFAULT NULL");
 *         $this->addSql(UserTenantRoleBackfill::sql());
 *     }
 *
 * The statement is plain SQL that PostgreSQL, MySQL, MariaDB and SQLite all run. The inner derived
 * table is what lets MySQL update a table it also reads. Workspaces that already have an owner are
 * left as they are, so running it again changes nothing.
 */
final class UserTenantRoleBackfill
{
    /**
     * @param string $owner the highest of `platform.multi_tenancy.roles`
     */
    public static function sql(string $table = UserTenant::TABLE_NAME, string $owner = 'owner'): string
    {
        $quotedOwner = "'" . str_replace("'", "''", $owner) . "'";

        return sprintf(
            'UPDATE %1$s SET role = %2$s WHERE id IN (SELECT id FROM (SELECT candidate.id AS id FROM %1$s candidate WHERE NOT EXISTS (SELECT 1 FROM %1$s earlier WHERE earlier.tenant_id = candidate.tenant_id AND (earlier.created_at < candidate.created_at OR (earlier.created_at = candidate.created_at AND earlier.id < candidate.id))) AND NOT EXISTS (SELECT 1 FROM %1$s held WHERE held.tenant_id = candidate.tenant_id AND held.role = %2$s)) AS first_members)',
            $table,
            $quotedOwner,
        );
    }

    public static function run(Connection $connection, string $table = UserTenant::TABLE_NAME, string $owner = 'owner'): int
    {
        return (int) $connection->executeStatement(self::sql($table, $owner));
    }
}
