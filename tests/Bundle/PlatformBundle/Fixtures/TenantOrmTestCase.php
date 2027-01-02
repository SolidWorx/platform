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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Id\AssignedGenerator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\SoftDeleteable\Filter\SoftDeleteableFilter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\DeletedByListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\SoftDeletableMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\EncryptedStringType;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SecurityActorProvider;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;
use Throwable;
use function getenv;
use function is_string;
use function str_contains;

/**
 * Base test case that boots an EntityManager mapped for the platform's tenant, user and membership
 * entities and {@see TenantAwareItem}, with the tenant filter registered.
 *
 * It uses an in-memory SQLite database, or the database in `PLATFORM_TEST_DATABASE_URL` (for
 * example `mysql://root@127.0.0.1/platform_test` or `postgresql://postgres@127.0.0.1/platform_test`),
 * so the tenant filter can be checked against every platform's ULID storage.
 */
abstract class TenantOrmTestCase extends TestCase
{
    private ?EntityManagerInterface $entityManager = null;

    /**
     * Adds Gedmo's soft delete and blameable listeners, as the bundle registers them. They must come before
     * any listener of the test that reacts to what they did, so call this first when building the manager.
     * Does nothing when they are there already.
     */
    protected function addSoftDeleteListeners(EventManager $eventManager, ?Security $security = null, ?ClockInterface $clock = null): void
    {
        foreach ($eventManager->getAllListeners() as $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof SoftDeletableMetadataListener) {
                    return;
                }
            }
        }

        $security ??= self::createStub(Security::class);
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturnCallback(fn (): ?EntityManagerInterface => $this->entityManager);

        $softDelete = new SoftDeletableMetadataListener($clock ?? new MockClock());
        $deletedBy = new DeletedByListener(new SecurityActorProvider($security, $registry));

        $eventManager->addEventListener([Events::loadClassMetadata, Events::onFlush, Events::postFlush], $softDelete);
        $eventManager->addEventListener([Events::loadClassMetadata, Events::onFlush, Events::prePersist, 'postSoftDelete'], $deletedBy);
    }

    /**
     * A new connection to the test database. In memory on SQLite, so there each one is a database of its own.
     */
    protected function openConnection(?Configuration $config = null): Connection
    {
        $url = getenv('PLATFORM_TEST_DATABASE_URL');
        $params = is_string($url) && $url !== '' ? new DsnParser([
            'mysql' => 'pdo_mysql',
            'postgresql' => 'pdo_pgsql',
        ])->parse($url) : [
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ];

        return DriverManager::getConnection($params, $config);
    }

    protected function createTenantEntityManager(?EventManager $eventManager = null, ?TenantMetadataListener $metadataListener = null): EntityManagerInterface
    {
        foreach ([
            UlidType::NAME => UlidType::class,
            EncryptedStringType::NAME => EncryptedStringType::class,
        ] as $name => $class) {
            if (! Type::hasType($name)) {
                Type::addType($name, $class);
            }
        }

        EncryptedStringType::setKey(static fn (): string => 'test-key');

        $eventManager ??= new EventManager();
        $this->addSoftDeleteListeners($eventManager);

        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(TenantInterface::class, Tenant::class, []);
        $resolver->addResolveTargetEntity(UserInterface::class, User::class, []);
        $resolver->addResolveTargetEntity(UserTenantInterface::class, UserTenant::class, []);
        $eventManager->addEventSubscriber($resolver);
        $eventManager->addEventListener([Events::loadClassMetadata], $metadataListener ?? new TenantMetadataListener());

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/Entity', __DIR__ . '/../../../../src/Bundle/Platform/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $config->addFilter(TenantFilter::NAME, TenantFilter::class);
        $config->addFilter(SoftDeletableInterface::FILTER, SoftDeleteableFilter::class);

        $connection = $this->openConnection($config);

        $entityManager = new EntityManager($connection, $config, $eventManager);

        // Ids are assigned by the tests (see ulid()), so the generators must not replace them.
        foreach ([Tenant::class, User::class] as $class) {
            $metadata = $entityManager->getClassMetadata($class);
            $metadata->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_NONE);
            $metadata->setIdGenerator(new AssignedGenerator());
        }

        // On by default in an application: the bundle registers the filter enabled.
        $entityManager->getFilters()->enable(SoftDeletableInterface::FILTER);
        $this->entityManager = $entityManager;

        $schemaTool = new SchemaTool($entityManager);
        $classes = $entityManager->getMetadataFactory()->getAllMetadata();

        if (! $connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $schemaTool->dropSchema($classes);
        }

        $schemaTool->createSchema($classes);

        return $entityManager;
    }

    /**
     * Asserts the attempt throws the exception, and returns it for further assertions.
     *
     * @template T of Throwable
     *
     * @param class-string<T> $exception
     *
     * @return T
     */
    protected static function assertThrows(string $exception, callable $attempt, string $message = ''): Throwable
    {
        try {
            $attempt();
        } catch (Throwable $thrown) {
            self::assertInstanceOf($exception, $thrown, $message);

            return $thrown;
        }

        self::fail($message !== '' ? $message : 'Expected ' . $exception . ' to be thrown.');
    }

    /**
     * A registry that hands every repository the given entity manager.
     */
    protected function createRegistry(EntityManagerInterface $entityManager): ManagerRegistry
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager);

        return $registry;
    }

    protected function persistMembership(EntityManagerInterface $entityManager, UserInterface $user, TenantInterface $tenant, string $role, bool $deactivated = false): UserTenant
    {
        $membership = new UserTenant($user, $tenant, $role);

        if ($deactivated) {
            $membership->deactivate();
        }

        $entityManager->persist($membership);

        return $membership;
    }

    protected function persistTenant(EntityManagerInterface $entityManager, string $name = 'Tenant'): Tenant
    {
        $tenant = new Tenant($name);
        new ReflectionProperty($tenant, 'id')->setValue($tenant, $this->ulid());
        $entityManager->persist($tenant);

        return $tenant;
    }

    protected function persistUser(EntityManagerInterface $entityManager, string $email, TenantInterface ...$tenants): User
    {
        $user = new User();
        new ReflectionProperty($user, 'id')->setValue($user, $this->ulid());
        $user->setEmail($email);
        $entityManager->persist($user);

        foreach ($tenants as $tenant) {
            $entityManager->persist(new UserTenant($user, $tenant));
        }

        return $user;
    }

    /**
     * Generates a ULID whose binary form contains no NUL byte.
     *
     * Symfony's ULID type stores ULIDs as 16-byte binary on SQLite but binds them as strings, which
     * SQLite truncates at the first NUL byte. Avoiding NUL bytes keeps the functional tests
     * deterministic without altering the production storage format.
     */
    protected function ulid(): Ulid
    {
        do {
            $ulid = new Ulid();
        } while (str_contains($ulid->toBinary(), "\0"));

        return $ulid;
    }
}
