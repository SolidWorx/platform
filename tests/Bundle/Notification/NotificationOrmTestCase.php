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

namespace SolidWorx\Platform\Tests\Bundle\Notification;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function str_contains;

/**
 * Boots an in-memory SQLite EntityManager mapped for the Notification entities, with the schema created.
 */
abstract class NotificationOrmTestCase extends TestCase
{
    protected function createEntityManager(): EntityManagerInterface
    {
        if (! Type::hasType(UlidType::NAME)) {
            Type::addType(UlidType::NAME, UlidType::class);
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../src/Bundle/Notification/Entity'], isDevMode: true);
        $config->enableNativeLazyObjects(nativeLazyObjects: true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy());

        $entityManager = new EntityManager(DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ], $config), $config);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }

    /**
     * A ULID whose binary form has no NUL byte (SQLite truncates bound binary strings at NUL).
     */
    protected function ulid(): Ulid
    {
        do {
            $ulid = new Ulid();
        } while (str_contains($ulid->toBinary(), "\0"));

        return $ulid;
    }
}
