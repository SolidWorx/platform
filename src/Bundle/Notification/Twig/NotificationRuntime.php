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
use Override;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;
use Webmozart\Assert\Assert;
use function implode;

/**
 * The bell, card and banner data for the signed-in user in the current tenant. Anonymous pages get nothing.
 *
 * Results are memoised per user, tenant and arguments: a page renders the bell twice (navbar and mobile sidebar),
 * and each query should still run once. Reset between requests in long-running workers.
 */
final class NotificationRuntime implements RuntimeExtensionInterface, ResetInterface
{
    /**
     * @var array<string, int|list<Notification>>
     */
    private array $memo = [];

    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly Security $security,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'solidworx_platform.notification.remote.install_id')]
        private readonly ?string $installId,
        // Absent when multi-tenancy is off: the platform removes the service.
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    #[Override]
    public function reset(): void
    {
        $this->memo = [];
    }

    public function count(): int
    {
        $user = $this->user();

        if (! $user instanceof UserInterface) {
            return 0;
        }

        $tenantId = $this->tenantContext?->getTenantId();
        $count = $this->memo[$this->key($user, 'count')] ??= $this->repository->countActive($user, $tenantId, $this->now());
        Assert::integer($count);

        return $count;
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

        $levelCase = $level === null ? null : Level::from($level);
        $tenantId = $this->tenantContext?->getTenantId();
        $notifications = $this->memo[$this->key($user, 'list', $level ?? '', (string) $limit)] ??= $this->repository->findActive($user, $tenantId, $this->now(), $levelCase, $limit);
        Assert::isList($notifications);

        return $notifications;
    }

    /**
     * What the user quotes to support: the tenant, else this install.
     */
    public function supportId(): string
    {
        if (! $this->user() instanceof UserInterface) {
            return '';
        }

        return $this->tenantContext?->getTenantId()?->toString() ?? $this->installId ?? '';
    }

    private function key(UserInterface $user, string ...$parts): string
    {
        return implode('|', [$user->getUserIdentifier(), $this->tenantContext?->getTenantId()?->toString() ?? '', ...$parts]);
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
