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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\RoutePrefix\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

/**
 * Lists the items of the tenant in scope and adds one, all through the Live Component endpoint.
 */
#[AsLiveComponent(name: 'ItemCounter', template: '@RoutePrefix/item_counter.html.twig')]
#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class ItemCounter
{
    use DefaultActionTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[LiveAction]
    public function add(): void
    {
        $this->entityManager->persist(new TenantAwareItem('live'));
        $this->entityManager->flush();
    }

    #[ExposeInTemplate]
    public function getCount(): int
    {
        return $this->entityManager->getRepository(TenantAwareItem::class)->count([]);
    }
}
