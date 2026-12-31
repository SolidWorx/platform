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

namespace SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members;

use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use SolidWorx\Platform\PlatformBundle\Tenant\Scope\TenantScopeGuardListener;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_string;

/**
 * The actions on the members of the tenant in scope: change a role, deactivate, reactivate, remove,
 * hand ownership on, and leave.
 *
 * Every action but leaving needs the `TENANT_MEMBERS_MANAGE` permission (the `admin` role or above by default). The rules about who
 * may change whom, and the last owner, are {@see MemberManager}'s.
 */
#[AsTaggedItem(index: 'controller.service_arguments')]
#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class ManageMember extends BaseController
{
    public const string CSRF_TOKEN_ID = 'solidworx_platform_tenant_members';

    private const string ID_REQUIREMENT = '[0-9A-Za-z-]+';

    public function __construct(
        private readonly MemberManager $members,
        private readonly UserTenantRepository $userTenantRepository,
        private readonly CurrentTenant $currentTenant,
        private readonly TenantSessionStorage $sessionStorage,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/tenant/members/{id}/role', name: 'solidworx_platform_tenant_member_role', requirements: [
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function changeRole(Request $request, string $id): RedirectResponse
    {
        $role = $request->request->get('role');

        return $this->manage($request, $id, 'members.flash.role_changed', function (UserTenantInterface $membership) use ($role): void {
            $this->members->changeRole($membership, is_string($role) ? $role : '', $this->currentUser());
        });
    }

    #[Route(path: '/tenant/members/{id}/deactivate', name: 'solidworx_platform_tenant_member_deactivate', requirements: [
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function deactivate(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, $id, 'members.flash.deactivated', function (UserTenantInterface $membership): void {
            $this->members->deactivate($membership, $this->currentUser());
        });
    }

    #[Route(path: '/tenant/members/{id}/reactivate', name: 'solidworx_platform_tenant_member_reactivate', requirements: [
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function reactivate(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, $id, 'members.flash.reactivated', function (UserTenantInterface $membership): void {
            $this->members->reactivate($membership, $this->currentUser());
        });
    }

    #[Route(path: '/tenant/members/{id}/remove', name: 'solidworx_platform_tenant_member_remove', requirements: [
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function remove(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, $id, 'members.flash.removed', function (UserTenantInterface $membership): void {
            $this->members->remove($membership, $this->currentUser());
        });
    }

    #[Route(path: '/tenant/members/{id}/transfer', name: 'solidworx_platform_tenant_member_transfer', requirements: [
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function transferOwnership(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, $id, 'members.flash.ownership_transferred', function (UserTenantInterface $membership): void {
            $this->members->transferOwnership($membership, $this->currentUser());
        });
    }

    /**
     * A member leaves the tenant they are in. It cannot be done for someone else.
     */
    #[Route(path: '/tenant/members/leave', name: 'solidworx_platform_tenant_member_leave', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function leave(Request $request): RedirectResponse
    {
        $this->assertCsrf($request);

        $tenant = $this->currentTenant->get();
        $membership = $this->userTenantRepository->findMembership($this->currentUser(), $tenant);

        if (! $membership instanceof UserTenantInterface || ! $membership->isActive()) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->members->leave($membership);
        } catch (MemberException $memberException) {
            return $this->back()->withFlash(Flash::Error, $this->message($memberException));
        }

        $this->sessionStorage->clearTenantId();

        return new RedirectResponse($this->generateUrl(TenantScopeGuardListener::SELECT_ROUTE))
            ->withFlash(Flash::Success, $this->translator->trans('members.flash.left', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    /**
     * @param callable(UserTenantInterface): void $action
     */
    private function manage(Request $request, string $id, string $successKey, callable $action): RedirectResponse
    {
        $this->assertCsrf($request);

        $tenant = $this->currentTenant->get();

        $this->denyAccessUnlessGranted(TenantPermission::MEMBERS_MANAGE, $tenant);

        try {
            $membershipId = Ulid::fromString($id);
        } catch (InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        // Looked up inside the tenant in scope, so a member of another tenant is simply not found.
        $membership = $this->userTenantRepository->findInTenant($membershipId, $tenant);

        if (! $membership instanceof UserTenantInterface) {
            throw $this->createNotFoundException();
        }

        try {
            $action($membership);
        } catch (MemberException $memberException) {
            return $this->back()->withFlash(Flash::Error, $this->message($memberException));
        }

        return $this->back()->withFlash(Flash::Success, $this->translator->trans($successKey, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    private function back(): RedirectResponse
    {
        return new RedirectResponse($this->generateUrl(ShowMembers::ROUTE_NAME));
    }

    private function message(MemberException $exception): string
    {
        return $this->translator->trans($exception->getTranslationKey(), $exception->getTranslationParameters(), SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
    }

    private function assertCsrf(Request $request): void
    {
        $token = $request->request->get('_token');

        if (! is_string($token) || ! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
