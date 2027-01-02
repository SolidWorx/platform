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

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\NotificationBundle\Visibility\AudienceResolver;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\EncryptedStringType;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function str_contains;

/**
 * Boots an in-memory SQLite EntityManager mapped for the Notification entities, with the schema created.
 */
abstract class NotificationOrmTestCase extends TestCase
{
    /**
     * @param list<string> $extraPaths additional entity directories to map
     */
    protected function createEntityManager(array $extraPaths = []): EntityManagerInterface
    {
        foreach ([
            UlidType::NAME => UlidType::class,
            EncryptedStringType::NAME => EncryptedStringType::class,
        ] as $name => $class) {
            if (! Type::hasType($name)) {
                Type::addType($name, $class);
            }
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../src/Bundle/Notification/Entity', ...$extraPaths], isDevMode: true);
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

    protected function createRepository(EntityManagerInterface $entityManager, bool $multiTenancyEnabled = true): NotificationRepository
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager);

        return new NotificationRepository($registry, new AudienceResolver(), $multiTenancyEnabled);
    }

    /**
     * A user whose ULID embeds the given join time.
     */
    protected function createUser(string $joinedAt = '2026-01-01'): UserInterface
    {
        // Nudge the join time by seconds until the binary ULID has no NUL byte (SQLite truncates at NUL).
        $time = new DateTimeImmutable($joinedAt);
        do {
            $id = new Ulid(Ulid::generate($time));
            $time = $time->modify('+1 second');
        } while (str_contains($id->toBinary(), "\0"));

        $user = self::createStub(UserInterface::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }
}
