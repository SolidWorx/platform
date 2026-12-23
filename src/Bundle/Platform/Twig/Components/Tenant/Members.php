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

namespace SolidWorx\Platform\PlatformBundle\Twig\Components\Tenant;

use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ManageMember;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MembersTableEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberRow;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use function array_filter;
use function array_map;
use function count;
use function in_array;

/**
 * The members of the tenant in scope, with their role and status, and what the signed-in member can
 * do with them: change a role, deactivate or reactivate, remove, hand ownership on, or leave. A
 * member who can manage people also sees the open invitations and the form that sends one.
 *
 * Drop it on any page: `<twig:Platform:Tenant:Members />`. It renders nothing when no tenant is in
 * scope or the signed-in user is not an active member of it. Applications add columns and row
 * actions by listening to {@see MembersTableEvent}.
 *
 * It only shows controls. Every action is checked again when it is submitted, against the same rules.
 */
#[AsTwigComponent(
    name: 'Platform:Tenant:Members',
    template: '@Ui/components/Tenant/Members.html.twig',
)]
final class Members
{
    private ?string $actorRole = null;

    private bool $resolvedActor = false;

    private ?UserInterface $user = null;

    private ?MembersTableEvent $table = null;

    public function __construct(
        private readonly Security $security,
        private readonly TenantContext $tenantContext,
        private readonly UserTenantRepository $userTenantRepository,
        private readonly InvitationRepository $invitationRepository,
        private readonly TenantRoles $roles,
        private readonly FeatureGate $featureGate,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    #[ExposeInTemplate]
    public function isAvailable(): bool
    {
        return $this->actorRole() !== null;
    }

    /**
     * Whether the signed-in member can change members and invitations.
     */
    #[ExposeInTemplate]
    public function isManager(): bool
    {
        $role = $this->actorRole();

        return $role !== null && $this->roles->assignableBy($role) !== [];
    }

    /**
     * @return list<MemberRow>
     */
    #[ExposeInTemplate]
    public function getRows(): array
    {
        $tenantId = $this->tenantContext->getTenantId();
        $actorRole = $this->actorRole();
        $user = $this->currentUser();

        if (! $tenantId instanceof Ulid || $actorRole === null || ! $user instanceof UserInterface) {
            return [];
        }

        $memberships = $this->userTenantRepository->findByTenant($tenantId);
        $owner = $this->roles->highest();
        $isOwner = $actorRole === $owner;
        $isManager = $this->isManager();
        $activeOwners = count(array_filter(
            $memberships,
            static fn (UserTenantInterface $membership): bool => $membership->isActive() && $membership->getRole() === $owner,
        ));

        return array_map(function (UserTenantInterface $membership) use ($user, $actorRole, $owner, $isOwner, $isManager, $activeOwners): MemberRow {
            $isSelf = $membership->getUser()->getId()->equals($user->getId());
            $isOwnerRow = $membership->getRole() === $owner;
            $lastOwner = $isOwnerRow && $membership->isActive() && $activeOwners <= 1;

            // A manager acts on everyone below the highest role; only the highest role acts on itself.
            $manageable = $isManager && (! $isOwnerRow || $isOwner);

            return new MemberRow(
                membership: $membership,
                isSelf: $isSelf,
                assignableRoles: $manageable && ! $lastOwner ? $this->roles->assignableBy($actorRole) : [],
                canDeactivate: $manageable && $membership->isActive() && ! $lastOwner,
                canReactivate: $manageable && ! $membership->isActive(),
                canRemove: $manageable && ! $isSelf && ! $lastOwner,
                canTransferOwnership: $isOwner && ! $isSelf && $membership->isActive() && ! $isOwnerRow && $this->roles->stepDown() !== $owner,
                canLeave: $isSelf && ! $lastOwner,
            );
        }, $memberships);
    }

    /**
     * @return list<Invitation>
     */
    #[ExposeInTemplate]
    public function getInvitations(): array
    {
        $tenantId = $this->tenantContext->getTenantId();

        if (! $tenantId instanceof Ulid || ! $this->isManager()) {
            return [];
        }

        return $this->invitationRepository->findPending($tenantId);
    }

    /**
     * The roles the signed-in member can invite with.
     *
     * @return list<string>
     */
    #[ExposeInTemplate]
    public function getInvitableRoles(): array
    {
        $role = $this->actorRole();

        return $role === null ? [] : $this->roles->assignableBy($role);
    }

    #[ExposeInTemplate]
    public function getDefaultInviteRole(): string
    {
        $invitable = $this->getInvitableRoles();

        return in_array($this->roles->lowest(), $invitable, strict: true) ? $this->roles->lowest() : ($invitable[0] ?? $this->roles->lowest());
    }

    /**
     * Whether one more member fits in the plan. When it does not, the invite form says so up front.
     */
    #[ExposeInTemplate]
    public function hasFreeSeat(): bool
    {
        $tenantId = $this->tenantContext->getTenantId();

        if (! $tenantId instanceof Ulid) {
            return false;
        }

        return $this->featureGate->canUse(
            InvitationManager::FEATURE_KEY,
            $this->userTenantRepository->countActive($tenantId) + $this->invitationRepository->countPending($tenantId),
        );
    }

    /**
     * @return array<string, array{label: mixed, template: string}>
     */
    #[ExposeInTemplate]
    public function getColumns(): array
    {
        return $this->table()->getColumns();
    }

    /**
     * @return list<string>
     */
    #[ExposeInTemplate]
    public function getExtraActions(): array
    {
        return $this->table()->getActions();
    }

    #[ExposeInTemplate]
    public function getCsrfTokenId(): string
    {
        return ManageMember::CSRF_TOKEN_ID;
    }

    private function table(): MembersTableEvent
    {
        return $this->table ??= $this->eventDispatcher->dispatch(new MembersTableEvent());
    }

    private function currentUser(): ?UserInterface
    {
        return $this->user ??= $this->security->getUser() instanceof UserInterface ? $this->security->getUser() : null;
    }

    /**
     * The signed-in user's role in the tenant in scope, null when they are not an active member of it.
     */
    private function actorRole(): ?string
    {
        if ($this->resolvedActor) {
            return $this->actorRole;
        }

        $this->resolvedActor = true;

        $tenantId = $this->tenantContext->getTenantId();
        $user = $this->currentUser();

        if (! $tenantId instanceof Ulid || ! $user instanceof UserInterface) {
            return null;
        }

        return $this->actorRole = $this->userTenantRepository->findRole($user, $tenantId);
    }
}
