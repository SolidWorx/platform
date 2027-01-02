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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Kms;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Doctrine\Migration\EncryptTwoFactorSecrets;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Kms\ColumnEncrypter;
use SolidWorx\Platform\PlatformBundle\Model\User as UserModel;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Kms\KmsOrmTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;
use function is_resource;
use function stream_get_contents;

/**
 * A copy of the database does not hold the secrets, and people keep their authenticator app.
 */
#[CoversClass(EncryptTwoFactorSecrets::class)]
#[CoversClass(UserModel::class)]
#[UsesClass(ColumnEncrypter::class)]
#[RequiresPhpExtension('sodium')]
final class EncryptTwoFactorSecretsTest extends KmsOrmTestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXP';

    private EntityManagerInterface $em;

    /**
     * @var non-empty-string
     */
    private string $table;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->em = $this->createKmsEntityManager(__DIR__ . '/../Fixtures/Kms/Entity');
        $table = $this->em->getClassMetadata(User::class)->getTableName();
        self::assertNotSame('', $table);
        $this->table = $table;
    }

    public function testASecretIsEncryptedInTheDatabase(): void
    {
        $user = $this->persistUser($this->em, 'ada@example.com');
        $user->setTotpSecret(self::SECRET);
        $user->setEmailAuthCode('123456');

        $this->em->flush();

        foreach ([
            'totp_secret' => self::SECRET,
            'auth_code' => '123456',
        ] as $column => $plain) {
            $stored = $this->stored($column);
            self::assertNotSame('', $stored);
            self::assertStringNotContainsString($plain, $stored);
        }

        self::assertSame(self::SECRET, $this->secretOf($user));
    }

    /**
     * MySQL keeps the changes to a table when a migration fails, so the next run starts halfway.
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testASecretFromBeforeKeepsWorking(bool $stoppedHalfway): void
    {
        $with = $this->persistUser($this->em, 'ada@example.com');
        $without = $this->persistUser($this->em, 'bob@example.com');
        $disabled = $this->persistUser($this->em, 'eve@example.com');
        $this->em->flush();
        $this->makeColumnsPlain();
        $connection = $this->em->getConnection();
        $connection->executeStatement("UPDATE {$this->table} SET totp_secret = '" . self::SECRET . "', auth_code = '123456' WHERE email = 'ada@example.com'");
        $connection->executeStatement("UPDATE {$this->table} SET totp_secret = '' WHERE email = 'eve@example.com'");

        if ($stoppedHalfway) {
            $this->migrateColumns($this->migration());
        }

        $this->migrate();

        self::assertSame(self::SECRET, $this->secretOf($with));
        self::assertNull($this->secretOf($without));
        self::assertNull($this->secretOf($disabled));
        self::assertStringNotContainsString(self::SECRET, $this->stored('totp_secret'));
        self::assertFalse($connection->createSchemaManager()->introspectTableByUnquotedName($this->table)->hasColumn('totp_secret_encrypted'));

        // Nothing is left to do.
        $this->migrate();
        self::assertSame(self::SECRET, $this->secretOf($with));
    }

    public function testADryRunChangesNothing(): void
    {
        $this->persistUser($this->em, 'ada@example.com');
        $this->em->flush();
        $this->makeColumnsPlain();

        $migration = $this->migration();
        $schema = $this->em->getConnection()->createSchemaManager()->introspectSchema();
        $migration->up($schema);
        $migration->postUp($schema);

        self::assertFalse($this->em->getConnection()->createSchemaManager()->introspectTableByUnquotedName($this->table)->hasColumn('totp_secret_encrypted'));
    }

    private function migrate(): void
    {
        $migration = $this->migration();
        $migration->postUp($this->migrateColumns($migration));
    }

    /**
     * What Doctrine does with up(): its own SQL first, then the changes to the schema.
     */
    private function migrateColumns(EncryptTwoFactorSecrets $migration): Schema
    {
        $connection = $this->em->getConnection();
        $manager = $connection->createSchemaManager();
        $from = $manager->introspectSchema();
        $to = clone $from;
        $migration->up($to);

        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }

        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($manager->createComparator()->compareSchemas($from, $to)) as $sql) {
            $connection->executeStatement($sql);
        }

        return $to;
    }

    private function migration(): EncryptTwoFactorSecrets
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->em);
        $connection = $this->em->getConnection();

        return new class($connection, new NullLogger(), $this->em, new ColumnEncrypter($registry), new DataKeyStore($connection, new Container(), 'platform', 'app', 'secret'), User::class) extends EncryptTwoFactorSecrets {
        };
    }

    private function makeColumnsPlain(): void
    {
        foreach ([
            'totp_secret' => 64,
            'auth_code' => 45,
        ] as $column => $length) {
            $this->em->getConnection()->executeStatement("ALTER TABLE {$this->table} DROP COLUMN {$column}");
            $this->em->getConnection()->executeStatement("ALTER TABLE {$this->table} ADD COLUMN {$column} VARCHAR({$length}) DEFAULT NULL");
        }
    }

    private function secretOf(User $user): ?string
    {
        $this->em->clear();

        return $this->em->find(User::class, $user->getId())?->getTotpAuthenticationConfiguration()?->getSecret();
    }

    private function stored(string $column): string
    {
        $value = $this->em->getConnection()->fetchOne("SELECT {$column} FROM {$this->table} WHERE email = 'ada@example.com'");
        $value = is_resource($value) ? stream_get_contents($value) : $value;
        self::assertIsString($value);

        return $value;
    }
}
