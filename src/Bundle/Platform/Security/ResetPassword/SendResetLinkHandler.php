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

namespace SolidWorx\Platform\PlatformBundle\Security\ResetPassword;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Translation\LocaleSwitcher;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;

#[AsMessageHandler]
final readonly class SendResetLinkHandler
{
    public function __construct(
        private ResetPasswordMailer $mailer,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function __invoke(SendResetLink $message): void
    {
        $this->localeSwitcher->runWithLocale($message->locale, fn (): ?ResetPasswordToken => $this->mailer->send($message->email));
    }
}
