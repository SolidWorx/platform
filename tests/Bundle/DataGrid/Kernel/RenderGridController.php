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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Kernel;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders one grid through the `Platform:DataGrid` component, the way a page would.
 */
final readonly class RenderGridController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(string $name): Response
    {
        $template = $this->twig->createTemplate('{{ component("Platform:DataGrid", {name: name}) }}');

        return new Response($template->render([
            'name' => $name,
        ]));
    }
}
