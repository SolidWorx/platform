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
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\NotificationCenter;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use function in_array;
use function preg_match;
use function str_starts_with;

#[IsGranted(attribute: 'IS_AUTHENTICATED')]
final class DismissController extends BaseController
{
    public const string ROUTE_NAME = 'platform_notification_dismiss';

    public const string CSRF_TOKEN_ID = 'notification_dismiss';

    public function __construct(
        private readonly NotificationRepository $repository,
        private readonly NotificationCenter $notificationCenter,
        private readonly ClockInterface $clock,
        // Absent when multi-tenancy is off: the platform removes the service.
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    #[Route(path: '/notifications/{id}/dismiss', name: self::ROUTE_NAME, requirements: [
        'id' => Requirement::ULID,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function __invoke(Request $request, Ulid $id): Response
    {
        if (! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->getPayload()->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $user = $this->currentUser();

        // Unknown, another tenant's and another user's notifications all get the same 404: existence is never revealed.
        $notification = $this->repository->findVisible($id, $user, $this->tenantContext?->getTenantId(), DateTimeImmutable::createFromInterface($this->clock->now()));
        if (! $notification instanceof Notification) {
            throw $this->createNotFoundException();
        }

        $this->notificationCenter->dismiss($notification, $user);

        if ($request->isXmlHttpRequest() || in_array('application/json', $request->getAcceptableContentTypes(), strict: true)) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        return $this->redirect($this->safeReferer($request) ?? $this->generateUrl(HistoryController::ROUTE_NAME));
    }

    /**
     * The Referer, only when it points back at this app: a relative path or this scheme and host. No open redirect.
     */
    private function safeReferer(Request $request): ?string
    {
        $referer = $request->headers->get('referer', '');

        // A path, but not "//host", "/\host" or "/<tab>/host": browsers read those as protocol-relative.
        if (preg_match('~^/[^/\\\\\s]~', $referer) === 1) {
            return $referer;
        }

        // The trailing slash stops "http://app@evil.com" and "http://app.evil.com".
        return str_starts_with($referer, $request->getSchemeAndHttpHost() . '/') ? $referer : null;
    }
}
