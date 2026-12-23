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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\CoversNothing;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use function array_filter;
use function array_values;
use function str_contains;

/**
 * The upgrade path for an application that already has users and tenants: the new timezone,
 * locale and preferences columns are added to populated tables, and the rows keep working.
 *
 * Runs on in-memory SQLite, or on the database in `PLATFORM_TEST_DATABASE_URL` (CI runs it on
 * MySQL and PostgreSQL), so the generated "migration" is checked on each.
 */
#[CoversNothing]
final class UserPreferencesSchemaTest extends TenantOrmTestCase
{
    public function testTheColumnsAreAddedToPopulatedTablesWithoutLosingRows(): void
    {
        $entityManager = $this->createTenantEntityManager();
        $connection = $entityManager->getConnection();

        $tenant = $this->persistTenant($entityManager, 'Existing tenant');
        $this->persistUser($entityManager, 'existing@example.com', $tenant);
        $entityManager->flush();

        // Put the tables back the way an application built before this feature has them.
        $connection->executeStatement('ALTER TABLE ' . $this->table($entityManager, User::class) . ' DROP COLUMN timezone');
        $connection->executeStatement('ALTER TABLE ' . $this->table($entityManager, User::class) . ' DROP COLUMN locale');
        $connection->executeStatement('ALTER TABLE ' . $this->table($entityManager, User::class) . ' DROP COLUMN preferences');
        $connection->executeStatement('ALTER TABLE ' . $this->table($entityManager, Tenant::class) . ' DROP COLUMN timezone');
        $connection->executeStatement('ALTER TABLE ' . $this->table($entityManager, Tenant::class) . ' DROP COLUMN week_start');
        $entityManager->clear();

        // This is what the application's generated migration contains.
        $statements = $this->updateStatements($entityManager);
        $added = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'ADD') && (str_contains($sql, 'timezone') || str_contains($sql, 'locale') || str_contains($sql, 'preferences') || str_contains($sql, 'week_start')));

        // MySQL adds all columns of a table in one statement, other databases use one per column.
        self::assertNotSame([], $added, 'The user and tenant columns are added.');

        foreach ($statements as $sql) {
            $connection->executeStatement($sql);
        }

        self::assertSame([], $this->updateStatements($entityManager), 'The schema matches the mapping after the migration.');

        // The row survived, with the new columns empty, so every fallback applies.
        $reloaded = $this->findUser($entityManager);
        self::assertInstanceOf(User::class, $reloaded);
        self::assertNull($reloaded->getTimezone());
        self::assertNull($reloaded->getLocale());
        self::assertSame([], $reloaded->getPreferences());
        self::assertNull($this->findTenant($entityManager)->getWeekStart());

        // And the new columns work.
        $reloaded->setTimezone('Europe/Amsterdam')->setLocale('nl')->setPreferences([
            'digest' => false,
            'time_format' => '12',
            'week_start' => 'sunday',
        ]);
        $this->findTenant($entityManager)->setTimezone('Asia/Tokyo')->setWeekStart(WeekStart::Saturday);
        $entityManager->flush();
        $entityManager->clear();

        $again = $this->findUser($entityManager);
        self::assertInstanceOf(User::class, $again);
        self::assertSame('Europe/Amsterdam', $again->getTimezone());
        self::assertSame('nl', $again->getLocale());
        // MySQL does not keep the order of JSON keys.
        self::assertArraysAreIdenticalIgnoringOrder([
            'digest' => false,
            'time_format' => '12',
            'week_start' => 'sunday',
        ], $again->getPreferences());
        self::assertSame('Asia/Tokyo', $this->findTenant($entityManager)->getTimezone());
        self::assertSame(WeekStart::Saturday, $this->findTenant($entityManager)->getWeekStart());
    }

    private function findUser(EntityManagerInterface $entityManager): ?User
    {
        $user = $entityManager->createQuery('SELECT u FROM ' . User::class . ' u WHERE u.email = :email')
            ->setParameter('email', 'existing@example.com')
            ->getOneOrNullResult();

        return $user instanceof User ? $user : null;
    }

    private function findTenant(EntityManagerInterface $entityManager): Tenant
    {
        $tenant = $entityManager->createQuery('SELECT t FROM ' . Tenant::class . ' t')->getSingleResult();
        self::assertInstanceOf(Tenant::class, $tenant);

        return $tenant;
    }

    /**
     * @return list<string>
     */
    private function updateStatements(EntityManagerInterface $entityManager): array
    {
        $schemaTool = new SchemaTool($entityManager);

        return array_values($schemaTool->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata()));
    }

    /**
     * @param class-string $class
     */
    private function table(EntityManagerInterface $entityManager, string $class): string
    {
        return $entityManager->getConnection()->getDatabasePlatform()->quoteSingleIdentifier($entityManager->getClassMetadata($class)->getTableName());
    }
}
