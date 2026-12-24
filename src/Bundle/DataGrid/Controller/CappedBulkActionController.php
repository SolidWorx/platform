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

namespace SolidWorx\Platform\DataGridBundle\Controller;

use Pentiminax\UX\DataTables\Ajax\AjaxDataTableRegistry;
use Pentiminax\UX\DataTables\Ajax\ResolvedDataTable;
use Pentiminax\UX\DataTables\Controller\AjaxBulkController;
use Pentiminax\UX\DataTables\Controller\AjaxBulkQueryDto;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_filter;
use function array_unique;
use function count;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function json_decode;

/**
 * Refuses a bulk action over more rows than the grid allows, before upstream's
 * {@see AjaxBulkController} runs it.
 *
 * The cap is `#[GridOptions(maxSelection: ...)]`, or `datagrid.bulk.max_selection`. A selection of
 * explicit rows counts them; "every matching row" counts the rows the displayed request matches,
 * before any row the user unchecked afterwards is taken off. The selection is refused rather than
 * truncated, so a bulk action never silently skips rows the user meant to change.
 */
final readonly class CappedBulkActionController
{
    public function __construct(
        #[AutowireDecorated]
        private AjaxBulkController $inner,
        #[Autowire(service: 'datatables.ajax.registry')]
        private AjaxDataTableRegistry $registry,
        private DataTableRuntime $runtime,
        private AuthorizationCheckerInterface $authorizationChecker,
        private TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform_datagrid.bulk.max_selection')]
        private int $maxSelection,
    ) {
    }

    public function __invoke(Request $request, #[MapRequestPayload] AjaxBulkQueryDto $payload): Response
    {
        $table = $this->registry->resolveAction($payload->dataTable);
        $permission = $table->definition->table->getPermission();

        // Upstream refuses a user who may not see the table; counting its rows first would tell
        // that user how many there are.
        if ($permission !== null && ! $this->authorizationChecker->isGranted($permission)) {
            return ($this->inner)($request, $payload);
        }

        $max = GridOptions::of($table->dataTableClass)->maxSelection ?? $this->maxSelection;
        $count = $payload->allMatching ? $this->countMatching($request, $table, $payload->query) : $this->countIds($payload->ids);

        if ($count !== null && $count > $max) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->translator->trans('datagrid.bulk.selection_too_large', [
                    '%count%' => $count,
                    '%max%' => $max,
                ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return ($this->inner)($request, $payload);
    }

    /**
     * @param list<mixed> $ids
     */
    private function countIds(array $ids): int
    {
        return count(array_unique(array_filter(
            $ids,
            static fn (mixed $id): bool => is_int($id) || (is_string($id) && $id !== ''),
        )));
    }

    /**
     * How many rows the request the table was displaying matches, read from the table's own data
     * response, so the count applies the same scope, search and filters as the selection. Null
     * when the table answers no count, which leaves the decision to upstream.
     *
     * @param array<string, mixed> $query
     */
    private function countMatching(Request $request, ResolvedDataTable $table, array $query): ?int
    {
        $displayed = [
            ...$query,
            'draw' => 1,
            'start' => 0,
            'length' => 1,
        ];

        $response = $this->runtime->respond($table->table, $request->duplicate($displayed, $displayed));

        if (! $response instanceof JsonResponse) {
            return null;
        }

        $data = json_decode((string) $response->getContent(), associative: true);
        $filtered = is_array($data) ? ($data['recordsFiltered'] ?? null) : null;

        return is_numeric($filtered) ? (int) $filtered : null;
    }
}
