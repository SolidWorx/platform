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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Member;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Exception\LastOwnerException;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberDeactivatedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberRemovedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberRoleChangedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use function in_array;

/**
 * Changes who is in a tenant and what they can do, and enforces the rules for it:
 *
 * - Acting on members takes the manager role (`admin` by default) or above. A manager cannot touch
 *   an owner, and cannot hand out the owner role; only an owner can.
 * - A tenant always keeps at least one active owner: the last owner cannot be demoted, deactivated,
 *   removed or leave. They hand ownership on first with {@see self::transferOwnership()}.
 *
 * It does not check who the request is from. Callers pass the acting member, and the rules above are
 * checked against their role in the tenant of the membership being changed, so a membership of one
 * tenant can never be changed on the word of a member of another.
 */
final readonly class MemberManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserTenantRepository $userTenantRepository,
        private TenantRoles $roles,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws MemberException
     */
    public function changeRole(UserTenantInterface $membership, string $role, UserInterface $actor): void
    {
        if (! $this->roles->has($role)) {
            throw MemberException::unknownRole($role);
        }

        $previous = $membership->getRole();

        if ($previous === $role) {
            return;
        }

        $actorRole = $this->actorRole($membership, $actor);

        $this->assertMayManage($actorRole, $previous);

        if (! in_array($role, $this->roles->assignableBy($actorRole), strict: true)) {
            throw MemberException::notAllowed('The actor cannot hand out the role "' . $role . '".');
        }

        if ($previous === $this->roles->highest()) {
            $this->assertNotLastOwner($membership);
        }

        $membership->setRole($role);
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new MemberRoleChangedEvent($membership, $previous, $actor));
    }

    /**
     * @throws MemberException
     */
    public function deactivate(UserTenantInterface $membership, UserInterface $actor): void
    {
        $this->assertMayManage($this->actorRole($membership, $actor), $membership->getRole());

        if (! $membership->isActive()) {
            return;
        }

        $this->assertNotLastOwner($membership);

        $membership->deactivate();
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new MemberDeactivatedEvent($membership, $actor));
    }

    /**
     * @throws MemberException
     */
    public function reactivate(UserTenantInterface $membership, UserInterface $actor): void
    {
        $this->assertMayManage($this->actorRole($membership, $actor), $membership->getRole());

        if ($membership->isActive()) {
            return;
        }

        $membership->reactivate();
        $this->entityManager->flush();
    }

    /**
     * @throws MemberException
     */
    public function remove(UserTenantInterface $membership, UserInterface $actor): void
    {
        $this->assertMayManage($this->actorRole($membership, $actor), $membership->getRole());

        $this->delete($membership, $actor);
    }

    /**
     * A member leaves the tenant on their own. Any role may; the last owner may not.
     *
     * @throws MemberException
     */
    public function leave(UserTenantInterface $membership): void
    {
        $this->delete($membership, $membership->getUser());
    }

    /**
     * Makes `$target` an owner and steps the owner who hands over down. Only an owner can do it,
     * and only to an active member of the same tenant.
     *
     * @throws MemberException
     */
    public function transferOwnership(UserTenantInterface $target, UserInterface $actor): void
    {
        $owner = $this->roles->highest();
        $stepDown = $this->roles->stepDown();

        $current = $this->userTenantRepository->findMembership($actor, $target->getTenant());

        if (! $current instanceof UserTenantInterface || ! $current->isActive() || $current->getRole() !== $owner) {
            throw MemberException::notAllowed('Only an owner can hand ownership on.');
        }

        if ($current->getId()->equals($target->getId())) {
            throw MemberException::notAllowed('Ownership cannot be handed to the member who holds it.');
        }

        if (! $target->isActive()) {
            throw MemberException::notAllowed('Ownership cannot be handed to a deactivated member.');
        }

        if ($stepDown === $owner) {
            throw MemberException::notAllowed('Ownership cannot be handed on when only one role is configured.');
        }

        $targetPrevious = $target->getRole();

        if ($targetPrevious === $owner) {
            return;
        }

        $target->setRole($owner);
        $current->setRole($stepDown);
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new MemberRoleChangedEvent($target, $targetPrevious, $actor));
        $this->eventDispatcher->dispatch(new MemberRoleChangedEvent($current, $owner, $actor));
    }

    private function delete(UserTenantInterface $membership, UserInterface $actor): void
    {
        if ($membership->isActive()) {
            $this->assertNotLastOwner($membership);
        }

        $tenant = $membership->getTenant();
        $user = $membership->getUser();
        $role = $membership->getRole();

        $this->entityManager->remove($membership);
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new MemberRemovedEvent($tenant, $user, $role, $actor));
    }

    private function actorRole(UserTenantInterface $membership, UserInterface $actor): string
    {
        $role = $this->userTenantRepository->findRole($actor, $membership->getTenant());

        if ($role === null || ! $this->roles->isAtLeast($role, $this->roles->manager())) {
            throw MemberException::notAllowed('Only a member with the manager role or above can change members.');
        }

        return $role;
    }

    /**
     * A manager acts on members ranking below the highest role. The highest role is managed by itself.
     */
    private function assertMayManage(string $actorRole, string $targetRole): void
    {
        if ($targetRole === $this->roles->highest() && $actorRole !== $this->roles->highest()) {
            throw MemberException::notAllowed('Only an owner can change an owner.');
        }
    }

    private function assertNotLastOwner(UserTenantInterface $membership): void
    {
        if (
            $membership->isActive()
            && $membership->getRole() === $this->roles->highest()
            && $this->userTenantRepository->countActive($membership->getTenant(), $this->roles->highest()) <= 1
        ) {
            throw new LastOwnerException();
        }
    }
}
