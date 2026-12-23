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

use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The members page of the tenant in scope. Every member can read it; what they can change depends on
 * their role, which the `<twig:Platform:Tenant:Members />` component decides.
 */
#[AsTaggedItem(index: 'controller.service_arguments')]
#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class ShowMembers extends BaseController
{
    public const string ROUTE_NAME = 'solidworx_platform_tenant_members';

    public function __construct(
        private readonly TenantRoles $roles,
        #[Autowire(param: 'solidworx_platform_ui.template.tenant_members')]
        private readonly string $template,
    ) {
    }

    #[Route(path: '/tenant/members', name: self::ROUTE_NAME, methods: ['GET'])]
    public function __invoke(): Response
    {
        $this->denyAccessUnlessGranted(TenantRoleVoter::attributeFor($this->roles->lowest()));

        return $this->render($this->template);
    }
}
