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

namespace SolidWorx\Platform\DataGridBundle\Twig\Components;

use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\DataGridBundle\Controller\SaveGridPreferencesController;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use SolidWorx\Platform\DataGridBundle\Grid\DataGridRegistry;
use SolidWorx\Platform\DataGridBundle\Preferences\Density;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferences;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferenceStorageInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * `<twig:Platform:DataGrid name="client" />` resolves the named grid from the
 * {@see DataGridRegistry} and renders it, so a page needs no controller
 * wiring at all.
 *
 * The table sits in a wrapper that carries the user's row density and the
 * options the platform's grid controller reads: the preferences endpoint, the
 * user's saved column visibility, keyset paging and the card layout.
 */
#[AsTwigComponent(name: 'Platform:DataGrid', template: '@DataGrid/components/data_grid.html.twig')]
final class DataGrid
{
    /**
     * The registered grid name, e.g. "client" for a `ClientDataGrid`.
     */
    public string $name;

    /**
     * The table element's id. Upstream derives it from the grid's short class
     * name, so a grid rendered twice on one page needs its own id the second
     * time.
     */
    public ?string $id = null;

    private ?GridPreferences $preferences = null;

    public function __construct(
        private readonly DataGridRegistry $registry,
        private readonly GridPreferenceStorageInterface $preferenceStorage,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'solidworx_platform_datagrid.preferences.enabled')]
        private readonly bool $preferencesEnabled,
        #[Autowire(param: 'solidworx_platform_datagrid.density')]
        private readonly string $defaultDensity,
        #[Autowire(param: 'solidworx_platform_datagrid.card_layout')]
        private readonly bool $cardLayout,
        private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
    ) {
    }

    public function getGrid(): AbstractDataGrid
    {
        return $this->registry->get($this->name);
    }

    /**
     * @return array<string, string>
     */
    public function getTableAttributes(): array
    {
        return $this->id === null ? [] : [
            'id' => $this->id,
        ];
    }

    public function getDensity(): string
    {
        return ($this->preferences()->density ?? Density::tryFrom($this->defaultDensity) ?? Density::Comfortable)->value;
    }

    /**
     * The density switch is only offered where the choice can be kept.
     */
    public function isDensityToggle(): bool
    {
        return $this->preferences() instanceof GridPreferences;
    }

    public function isKeyset(): bool
    {
        return GridOptions::of($this->getGrid()::class)->isKeyset();
    }

    /**
     * What the platform's grid controller reads from the wrapper's `data-datagrid-options`.
     *
     * @return array{keyset: bool, cardLayout: bool, preferences: array{url: string, token: string, columns: array<string, bool>|null}|null}
     */
    public function getOptions(): array
    {
        $preferences = $this->preferences();

        return [
            'keyset' => $this->isKeyset(),
            'cardLayout' => $this->cardLayout,
            'preferences' => $preferences instanceof GridPreferences && $this->csrfTokenManager instanceof CsrfTokenManagerInterface ? [
                'url' => $this->urlGenerator->generate(SaveGridPreferencesController::ROUTE, [
                    'grid' => $this->name,
                ]),
                'token' => $this->csrfTokenManager->getToken(SaveGridPreferencesController::CSRF_TOKEN_ID)->getValue(),
                'columns' => $preferences->columns,
            ] : null,
        ];
    }

    /**
     * The signed-in user's preferences for this grid, or null when they cannot be kept.
     */
    private function preferences(): ?GridPreferences
    {
        if (! $this->preferencesEnabled || ! $this->csrfTokenManager instanceof CsrfTokenManagerInterface) {
            return null;
        }

        $user = $this->tokenStorage->getToken()?->getUser();

        if (! $user instanceof UserInterface || ! $this->preferenceStorage->supports($user)) {
            return null;
        }

        return $this->preferences ??= $this->preferenceStorage->load($user, $this->name);
    }
}
