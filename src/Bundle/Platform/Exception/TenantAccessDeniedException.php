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

namespace SolidWorx\Platform\PlatformBundle\Exception;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Thrown when an authenticated user attempts to enter a tenant they are not a member of.
 *
 * A 404 in an HTTP context, the same as for a tenant that does not exist, so that nobody can find out
 * which tenants there are.
 */
final class TenantAccessDeniedException extends NotFoundHttpException
{
}
