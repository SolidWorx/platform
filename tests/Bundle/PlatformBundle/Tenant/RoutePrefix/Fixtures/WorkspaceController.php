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
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use function array_keys;
use function implode;
use function is_string;

#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class WorkspaceController extends AbstractController
{
    /**
     * A page of a workspace with a form and a live component. The form redirects without naming the tenant.
     */
    #[Route(path: '/workspaces/{tenant}', name: 'workspace_show', methods: ['GET', 'POST'])]
    public function show(Request $request, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createFormBuilder()->add('name', TextType::class)->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $name = $form->get('name')->getData();
            $entityManager->persist(new TenantAwareItem(is_string($name) ? $name : ''));
            $entityManager->flush();

            return $this->redirectToRoute('workspace_show');
        }

        return $this->render('@RoutePrefix/workspace.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * A page the application forgot to give the tenant in its URL.
     */
    #[Route(path: '/forgotten', name: 'forgotten', methods: ['GET'])]
    public function forgotten(): Response
    {
        return new Response('rendered');
    }

    /**
     * A page of a package. Only the rule in the kernel's `access_control` keeps people out.
     *
     * @param array<string, mixed> $_route_params
     */
    #[Route(path: '/reports/{report}', name: 'reports', options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['GET'])]
    public function report(array $_route_params): Response
    {
        return new Response(implode(',', array_keys($_route_params)));
    }

    #[Route(path: '/workspaces', name: 'workspace_list', methods: ['GET'])]
    #[WithoutTenant]
    public function list(): Response
    {
        return $this->render('@RoutePrefix/list.html.twig');
    }
}
