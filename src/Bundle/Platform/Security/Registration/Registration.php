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

namespace SolidWorx\Platform\PlatformBundle\Security\Registration;

/**
 * What the sign-up form collects. Replace the form with `platform.security.registration.form_type`; the
 * new one only has to fill in this object, which is how a form with one field for the whole name works.
 */
final class Registration
{
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $plainPassword = '';

    /**
     * The timezone of the browser, if the page knows it.
     */
    public ?string $timezone = null;
}
