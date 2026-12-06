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

namespace SolidWorx\Platform\NotificationBundle\Twig;

use DateTimeImmutable;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * The bell, card and banner data for the signed-in user in the current tenant. Anonymous pages get nothing.
 */
final readonly class NotificationRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private NotificationRepository $repository,
        private Security $security,
        private TenantContext $tenantContext,
        private ClockInterface $clock,
        #[Autowire(param: 'solidworx_platform.notification.remote.install_id')]
        private ?string $installId,
    ) {
    }

    public function count(): int
    {
        $user = $this->user();

        return $user instanceof UserInterface ? $this->repository->countActive($user, $this->tenantContext->getTenantId(), $this->now()) : 0;
    }

    /**
     * @return list<Notification>
     */
    public function notifications(?string $level = null, int $limit = 10): array
    {
        $user = $this->user();

        if (! $user instanceof UserInterface) {
            return [];
        }

        return $this->repository->findActive($user, $this->tenantContext->getTenantId(), $this->now(), $level === null ? null : Level::from($level), $limit);
    }

    /**
     * What the user quotes to support: the tenant, else this install.
     */
    public function supportId(): string
    {
        if (! $this->user() instanceof UserInterface) {
            return '';
        }

        return $this->tenantContext->getTenantId()?->toString() ?? $this->installId ?? '';
    }

    private function user(): ?UserInterface
    {
        $user = $this->security->getUser();

        return $user instanceof UserInterface ? $user : null;
    }

    private function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
