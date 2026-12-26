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

namespace SolidWorx\Platform\PlatformBundle\Entity;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\NilUlid;
use Symfony\Component\Uid\Ulid;

/**
 * An email invitation to join a tenant with a role.
 *
 * Only the hash of the invitation token is stored, so a copy of the database cannot be turned into
 * working invitation links. It is not tenant-aware on purpose: it is read while accepting, when the
 * person has no tenant in scope yet, so every query that lists invitations scopes them to a tenant by
 * hand (see {@see InvitationRepository}).
 */
#[ORM\Entity(repositoryClass: InvitationRepository::class)]
#[ORM\Table(name: Invitation::TABLE_NAME)]
#[ORM\Index(name: 'idx_invitation_tenant_email', fields: ['tenant', 'email'])]
#[ORM\UniqueConstraint(name: 'uniq_invitation_token_hash', fields: ['tokenHash'])]
class Invitation
{
    final public const string TABLE_NAME = 'platform_tenant_invitation';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'accepted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $revokedAt = null;

    /**
     * When the expiry was handled, not when the link stopped working: that is `expiresAt`.
     */
    #[ORM\Column(name: 'expired_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $expiredAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: TenantInterface::class)]
        #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private readonly TenantInterface $tenant,
        #[ORM\Column(name: 'email', type: Types::STRING, length: 255)]
        private readonly string $email,
        #[ORM\Column(name: 'role', type: Types::STRING, length: 64)]
        private string $role,
        #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64)]
        private string $tokenHash,
        #[ORM\ManyToOne(targetEntity: UserInterface::class)]
        #[ORM\JoinColumn(name: 'invited_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
        private readonly ?UserInterface $invitedBy,
        #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $expiresAt,
    ) {
        $this->id = new NilUlid();
        $this->createdAt = CarbonImmutable::now();
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getTenant(): TenantInterface
    {
        return $this->tenant;
    }

    /**
     * The address the invitation was sent to, lower-cased.
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): void
    {
        $this->role = $role;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getInvitedBy(): ?UserInterface
    {
        return $this->invitedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getAcceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function getRevokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }

    /**
     * When the invitation was marked as expired by `platform:invitations:expire`. Null for one that
     * expired since the last run, so ask {@see self::isExpired()} whether it still works.
     */
    public function getExpiredAt(): ?DateTimeImmutable
    {
        return $this->expiredAt;
    }

    public function isAccepted(): bool
    {
        return $this->acceptedAt instanceof DateTimeImmutable;
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt instanceof DateTimeImmutable;
    }

    public function isExpired(?DateTimeImmutable $now = null): bool
    {
        return $this->expiresAt <= ($now ?? CarbonImmutable::now());
    }

    /**
     * Still open: not accepted, not revoked and not yet expired.
     */
    public function isPending(?DateTimeImmutable $now = null): bool
    {
        return ! $this->isAccepted() && ! $this->isRevoked() && ! $this->isExpired($now);
    }

    /**
     * Replaces the token and starts a new lifetime. The previous token stops working at once.
     */
    public function renew(string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->expiredAt = null;
    }

    public function markAccepted(): void
    {
        $this->acceptedAt = CarbonImmutable::now();
    }

    public function revoke(): void
    {
        $this->revokedAt ??= CarbonImmutable::now();
    }
}
