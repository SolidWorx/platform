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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Event;

use Symfony\Contracts\EventDispatcher\Event;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Dispatched while the members table is built, so an application can add to it: columns after the
 * ones the platform shows, and entries in each row's action menu.
 *
 * Both are Twig templates, rendered once per row with `membership` (the `UserTenantInterface`), `row`
 * (the {@see \SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberRow}) and `manager` (whether the
 * signed-in user can manage members). A listener that checks nothing shows its column to every member of the
 * tenant, so check `manager` in the template when the data is for managers only.
 *
 *     #[AsEventListener]
 *     public function __invoke(MembersTableEvent $event): void
 *     {
 *         $event->addColumn('last_seen', 'Last seen', 'members/_last_seen.html.twig');
 *     }
 */
final class MembersTableEvent extends Event
{
    /**
     * @var array<string, array{label: string|TranslatableInterface, template: string}>
     */
    private array $columns = [];

    /**
     * @var list<string>
     */
    private array $actions = [];

    /**
     * @param string|TranslatableInterface $label the column heading; translate it yourself, or pass a
     *                                            `TranslatableMessage`
     */
    public function addColumn(string $key, string | TranslatableInterface $label, string $template): void
    {
        $this->columns[$key] = [
            'label' => $label,
            'template' => $template,
        ];
    }

    /**
     * Adds an entry to the row's action menu. The template renders one `<a class="dropdown-item">`,
     * or one `<form>` holding a button of that class.
     */
    public function addAction(string $template): void
    {
        $this->actions[] = $template;
    }

    /**
     * @return array<string, array{label: string|TranslatableInterface, template: string}>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * @return list<string>
     */
    public function getActions(): array
    {
        return $this->actions;
    }
}
