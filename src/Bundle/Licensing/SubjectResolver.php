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

namespace SolidWorx\Platform\LicensingBundle;

/**
 * Tells the bundle which subject (e.g. a template) subject-scoped products are bound to right now.
 */
interface SubjectResolver
{
    /**
     * The current subject identifier, or null when there is none.
     */
    public function current(): ?string;
}
