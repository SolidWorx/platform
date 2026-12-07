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

namespace SolidWorx\Platform\NotificationBundle;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Exception\MissingTenantException;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function mb_strlen;
use function sprintf;
use function strlen;

class NotificationCenter
{
    public const int MAX_TITLE_LENGTH = 120;

    public const int MAX_BODY_BYTES = 4096;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.enabled')]
        private readonly bool $multiTenancyEnabled,
        // Absent when multi-tenancy is off: the platform removes the service.
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    /**
     * Sends an in-app notification, to one recipient or (null) to everyone in the tenant.
     */
    public function send(
        ?UserInterface $recipient,
        string $title,
        string $body,
        Level $level = Level::Quiet,
        Ulid | TenantInterface | null $tenant = null,
        ?DateTimeImmutable $expiresAt = null,
    ): Notification {
        if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new InvalidArgumentException(sprintf('The title may not exceed %d characters.', self::MAX_TITLE_LENGTH));
        }

        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw new InvalidArgumentException(sprintf('The body may not exceed %d bytes.', self::MAX_BODY_BYTES));
        }

        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;
        $tenantId ??= $this->tenantContext?->getTenantId();

        if (! $tenantId instanceof Ulid && $this->multiTenancyEnabled) {
            throw new MissingTenantException();
        }

        // With multi-tenancy off, notifications are never tenant-scoped.
        if (! $this->multiTenancyEnabled) {
            $tenantId = null;
        }

        $now = DateTimeImmutable::createFromInterface($this->clock->now());

        $notification = new Notification(
            source: Source::App,
            level: $level,
            audience: Audience::All,
            title: $title,
            body: $body,
            publishedAt: $now,
            tenantId: $tenantId,
            recipientId: $recipient?->getId(),
            expiresAt: $expiresAt,
            createdAt: $now,
        );

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        return $notification;
    }

    public function dismiss(Notification $notification, UserInterface $user): void
    {
        $existing = $this->entityManager->getRepository(Dismissal::class)->findOneBy([
            'notification' => $notification,
            'userId' => $user->getId(),
        ]);

        if ($existing instanceof Dismissal) {
            return;
        }

        $this->entityManager->persist(new Dismissal($notification, $user->getId(), DateTimeImmutable::createFromInterface($this->clock->now())));
        $this->entityManager->flush();
    }
}
