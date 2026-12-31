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

namespace SolidWorx\Platform\NotificationBundle\Controller;

use DateTimeImmutable;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use function max;

/**
 * Every notification visible to the user, dismissed and expired included.
 */
#[IsGranted(attribute: 'IS_AUTHENTICATED')]
final class HistoryController extends BaseController
{
    public const string ROUTE_NAME = 'platform_notification_history';

    public const int PER_PAGE = 25;

    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly ClockInterface $clock,
        // Absent when multi-tenancy is off: the platform removes the service.
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    #[Route(path: '/notifications', name: self::ROUTE_NAME, options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->currentUser();
        $tenantId = $this->tenantContext?->getTenantId();
        $page = max(1, $request->query->getInt('page', 1));
        $now = DateTimeImmutable::createFromInterface($this->clock->now());

        return $this->render('@SolidWorxPlatformNotification/history.html.twig', [
            'notifications' => $this->repository->findHistory($user, $tenantId, $now, $page, self::PER_PAGE),
            'page' => $page,
            // Probe the first item of the next page (a one-item page at that offset).
            'has_next' => $this->repository->findHistory($user, $tenantId, $now, $page * self::PER_PAGE + 1, 1) !== [],
            'now' => $now,
        ]);
    }
}
