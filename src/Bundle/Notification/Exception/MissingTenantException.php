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

namespace SolidWorx\Platform\NotificationBundle\Exception;

use LogicException;

final class MissingTenantException extends LogicException
{
    public function __construct()
    {
        parent::__construct('Multi-tenancy is enabled but no tenant was given and none is active; pass a tenant explicitly.');
    }
}
