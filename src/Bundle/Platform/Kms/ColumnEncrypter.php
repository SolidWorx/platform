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

namespace SolidWorx\Platform\PlatformBundle\Kms;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use SensitiveParameter;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\EncryptedType;
use Symfony\Component\Uid\Ulid;
use function sprintf;

/**
 * Encrypts a value exactly as the ORM writes it to an #[Encrypted] column, for data migrations that
 * fill an encrypted column from existing plaintext with plain SQL.
 *
 * A tenant-aware column is encrypted under its tenant's data key, so pass the row's tenant; without
 * one the platform refuses to encrypt it, as it does everywhere else.
 */
final readonly class ColumnEncrypter
{
    public function __construct(
        private ManagerRegistry $doctrine,
        private ?TenantManager $tenantManager = null,
    ) {
    }

    /**
     * @param class-string $class The entity mapping the column
     * @param string $field The #[Encrypted] property
     * @param mixed $value The PHP value, as the entity holds it (an array for a JSON column)
     * @param Ulid|TenantInterface|null $tenant The tenant of the row, for a tenant-aware column
     *
     * @return string|null The bytes to store in the column
     *
     * @throws LogicException If the field is not encrypted, or a tenant is given without multi-tenancy
     */
    public function encrypt(string $class, string $field, #[SensitiveParameter] mixed $value, Ulid | TenantInterface | null $tenant = null): ?string
    {
        $manager = $this->doctrine->getManagerForClass($class);

        if (! $manager instanceof EntityManagerInterface) {
            throw new LogicException(sprintf('"%s" is not a Doctrine ORM entity.', $class));
        }

        $connection = $manager->getConnection();
        // Encrypted types are registered when the entity manager is built, under the name its metadata holds.
        $type = $connection->getConfiguration()->getTypeProvider()->get($manager->getClassMetadata($class)->getFieldMapping($field)->type);

        if (! $type instanceof EncryptedType) {
            throw new LogicException(sprintf('"%s::$%s" is not an #[Encrypted] column.', $class, $field));
        }

        $encrypt = static fn (): ?string => $type->convertToDatabaseValue($value, $connection->getDatabasePlatform());

        if ($tenant === null) {
            return $encrypt();
        }

        if (! $this->tenantManager instanceof TenantManager) {
            throw new LogicException('A tenant was given, but multi-tenancy is not enabled.');
        }

        return $this->tenantManager->runAs($tenant, $encrypt);
    }
}
