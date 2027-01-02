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
 * A user who keeps their address until a new one is confirmed.
 */
interface PendingEmailAwareInterface
{
    /**
     * The address the user asked for. Nothing is sent to it except the link to confirm it, and it cannot
     * be used to sign in.
     */
    public function getPendingEmail(): ?string;

    public function setPendingEmail(?string $email): static;

    /**
     * Called with the pending address once it is confirmed.
     */
    public function setEmail(string $email): static;
}
