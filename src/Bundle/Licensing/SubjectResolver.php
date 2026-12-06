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
 * Tells the bundle which subject (what a licence is bound to, e.g. a company or workspace) subject-scoped products
 * are bought for right now. The product itself (e.g. a template) is the entitlement, not the subject.
 */
interface SubjectResolver
{
    /**
     * The current subject identifier, or null when there is none.
     */
    public function current(): ?string;
}
