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
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Override;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\Kms\ColumnEncrypter;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;
use function sprintf;

/**
 * Encrypts the two-factor secrets that are in the database, so that nobody has to set up their app again.
 * Extend it in the application and register that class as a service:
 *
 *     final class Version20270102120000 extends EncryptTwoFactorSecrets
 *     {
 *     }
 *
 * Each value is first written encrypted to a column of its own. The column with the plain text goes only when
 * that is done. Running it again after a failure continues where it stopped.
 */
abstract class EncryptTwoFactorSecrets extends AbstractMigration
{
    private const array FIELDS = ['totpSecret', 'authCode'];

    private const string SUFFIX = '_encrypted';

    /**
     * @param class-string<User> $userClass
     */
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly ColumnEncrypter $columns,
        #[Autowire(service: 'key_management.store')]
        private readonly DataKeyStore $dataKeys,
        #[Autowire(param: 'solidworx_platform.models.user')]
        private readonly string $userClass,
    ) {
        parent::__construct($connection, $logger);
    }

    #[Override]
    public function getDescription(): string
    {
        return 'Encrypt the two-factor secrets of users';
    }

    #[Override]
    public function isTransactional(): bool
    {
        // These commit by themselves when a table changes.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    #[Override]
    public function up(Schema $schema): void
    {
        if (! $schema->hasTable(DataKeyStore::DEFAULT_TABLE)) {
            foreach ($this->dataKeys->configureSchema(Schema::editor()->create(), static fn (): bool => true)->toSql($this->platform) as $sql) {
                $this->addSql($sql);
            }
        }

        $metadata = $this->entityManager->getClassMetadata($this->userClass);
        $types = $this->columnTypes($metadata);

        foreach (self::FIELDS as $field) {
            $column = $metadata->getColumnName($field);

            if (isset($types[$column . self::SUFFIX]) || ($types[$column] ?? null) === Types::BLOB) {
                continue;
            }

            $this->addSql(sprintf(
                'ALTER TABLE %s ADD %s %s DEFAULT NULL',
                $this->tableName($metadata),
                $column . self::SUFFIX,
                $this->platform->getBlobTypeDeclarationSQL([]),
            ));
        }
    }

    #[Override]
    public function postUp(Schema $schema): void
    {
        $metadata = $this->entityManager->getClassMetadata($this->userClass);
        $table = $this->tableName($metadata);
        $id = $metadata->getSingleIdentifierColumnName();
        // Read from the database: a dry run has not added the columns.
        $types = $this->columnTypes($metadata);

        foreach (self::FIELDS as $field) {
            $column = $metadata->getColumnName($field);
            $encrypted = $column . self::SUFFIX;

            if (! isset($types[$encrypted])) {
                continue;
            }

            if (isset($types[$column])) {
                // An empty value means that the factor is off, as null does.
                foreach ($this->connection->fetchAllAssociative(sprintf("SELECT %s AS id, %s AS plain FROM %s WHERE %s <> '' AND %s IS NULL", $id, $column, $table, $column, $encrypted)) as $row) {
                    $this->connection->executeStatement(
                        sprintf('UPDATE %s SET %s = ? WHERE %s = ?', $table, $encrypted, $id),
                        [$this->columns->encrypt($this->userClass, $field, $row['plain']), $row['id']],
                        [ParameterType::BINARY, ParameterType::STRING],
                    );
                }

                $this->connection->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }

            $this->connection->executeStatement(sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $table, $encrypted, $column));
        }
    }

    /**
     * @param ClassMetadata<User> $metadata
     */
    private function tableName(ClassMetadata $metadata): string
    {
        return $this->entityManager->getConfiguration()->getQuoteStrategy()->getTableName($metadata, $this->platform);
    }

    /**
     * @param ClassMetadata<User> $metadata
     *
     * @return array<string, string> The type of each column in the database, by the name of the column
     */
    private function columnTypes(ClassMetadata $metadata): array
    {
        $types = [];
        $table = $metadata->getTableName();
        $schema = $metadata->getSchemaName();

        if ($table === '') {
            return $types;
        }

        foreach ($this->sm->introspectTableColumnsByUnquotedName($table, $schema === '' ? null : $schema) as $column) {
            $types[$column->getObjectName()->getIdentifier()->getValue()] = $column->getTypeName();
        }

        return $types;
    }
}
