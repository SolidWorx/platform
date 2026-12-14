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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Kms\ColumnEncrypter;
use SolidWorx\Platform\PlatformBundle\Kms\Exception\MissingTenantContextException;
use SolidWorx\Platform\PlatformBundle\Kms\TenantEnvelopeEncrypter;
use SolidWorx\Platform\PlatformBundle\Kms\TenantScopeRegistry;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Kms\Entity\EncryptedTenantNote;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Kms\KmsOrmTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\KeyManagement\StoredEnvelopeEncrypter;
use Symfony\Component\Uid\Ulid;

#[CoversClass(ColumnEncrypter::class)]
#[UsesClass(TenantEnvelopeEncrypter::class)]
#[UsesClass(TenantScopeRegistry::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(TenantLock::class)]
#[UsesClass(TenantManager::class)]
#[RequiresPhpExtension('sodium')]
final class ColumnEncrypterTest extends KmsOrmTestCase
{
    private TenantContext $tenantContext;

    private EntityManagerInterface $em;

    private ColumnEncrypter $columns;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantContext = new TenantContext(new EventDispatcher());
        $this->em = $this->createKmsEntityManager(
            __DIR__ . '/../Fixtures/Kms/Entity',
            decorate: fn (StoredEnvelopeEncrypter $inner): TenantEnvelopeEncrypter => new TenantEnvelopeEncrypter(
                $inner,
                new TenantScopeRegistry($this->managerRegistry()),
                $this->tenantContext,
            ),
        );

        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->em);

        $this->columns = new ColumnEncrypter($registry, new TenantManager($this->tenantContext, $this->em, new TenantLock()));
    }

    public function testEncryptedValueReadsBackThroughTheOrmUnderItsTenant(): void
    {
        $tenant = new Ulid();
        $id = $this->insertPlaintextNote($tenant, 'legacy plaintext');

        $this->em->getConnection()->update($this->em->getClassMetadata(EncryptedTenantNote::class)->getTableName(), [
            'body' => $this->columns->encrypt(EncryptedTenantNote::class, 'body', 'legacy plaintext', $tenant),
        ], [
            'id' => $id,
        ]);

        self::assertFalse($this->tenantContext->hasTenant(), 'The tenant is restored after encrypting.');

        $this->tenantContext->setTenant($tenant);
        $note = $this->em->find(EncryptedTenantNote::class, $id);
        self::assertInstanceOf(EncryptedTenantNote::class, $note);
        self::assertSame('legacy plaintext', $note->body);
    }

    public function testTenantAwareColumnNeedsATenant(): void
    {
        $this->expectException(MissingTenantContextException::class);

        $this->columns->encrypt(EncryptedTenantNote::class, 'body', 'legacy plaintext');
    }

    public function testRefusesAColumnThatIsNotEncrypted(): void
    {
        try {
            $this->columns->encrypt(EncryptedTenantNote::class, 'id', 1);
            self::fail('A column that is not encrypted must be refused.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('is not an #[Encrypted] column', $logicException->getMessage());
        }
    }

    private function insertPlaintextNote(Ulid $tenant, string $body): int
    {
        $this->tenantContext->setTenant($tenant);
        $this->em->persist($note = new EncryptedTenantNote($body));
        $note->setTenant($this->em->getReference(Tenant::class, $tenant));
        $this->em->flush();
        $this->em->clear();
        $this->tenantContext->clear();

        return (int) $note->id;
    }
}
