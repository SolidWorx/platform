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

use const JSON_THROW_ON_ERROR;
use InvalidArgumentException;
use JsonException;
use SolidWorx\Platform\DataGridBundle\Grid\DataGridRegistry;
use SolidWorx\Platform\DataGridBundle\Preferences\Density;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferences;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferenceStorageInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use function array_is_list;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function json_decode;

/**
 * `POST /datagrid/preferences/{grid}` saves the signed-in user's column visibility and row
 * density for one grid. Only routed when `datagrid.preferences.enabled` is on.
 *
 * It is the user's own state, so it only ever writes the current user's preferences. The request
 * must carry the `datagrid_preferences` CSRF token in the `X-CSRF-Token` header and a JSON body,
 * which a cross-site form cannot send, and must name a registered grid.
 */
final readonly class SaveGridPreferencesController
{
    public const string ROUTE = 'solidworx_platform_datagrid_preferences';

    public const string PATH = '/datagrid/preferences/{grid}';

    public const string CSRF_TOKEN_ID = 'datagrid_preferences';

    public const string CSRF_HEADER = 'X-CSRF-Token';

    public function __construct(
        private DataGridRegistry $registry,
        private GridPreferenceStorageInterface $storage,
        private TokenStorageInterface $tokenStorage,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ?CsrfTokenManagerInterface $csrfTokenManager = null,
    ) {
    }

    public function __invoke(Request $request, string $grid): Response
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        if (! $user instanceof UserInterface || ! $this->authorizationChecker->isGranted('IS_AUTHENTICATED')) {
            return $this->error('Sign in to save grid preferences.', Response::HTTP_UNAUTHORIZED);
        }

        $token = $request->headers->get(self::CSRF_HEADER);

        if (! $this->csrfTokenManager instanceof CsrfTokenManagerInterface || $token === null || ! $this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $token))) {
            return $this->error('The CSRF token is invalid.', Response::HTTP_FORBIDDEN);
        }

        if ($request->getContentTypeFormat() !== 'json') {
            return $this->error('Send the preferences as JSON.', Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }

        if (! in_array($grid, $this->registry->names(), strict: true)) {
            return $this->error('There is no such grid.', Response::HTTP_NOT_FOUND);
        }

        if (! $this->storage->supports($user)) {
            return $this->error('This user cannot store grid preferences.', Response::HTTP_NOT_FOUND);
        }

        $changes = $this->parse($request->getContent());

        if (! $changes instanceof GridPreferences) {
            return $this->error('The preferences are not valid.', Response::HTTP_BAD_REQUEST);
        }

        $this->storage->save($user, $grid, $this->storage->load($user, $grid)->merge($changes));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * `{"columns": {"name": true, ...}, "density": "compact"}`, either key optional.
     */
    private function parse(string $content): ?GridPreferences
    {
        try {
            $body = json_decode($content, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($body) || ($body !== [] && array_is_list($body))) {
            return null;
        }

        $columns = $body['columns'] ?? null;
        $density = $body['density'] ?? null;

        if ($columns !== null) {
            if (! is_array($columns) || ($columns !== [] && array_is_list($columns))) {
                return null;
            }

            foreach ($columns as $name => $visible) {
                if (! is_string($name) || ! is_bool($visible)) {
                    return null;
                }
            }
        }

        if ($density !== null && (! is_string($density) || ! Density::tryFrom($density) instanceof Density)) {
            return null;
        }

        try {
            /** @var array<string, bool>|null $columns */
            return new GridPreferences($columns, is_string($density) ? Density::from($density) : null);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse([
            'message' => $message,
        ], $status);
    }
}
