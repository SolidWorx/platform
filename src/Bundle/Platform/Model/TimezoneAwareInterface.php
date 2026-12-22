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

namespace SolidWorx\Platform\PlatformBundle\Model;

/**
 * Something that carries an IANA timezone identifier, such as `Europe/Amsterdam`.
 *
 * Implemented by the user (see {@see UserPreferencesAwareInterface}) and by the tenant model, so
 * {@see \SolidWorx\Platform\PlatformBundle\Localization\UserClock} can walk user → tenant → app.
 * `null` means "no preference, use the next level".
 */
interface TimezoneAwareInterface
{
    public function getTimezone(): ?string;
}
