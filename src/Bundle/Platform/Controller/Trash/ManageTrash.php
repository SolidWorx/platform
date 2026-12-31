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

namespace SolidWorx\Platform\PlatformBundle\Controller\Trash;

use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableType;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashManager;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_string;
use function str_starts_with;

/**
 * Restores an item from the trash, or deletes it for good.
 *
 * The item is looked up through the trash manager, so only an item of the tenant in scope is found;
 * anything else is a 404. Each action asks the voter attribute the item's type names
 * (`TRASH_RESTORE` and `TRASH_PURGE` by default) about that item.
 */
#[AsTaggedItem(index: 'controller.service_arguments')]
#[IsGranted(attribute: 'IS_AUTHENTICATED_REMEMBERED')]
final class ManageTrash extends BaseController
{
    public const string CSRF_TOKEN_ID = 'solidworx_platform_trash';

    public const string RESTORE_ROUTE = 'solidworx_platform_trash_restore';

    public const string PURGE_ROUTE = 'solidworx_platform_trash_purge';

    private const string TYPE_REQUIREMENT = '[a-z0-9_]+';

    private const string ID_REQUIREMENT = '[0-9A-Za-z_-]+';

    public function __construct(
        private readonly SoftDeleteRegistry $registry,
        private readonly TrashManager $trash,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/trash/{type}/{id}/restore', name: self::RESTORE_ROUTE, requirements: [
        'type' => self::TYPE_REQUIREMENT,
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function restore(Request $request, string $type, string $id): RedirectResponse
    {
        [$definition, $item] = $this->resolve($request, $type, $id);

        $this->denyAccessUnlessGranted($definition->restoreAttribute, $item);

        $this->trash->restore($item);

        return $this->back($request)->withFlash(Flash::Success, $this->translator->trans('trash.flash.restored', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    #[Route(path: '/trash/{type}/{id}/purge', name: self::PURGE_ROUTE, requirements: [
        'type' => self::TYPE_REQUIREMENT,
        'id' => self::ID_REQUIREMENT,
    ], options: [
        TenantRouteLoader::OPTION => true,
    ], methods: ['POST'])]
    public function purge(Request $request, string $type, string $id): RedirectResponse
    {
        [$definition, $item] = $this->resolve($request, $type, $id);

        $this->denyAccessUnlessGranted($definition->purgeAttribute, $item);

        $this->trash->purge($item);

        return $this->back($request)->withFlash(Flash::Success, $this->translator->trans('trash.flash.purged', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    /**
     * @return array{SoftDeletableType, SoftDeletableInterface}
     */
    private function resolve(Request $request, string $type, string $id): array
    {
        $token = $request->request->get('_token');

        if (! is_string($token) || ! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $definition = $this->registry->get($type);

        if (! $definition instanceof SoftDeletableType) {
            throw $this->createNotFoundException();
        }

        $item = $this->trash->find($definition, $id);

        if (! $item instanceof SoftDeletableInterface) {
            throw $this->createNotFoundException();
        }

        return [$definition, $item];
    }

    /**
     * Back to the page the action was started from. Only a path on this site is followed.
     */
    private function back(Request $request): RedirectResponse
    {
        $path = $request->request->get('_redirect');

        if (is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_starts_with($path, '/\\')) {
            return new RedirectResponse($path);
        }

        return new RedirectResponse($request->getBaseUrl() . '/');
    }
}
