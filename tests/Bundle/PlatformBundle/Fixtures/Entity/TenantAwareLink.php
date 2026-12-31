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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * Tenant-aware entity that points to other tenant-aware entities in every way an owning side can.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tenant_aware_link')]
class TenantAwareLink implements TenantAwareInterface
{
    use TenantAwareTrait;

    #[ORM\ManyToOne(targetEntity: TenantAwareItem::class)]
    public ?TenantAwareItem $first = null;

    #[ORM\ManyToOne(targetEntity: TenantAwareItem::class)]
    public ?TenantAwareItem $second = null;

    #[ORM\ManyToOne(targetEntity: SoftDeletableItem::class)]
    public ?SoftDeletableItem $trashable = null;

    /**
     * @var Collection<int, TenantAwareItem>
     */
    #[ORM\ManyToMany(targetEntity: TenantAwareItem::class)]
    #[ORM\JoinTable(name: 'tenant_aware_link_item')]
    public Collection $items;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UlidType::NAME)]
        private readonly Ulid $id,
    ) {
        $this->items = new ArrayCollection();
    }

    public function getId(): Ulid
    {
        return $this->id;
    }
}
