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

namespace SolidWorx\Platform\NotificationBundle\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Visibility\AudienceResolver;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_values;
use function date_default_timezone_get;
use function max;

/**
 * @extends EntityRepository<Notification>
 */
class NotificationRepository extends EntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly AudienceResolver $audienceResolver,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.enabled')]
        private readonly bool $multiTenancyEnabled,
    ) {
        parent::__construct($registry, Notification::class);
    }

    /**
     * Notifications for the bell/card/banner: not dismissed, not expired, arrived after the user joined.
     *
     * @return list<Notification>
     */
    public function findActive(UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now, ?Level $level = null, int $limit = 10): array
    {
        $qb = $this->activeQuery($user, $tenantId, $now)
            ->orderBy('n.publishedAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit);

        if ($level instanceof Level) {
            $qb->andWhere('n.level = :level')->setParameter('level', $level);
        }

        /** @var list<Notification> $result */
        $result = $qb->getQuery()->getResult();

        return $this->filterAudience($result, $user);
    }

    public function countActive(UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now): int
    {
        // Audience is a v1 no-op, so a SQL count matches the filtered list.
        return (int) $this->activeQuery($user, $tenantId, $now)
            ->select('COUNT(n.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Everything visible to the user, including dismissed, expired and pre-join notifications.
     *
     * @return list<Notification>
     */
    public function findHistory(UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now, int $page, int $perPage = 25): array
    {
        $qb = $this->visibleQuery($user, $tenantId, $now)
            ->orderBy('n.publishedAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setFirstResult((max(1, $page) - 1) * $perPage)
            ->setMaxResults($perPage);

        /** @var list<Notification> $result */
        $result = $qb->getQuery()->getResult();

        return $this->filterAudience($result, $user);
    }

    public function findVisible(Ulid $id, UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now): ?Notification
    {
        $notification = $this->visibleQuery($user, $tenantId, $now)
            ->andWhere('n.id = :id')
            ->setParameter('id', $id, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        if (! $notification instanceof Notification) {
            return null;
        }

        return $this->filterAudience([$notification], $user)[0] ?? null;
    }

    private function activeQuery(UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now): QueryBuilder
    {
        $dismissed = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(Dismissal::class, 'd')
            ->where('d.notification = n AND d.userId = :user')
            ->getDQL();

        $qb = $this->visibleQuery($user, $tenantId, $now)
            ->andWhere('n.expiresAt IS NULL OR n.expiresAt > :now')
            ->andWhere(\sprintf('NOT EXISTS (%s)', $dismissed));

        $joined = DateTimeImmutable::createFromInterface($user->getId()->getDateTime());

        // An id that isn't a real ULID (e.g. a UUIDv1 from before an app moved to ULIDs) decodes centuries ahead.
        // Its join time is unknown, so the user sees everything rather than nothing.
        if ($joined <= $now) {
            $qb->andWhere('n.createdAt >= :joined')
                ->setParameter('joined', $joined->setTimezone(new DateTimeZone(date_default_timezone_get())), 'datetime_immutable');
        }

        return $qb;
    }

    /**
     * Tenant and recipient rules (spec 5.3), written explicitly; the Doctrine TenantFilter is never relied on.
     * Scheduled notifications (publishedAt in the future) stay hidden everywhere until their time.
     */
    private function visibleQuery(UserInterface $user, ?Ulid $tenantId, DateTimeImmutable $now): QueryBuilder
    {
        $qb = $this->createQueryBuilder('n')
            ->where('n.recipientId IS NULL OR n.recipientId = :user')
            ->andWhere('n.publishedAt <= :now')
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->setParameter('now', $now, 'datetime_immutable');

        if ($tenantId instanceof Ulid) {
            $qb->andWhere('n.tenantId IS NULL OR n.tenantId = :tenant')
                ->setParameter('tenant', $tenantId, UlidType::NAME);
        } elseif ($this->multiTenancyEnabled) {
            $qb->andWhere('n.tenantId IS NULL');
        }

        return $qb;
    }

    /**
     * @param list<Notification> $notifications
     *
     * @return list<Notification>
     */
    private function filterAudience(array $notifications, UserInterface $user): array
    {
        return array_values(array_filter(
            $notifications,
            fn (Notification $n): bool => $n->getRecipientId() instanceof Ulid || $this->audienceResolver->includes($n->getAudience(), $user),
        ));
    }
}
