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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use function array_map;

/**
 * Keeps what would have been sent.
 */
final class RecordingMailer implements MailerInterface
{
    /**
     * @var list<RawMessage>
     */
    public array $sent = [];

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        $this->sent[] = $message;
    }

    /**
     * @return list<string|null>
     */
    public function subjects(): array
    {
        return array_map(static fn (RawMessage $message): ?string => $message instanceof Email ? $message->getSubject() : null, $this->sent);
    }
}
