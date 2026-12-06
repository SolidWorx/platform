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

namespace SolidWorx\Platform\NotificationBundle\Twig;

use Override;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use Symfony\Bridge\Twig\Extension\HtmlSanitizerExtension;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extra\Markdown\MarkdownRuntime;
use Twig\TwigFunction;

/**
 * Renders a notification body: `markdown_to_html` then `sanitize_html`. Remote bodies are untrusted, so templates
 * must render bodies only through `notification_body()`.
 *
 * `notification_count()`, `notifications()` and `notification_support_id()` come from {@see NotificationRuntime}.
 */
final class NotificationExtension extends AbstractExtension
{
    /**
     * @return list<TwigFunction>
     */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('notification_body', $this->body(...), [
                'needs_environment' => true,
                'is_safe' => ['html'],
            ]),
            new TwigFunction('notification_count', [NotificationRuntime::class, 'count']),
            new TwigFunction('notifications', [NotificationRuntime::class, 'notifications']),
            new TwigFunction('notification_support_id', [NotificationRuntime::class, 'supportId']),
        ];
    }

    public function body(Environment $twig, Notification $notification): string
    {
        $html = $twig->getRuntime(MarkdownRuntime::class)->convert($notification->getBody());

        return $twig->getExtension(HtmlSanitizerExtension::class)->sanitize(
            $html,
            match ($notification->getSource()) {
                Source::App => 'platform.notification_app',
                Source::Remote => 'platform.notification',
            },
        );
    }
}
