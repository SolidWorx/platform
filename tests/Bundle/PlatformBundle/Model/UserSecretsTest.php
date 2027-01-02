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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Model;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\EncryptedStringType;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Model\User as UserModel;
use SolidWorx\Platform\PlatformBundle\Repository\UserRepository;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use function hash;
use function serialize;
use function unserialize;

/**
 * What a copy of the database or of the sessions gives away, and what ends a session.
 */
#[CoversClass(UserModel::class)]
#[CoversClass(EncryptedStringType::class)]
#[CoversClass(UserRepository::class)]
final class UserSecretsTest extends TenantOrmTestCase
{
    private EntityManagerInterface $entityManager;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createTenantEntityManager();
        $this->user = $this->persistUser($this->entityManager, 'Ada@Example.com');
        $this->user->setEnabled(true);
        $this->user->setPassword('the-hash');
        $this->user->setTotpSecret('JBSWY3DPEHPK3PXP');
        $this->user->setBackUpCodes(['AAAA-1111']);
        $this->entityManager->flush();
    }

    public function testTheAuthenticatorKeyIsEncryptedInTheDatabase(): void
    {
        $stored = $this->storedSecret();

        self::assertStringStartsWith('enc:', $stored);
        self::assertStringNotContainsString('JBSWY3DPEHPK3PXP', $stored);
        self::assertSame('JBSWY3DPEHPK3PXP', $this->reload()->getTotpAuthenticationConfiguration()?->getSecret());
    }

    public function testAKeyStoredBeforeItWasEncryptedStillWorks(): void
    {
        $this->entityManager->getConnection()->executeStatement("UPDATE {$this->table()} SET totp_secret = 'JBSWY3DPEHPK3PXP'");

        self::assertSame('JBSWY3DPEHPK3PXP', $this->reload()->getTotpAuthenticationConfiguration()?->getSecret());
    }

    /**
     * Failing open would let a password alone in as soon as the secret of the application changes.
     */
    public function testWithAnotherKeyTheSecondStepStaysOn(): void
    {
        EncryptedStringType::setKey(static fn (): string => 'another-key');

        $user = $this->reload();

        self::assertTrue($user->isTotpAuthenticationEnabled());
        self::assertNotSame('JBSWY3DPEHPK3PXP', $user->getTotpAuthenticationConfiguration()?->getSecret());
    }

    public function testTheSessionHoldsNoSecrets(): void
    {
        $session = serialize($this->user);

        self::assertStringNotContainsString('JBSWY3DPEHPK3PXP', $session);
        self::assertStringNotContainsString('the-hash', $session);
        self::assertStringNotContainsString('$2y$', $session);

        $user = unserialize($session);

        self::assertInstanceOf(User::class, $user);
        self::assertSame('ada@example.com', $user->getEmail());
        self::assertSame(hash('crc32c', 'the-hash'), $user->getPassword(), 'Symfony compares this to notice a new password.');
        self::assertSame('the-hash', $this->user->getPassword(), 'The user itself is left alone.');
    }

    public function testSigningOutEverywhereEndsTheOtherSessions(): void
    {
        $repository = new UserRepository($this->createRegistry($this->entityManager), User::class);
        $session = unserialize(serialize($this->user));
        self::assertInstanceOf(User::class, $session);

        self::assertSame($this->user, $repository->refreshUser($session));

        $trusted = $this->user->getTrustedTokenVersion();
        $this->user->endSessions();
        $this->entityManager->flush();

        self::assertGreaterThan($trusted, $this->user->getTrustedTokenVersion());
        self::assertSame($this->user, $repository->refreshUser($this->user), 'The browser that asked stays signed in.');

        $this->expectException(UserNotFoundException::class);
        $repository->refreshUser($session);
    }

    public function testAnAddressIsFoundWhateverItsCapitals(): void
    {
        $repository = new UserRepository($this->createRegistry($this->entityManager), User::class);

        self::assertSame($this->user, $repository->loadUserByIdentifier('ADA@example.com'));
    }

    private function reload(): User
    {
        $this->entityManager->clear();
        $user = $this->entityManager->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function storedSecret(): string
    {
        $secret = $this->entityManager->getConnection()->fetchOne("SELECT totp_secret FROM {$this->table()}");
        self::assertIsString($secret);

        return $secret;
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(User::class)->getTableName();
    }
}
