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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Invitation;

use const FILTER_VALIDATE_EMAIL;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationSentEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use function filter_var;
use function in_array;
use function mb_strtolower;
use function sprintf;
use function trim;

/**
 * Invites people to a tenant by email, and turns an accepted invitation into a membership.
 *
 * Inviting, resending and revoking need the {@see TenantPermission::INVITE} permission in the tenant (the manager role or above
 * by default), and only an owner can invite as an owner. Every invitation counts against the plan's `members` seats alongside the
 * members already in: {@see MemberSeats} is asked before one is created, and before an expired one is opened again.
 */
final readonly class InvitationManager
{
    /**
     * @param class-string<UserTenantInterface> $userTenantClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private InvitationRepository $invitationRepository,
        private UserTenantRepository $userTenantRepository,
        private TenantRoleProviderInterface $roles,
        private TenantPermissionChecker $permissions,
        private InvitationTokens $tokens,
        private InvitationMailer $mailer,
        private MemberSeats $seats,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.models.user_tenant')]
        private string $userTenantClass,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.lifetime')]
        private int $lifetime,
    ) {
    }

    /**
     * @throws MemberException
     */
    public function invite(TenantInterface $tenant, string $email, string $role, UserInterface $inviter): Invitation
    {
        $email = mb_strtolower(trim($email));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new MemberException('The address is not a valid email address.', 'members.error.invalid_email');
        }

        if (! $this->roles->has($tenant, $role)) {
            throw MemberException::unknownRole($role);
        }

        $this->assertMayInvite($tenant, $inviter, $role);

        ['token' => $token, 'hash' => $hash] = $this->tokens->generate();

        $invitation = $this->userTenantRepository->withLockOn($tenant, function () use ($tenant, $email, $role, $hash, $inviter): Invitation {
            $this->assertMayOpen($tenant, $email);

            $invitation = new Invitation($tenant, $email, $role, $hash, $inviter, $this->expiry());

            $this->entityManager->persist($invitation);
            $this->entityManager->flush();

            return $invitation;
        });

        $this->send($invitation, $token, resent: false);

        return $invitation;
    }

    /**
     * Sends the invitation again with a new token and a new lifetime; the link sent before stops
     * working. An invitation that expired can be sent again; one that was accepted or revoked cannot.
     *
     * @throws MemberException
     */
    public function resend(Invitation $invitation, UserInterface $actor): void
    {
        $this->assertMayManage($invitation, $actor);

        if ($invitation->isAccepted() || $invitation->isRevoked()) {
            throw new MemberException('Only an open invitation can be sent again.', 'members.error.invitation_closed');
        }

        ['token' => $token, 'hash' => $hash] = $this->tokens->generate();

        $this->userTenantRepository->withLockOn($invitation->getTenant(), function () use ($invitation, $hash): void {
            // It gave up its seat when it expired, and the person may have joined or been invited since.
            if ($invitation->isExpired()) {
                $this->assertMayOpen($invitation->getTenant(), $invitation->getEmail());
            }

            $invitation->renew($hash, $this->expiry());
            $this->entityManager->flush();
        });

        $this->send($invitation, $token, resent: true);
    }

    /**
     * @throws MemberException
     */
    public function revoke(Invitation $invitation, UserInterface $actor): void
    {
        $this->assertMayManage($invitation, $actor);

        if ($invitation->isAccepted()) {
            throw new MemberException('An accepted invitation cannot be revoked.', 'members.error.invitation_closed');
        }

        $invitation->revoke();
        $this->entityManager->flush();
    }

    /**
     * The invitation a link opens, if the link still works.
     *
     * @throws MemberException with a reason: not found, revoked, accepted or expired
     */
    public function find(string $token): Invitation
    {
        $hash = $this->tokens->hashOf($token);
        $invitation = $hash === null ? null : $this->invitationRepository->findOneByTokenHash($hash);

        if (! $invitation instanceof Invitation) {
            throw new MemberException('The invitation link is not valid.', 'invitation.error.invalid');
        }

        if ($invitation->isRevoked()) {
            throw new MemberException('The invitation was revoked.', 'invitation.error.revoked');
        }

        if ($invitation->isAccepted()) {
            throw new MemberException('The invitation was used already.', 'invitation.error.used');
        }

        if ($invitation->isExpired()) {
            throw new MemberException('The invitation expired.', 'invitation.error.expired');
        }

        return $invitation;
    }

    /**
     * Whether an account exists for the address the invitation was sent to.
     */
    public function findInvitedUser(Invitation $invitation): ?UserInterface
    {
        return $this->findUserByEmail($invitation->getEmail());
    }

    private function findUserByEmail(string $email): ?UserInterface
    {
        $user = $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(UserInterface::class, 'u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower($email))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $user instanceof UserInterface ? $user : null;
    }

    /**
     * Joins `$user` to the tenant the invitation is for, with the role it names.
     *
     * The user must have the address the invitation was sent to; being signed in is not enough.
     *
     * @throws MemberException
     */
    public function accept(Invitation $invitation, UserInterface $user, bool $newUser = false): UserTenantInterface
    {
        $membership = $this->userTenantRepository->withLockOn($invitation->getTenant(), fn (): UserTenantInterface => $this->join($invitation, $user));

        $this->eventDispatcher->dispatch(new InvitationAcceptedEvent($invitation, $membership, $newUser));

        return $membership;
    }

    /**
     * @throws MemberException
     */
    private function join(Invitation $invitation, UserInterface $user): UserTenantInterface
    {
        // It may have been used or revoked while this request waited for the lock.
        $this->entityManager->refresh($invitation);

        if (! $invitation->isPending()) {
            throw new MemberException('The invitation can no longer be accepted.', 'invitation.error.invalid');
        }

        if (mb_strtolower((string) $user->getEmail()) !== $invitation->getEmail()) {
            throw new MemberException('The invitation was sent to another address.', 'invitation.error.wrong_email');
        }

        $membership = $this->userTenantRepository->findMembership($user, $invitation->getTenant());

        if ($membership instanceof UserTenantInterface && ! $membership->isActive()) {
            throw MemberException::notAllowed('A deactivated member cannot rejoin with an invitation.');
        }

        if (! $membership instanceof UserTenantInterface) {
            $role = $this->roles->has($invitation->getTenant(), $invitation->getRole()) ? $invitation->getRole() : $this->roles->lowest($invitation->getTenant());
            $membership = new $this->userTenantClass($user, $invitation->getTenant(), $role);
            $this->entityManager->persist($membership);
        }

        $invitation->markAccepted();
        $this->entityManager->flush();

        return $membership;
    }

    private function send(Invitation $invitation, string $token, bool $resent): void
    {
        try {
            $this->mailer->send($invitation, $token);
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('The invitation email could not be sent.', [
                'exception' => $exception,
            ]);

            // The invitation is kept, so it can be sent again from the list.
            throw new MemberException(sprintf('The invitation email could not be sent: %s', $exception->getMessage()), 'members.error.email_failed', previous: $exception);
        }

        $this->eventDispatcher->dispatch(new InvitationSentEvent($invitation, $resent));
    }

    /**
     * Whether the address can have a new open invitation: not a member, not invited, and a seat free.
     */
    private function assertMayOpen(TenantInterface $tenant, string $email): void
    {
        $existing = $this->findUserByEmail($email);

        if ($existing instanceof UserInterface && $this->userTenantRepository->findMembership($existing, $tenant) instanceof UserTenantInterface) {
            throw new MemberException('The person is already a member.', 'members.error.already_member');
        }

        if ($this->invitationRepository->findPendingForEmail($tenant, $email) instanceof Invitation) {
            throw new MemberException('The person already has an open invitation.', 'members.error.already_invited');
        }

        $this->seats->assertFree($tenant);
    }

    private function assertMayInvite(TenantInterface $tenant, UserInterface $inviter, string $role): void
    {
        $actorRole = $this->userTenantRepository->findRole($inviter, $tenant);

        if ($actorRole === null || ! $this->permissions->isGranted($inviter, TenantPermission::INVITE, $tenant) || ! in_array($role, $this->roles->assignableBy($tenant, $actorRole), strict: true)) {
            throw MemberException::notAllowed('The inviter cannot invite with this role.');
        }
    }

    private function assertMayManage(Invitation $invitation, UserInterface $actor): void
    {
        $actorRole = $this->userTenantRepository->findRole($actor, $invitation->getTenant());

        if ($actorRole === null || ! $this->permissions->isGranted($actor, TenantPermission::INVITE, $invitation->getTenant())) {
            throw MemberException::notAllowed('The actor is not allowed to manage invitations.');
        }

        if ($invitation->getRole() === TenantRole::OWNER && $actorRole !== TenantRole::OWNER) {
            throw MemberException::notAllowed('Only an owner can manage an owner invitation.');
        }
    }

    private function expiry(): DateTimeImmutable
    {
        return CarbonImmutable::now()->addSeconds($this->lifetime);
    }
}
