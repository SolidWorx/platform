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

namespace SolidWorx\Platform\LicensingBundle\Client\Exception;

use RuntimeException;

/**
 * Messages carry only an HTTP status and the spec error code, never keys, secrets or URLs.
 */
abstract class LicensingException extends RuntimeException
{
}
