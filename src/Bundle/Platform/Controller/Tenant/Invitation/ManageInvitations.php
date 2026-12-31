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

namespace SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation;

use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\CurrentTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ManageMember;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ShowMembers;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_string;

/**
 * Invites people to the tenant in scope, and sends again or revokes the invitations that are open.
 *
 * Needs the `TENANT_INVITE` permission (the `admin` role or above by default). An owner invitation needs an owner; that,
 * the seat limit and the other rules are {@see InvitationManager}'s.
 */
#[AsTaggedItem(index: 'controller.service_arguments')]
#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class ManageInvitations extends BaseController
{
    public function __construct(
        private readonly InvitationManager $invitations,
        private readonly InvitationRepository $invitationRepository,
        private readonly CurrentTenant $currentTenant,
        private readonly TenantRoleProviderInterface $roles,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/tenant/invitations', name: 'solidworx_platform_tenant_invitation_invite', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function invite(Request $request): RedirectResponse
    {
        $tenant = $this->authorize($request);

        $email = $request->request->get('email');
        $role = $request->request->get('role');

        try {
            $this->invitations->invite($tenant, is_string($email) ? $email : '', is_string($role) ? $role : $this->roles->lowest($tenant), $this->currentUser());
        } catch (MemberException $memberException) {
            return $this->back()->withFlash(Flash::Error, $this->message($memberException));
        }

        return $this->back()->withFlash(Flash::Success, $this->translator->trans('members.flash.invited', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    #[Route(path: '/tenant/invitations/{id}/resend', name: 'solidworx_platform_tenant_invitation_resend', requirements: [
        'id' => '[0-9A-Za-z-]+',
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function resend(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, 'members.flash.invitation_resent', function (Invitation $invitation): void {
            $this->invitations->resend($invitation, $this->currentUser());
        });
    }

    #[Route(path: '/tenant/invitations/{id}/revoke', name: 'solidworx_platform_tenant_invitation_revoke', requirements: [
        'id' => '[0-9A-Za-z-]+',
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function revoke(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, 'members.flash.invitation_revoked', function (Invitation $invitation): void {
            $this->invitations->revoke($invitation, $this->currentUser());
        });
    }

    /**
     * @param callable(Invitation): void $action
     */
    private function act(Request $request, string $id, string $successKey, callable $action): RedirectResponse
    {
        $tenant = $this->authorize($request);

        try {
            $invitationId = Ulid::fromString($id);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        // Looked up inside the tenant in scope, so another tenant's invitation is simply not found.
        $invitation = $this->invitationRepository->findInTenant($invitationId, $tenant);

        if (! $invitation instanceof Invitation) {
            throw $this->createNotFoundException();
        }

        try {
            $action($invitation);
        } catch (MemberException $memberException) {
            return $this->back()->withFlash(Flash::Error, $this->message($memberException));
        }

        return $this->back()->withFlash(Flash::Success, $this->translator->trans($successKey, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    private function authorize(Request $request): TenantInterface
    {
        $token = $request->request->get('_token');

        if (! is_string($token) || ! $this->isCsrfTokenValid(ManageMember::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $tenant = $this->currentTenant->get();

        $this->denyAccessUnlessGranted(TenantPermission::INVITE, $tenant);

        return $tenant;
    }

    private function back(): RedirectResponse
    {
        return new RedirectResponse($this->generateUrl(ShowMembers::ROUTE_NAME));
    }

    private function message(MemberException $exception): string
    {
        return $this->translator->trans($exception->getTranslationKey(), $exception->getTranslationParameters(), SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
    }
}
