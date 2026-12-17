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

namespace SolidWorx\Platform\NotificationBundle\Entity;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * Deliberately not TenantAwareInterface: remote notifications have a null tenant and must stay visible.
 *
 * Every column name is pinned, here and in Dismissal and SyncState: apps differ in naming strategy, and a
 * hosting console may write these rows directly, so the names are a contract.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'platform_notification')]
#[ORM\UniqueConstraint(name: 'uniq_notification_remote_tenant', columns: ['remote_id', 'tenant_id'])]
#[ORM\Index(name: 'idx_notification_tenant_published', columns: ['tenant_id', 'published_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $id;

    /**
     * Local arrival time; the join cutoff compares against it, not publishedAt.
     */
    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(type: Types::STRING, length: 16, enumType: Source::class)]
        private readonly Source $source,
        #[ORM\Column(type: Types::STRING, length: 16, enumType: Level::class)]
        private Level $level,
        #[ORM\Column(type: Types::STRING, length: 16, enumType: Audience::class)]
        private Audience $audience,
        #[ORM\Column(type: Types::STRING, length: 120)]
        private string $title,
        #[ORM\Column(type: Types::TEXT)]
        private string $body,
        #[ORM\Column(name: 'published_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $publishedAt,
        #[ORM\Column(name: 'remote_id', type: Types::STRING, nullable: true)]
        private readonly ?string $remoteId = null,
        #[ORM\Column(name: 'tenant_id', type: UlidType::NAME, nullable: true)]
        private readonly ?Ulid $tenantId = null,
        #[ORM\Column(name: 'recipient_id', type: UlidType::NAME, nullable: true)]
        private readonly ?Ulid $recipientId = null,
        #[ORM\Column(type: Types::STRING, nullable: true)]
        private ?string $kind = null,
        #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $expiresAt = null,
        ?Ulid $id = null,
        ?DateTimeImmutable $createdAt = null,
    ) {
        $this->id = $id ?? new Ulid();
        $this->createdAt = $createdAt ?? CarbonImmutable::now();
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getSource(): Source
    {
        return $this->source;
    }

    public function getRemoteId(): ?string
    {
        return $this->remoteId;
    }

    public function getTenantId(): ?Ulid
    {
        return $this->tenantId;
    }

    public function getRecipientId(): ?Ulid
    {
        return $this->recipientId;
    }

    public function getLevel(): Level
    {
        return $this->level;
    }

    public function getAudience(): Audience
    {
        return $this->audience;
    }

    public function getKind(): ?string
    {
        return $this->kind;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getPublishedAt(): DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt instanceof DateTimeImmutable && $this->expiresAt <= $now;
    }

    public function updateFromRemote(
        Level $level,
        Audience $audience,
        ?string $kind,
        string $title,
        string $body,
        DateTimeImmutable $publishedAt,
        ?DateTimeImmutable $expiresAt,
    ): void {
        $this->level = $level;
        $this->audience = $audience;
        $this->kind = $kind;
        $this->title = $title;
        $this->body = $body;
        $this->publishedAt = $publishedAt;
        $this->expiresAt = $expiresAt;
    }

    /**
     * A new version replaces the release notice. It counts as arriving now, so users who joined after the
     * previous release still see it.
     */
    public function refreshRelease(string $title, string $body, DateTimeImmutable $now): void
    {
        $this->title = $title;
        $this->body = $body;
        $this->publishedAt = $now;
        $this->createdAt = $now;
    }
}
