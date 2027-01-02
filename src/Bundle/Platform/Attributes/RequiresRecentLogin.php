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

namespace SolidWorx\Platform\PlatformBundle\Attributes;

use Attribute;

/**
 * Asks the user to confirm who they are when they signed in too long ago, and then brings them back.
 *
 * For a page or action that a stranger at an unlocked computer must not reach, such as changing the
 * address an account belongs to. Works on a controller, and on an action of a Live Component. Keep the
 * check that someone is signed in: this attribute only looks at how long ago that was.
 *
 * `platform.security.recent_login.lifetime` is how long a sign-in counts as recent.
 */
#[Attribute(flags: Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class RequiresRecentLogin
{
}
