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

namespace SolidWorx\Platform\PlatformBundle\Security;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use function mb_strtolower;

/**
 * Finds the account an address belongs to, whatever capitals it was written in, and also when that
 * user is no member of the tenant in scope: an address is unique in the whole application.
 */
readonly class UserLookup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        // Not registered while multi-tenancy is turned off.
        private ?TenantManager $tenantManager = null,
    ) {
    }

    public function byEmail(string $email): ?UserInterface
    {
        // ponytail: no index helps LOWER(), so this reads the whole table. Add one on LOWER(email) when that shows.
        return $this->find('LOWER(u.email)', mb_strtolower($email));
    }

    /**
     * @param string $property a property with a unique value, never something a visitor sent
     */
    public function byProperty(string $property, string $value): ?UserInterface
    {
        return $this->find('u.' . $property, $value);
    }

    private function find(string $expression, string $value): ?UserInterface
    {
        $find = fn (): mixed => $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(UserInterface::class, 'u')
            ->where($expression . ' = :value')
            ->setParameter('value', $value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $user = $this->tenantManager instanceof TenantManager ? $this->tenantManager->runWithoutFilter($find) : $find();

        return $user instanceof UserInterface ? $user : null;
    }
}
