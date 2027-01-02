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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Repository\UserRepository;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use function array_values;

#[CoversClass(UserRepository::class)]
final class UserRepositoryTest extends TenantOrmTestCase
{
    /**
     * Disabling an account must end the sessions that are already open, not only block new logins.
     */
    public function testRefreshingADisabledUserLogsThemOut(): void
    {
        $user = new User()->setEnabled(true);
        $repository = $this->createRepository(new User()->setEnabled(false));

        $this->expectException(UserNotFoundException::class);

        $repository->refreshUser($user);
    }

    public function testRefreshingAnEnabledUserReturnsTheStoredUser(): void
    {
        $stored = new User()->setEnabled(true);

        self::assertSame($stored, $this->createRepository($stored)->refreshUser(new User()->setEnabled(true)));
    }

    public function testRefreshingADeletedUserLogsThemOut(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->createRepository(null)->refreshUser(new User());
    }

    /**
     * Addresses saved before they were stored in lower case.
     */
    #[TestWith(['ada@example.com'])]
    #[TestWith(['ADA@example.com'])]
    #[TestWith(['Ada@Example.com'])]
    public function testAnOldAddressWithCapitalsIsFoundHoweverItIsTyped(string $typed): void
    {
        self::assertSame('Ada@Example.com', $this->repositoryWith('Ada@Example.com')->loadUserByIdentifier($typed)->getEmail());
    }

    public function testOfTwoAddressesThatDifferInCapitalsTheOneTypedIsUsed(): void
    {
        $repository = $this->repositoryWith('Ada@Example.com', 'ada@example.com');

        self::assertSame('Ada@Example.com', $repository->loadUserByIdentifier('Ada@Example.com')->getEmail());
        self::assertSame('ada@example.com', $repository->loadUserByIdentifier('ada@example.com')->getEmail());

        $this->expectException(UserNotFoundException::class);
        $repository->loadUserByIdentifier('ADA@example.com');
    }

    /**
     * @return UserRepository<User>
     */
    private function repositoryWith(string ...$emails): UserRepository
    {
        $entityManager = $this->createTenantEntityManager();

        foreach (array_values($emails) as $i => $email) {
            $user = $this->persistUser($entityManager, 'user' . $i . '@example.com');
            $entityManager->flush();
            // Past the setter, which writes lower case.
            $entityManager->createQuery('UPDATE ' . User::class . ' u SET u.email = :email WHERE u.id = :id')
                ->execute([
                    'email' => $email,
                    'id' => $user->getId()->toBinary(),
                ]);
        }

        $entityManager->clear();

        return new UserRepository($this->createRegistry($entityManager));
    }

    /**
     * @return UserRepository<User>
     */
    private function createRepository(?User $stored): UserRepository
    {
        $repository = $this->createPartialMock(UserRepository::class, ['find', 'getEntityName']);
        $repository->method('getEntityName')->willReturn(User::class);
        $repository->expects($this->once())->method('find')->willReturn($stored);

        return $repository;
    }
}
