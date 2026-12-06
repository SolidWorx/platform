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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Controller;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\Tests\Bundle\Notification\Fixtures\NotificationUserProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Uid\Ulid;
use function restore_exception_handler;
use function str_contains;

abstract class NotificationWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client = self::createClient();
        // One kernel for the whole test: the in-memory database lives on its connection.
        $this->client->disableReboot();
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->user = self::service(NotificationUserProvider::class)->user();
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new NotificationControllerTestKernel('test', debug: true);
    }

    protected function entityManager(): EntityManagerInterface
    {
        return self::service(EntityManagerInterface::class);
    }

    protected function notification(
        string $title = 'Hello',
        ?Ulid $tenantId = null,
        ?Ulid $recipientId = null,
        string $publishedAt = '2026-05-01',
        ?string $expiresAt = null,
        Level $level = Level::Notice,
    ): Notification {
        $notification = new Notification(
            source: Source::App,
            level: $level,
            audience: Audience::All,
            title: $title,
            body: 'Body of ' . $title,
            publishedAt: new DateTimeImmutable($publishedAt),
            tenantId: $tenantId,
            recipientId: $recipientId,
            expiresAt: $expiresAt === null ? null : new DateTimeImmutable($expiresAt),
            id: self::ulid(),
        );

        $entityManager = $this->entityManager();
        $entityManager->persist($notification);
        $entityManager->flush();

        return $notification;
    }

    protected function dismissals(): int
    {
        return $this->entityManager()->getRepository(Dismissal::class)->count();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected static function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * A ULID whose binary form has no NUL byte (SQLite truncates bound binary strings at NUL).
     */
    protected static function ulid(): Ulid
    {
        do {
            $ulid = new Ulid();
        } while (str_contains($ulid->toBinary(), "\0"));

        return $ulid;
    }
}
