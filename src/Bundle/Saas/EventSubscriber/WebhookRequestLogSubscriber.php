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

namespace SolidWorx\Platform\SaasBundle\EventSubscriber;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\SaasBundle\Entity\WebhookEventLog;
use SolidWorx\Platform\SaasBundle\Enum\WebhookEventStatus;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

final readonly class WebhookRequestLogSubscriber
{
    private const string REDACTED_VALUE = '[REDACTED]';

    /**
     * @var list<string>
     */
    private const array SENSITIVE_HEADERS = [
        'authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
        'x-auth-token',
        'x-hub-signature',
        'x-hub-signature-256',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if ($request->attributes->get('_route') !== '_webhook_controller') {
            return;
        }

        $gateway = $request->attributes->getString('type');
        $rawBody = $request->getContent();
        $decodedPayload = json_decode($rawBody, associative: true);
        /** @var array<string, mixed> $payload */
        $payload = is_array($decodedPayload) ? $decodedPayload : [];

        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = $this->isSensitiveHeader($name) ? self::REDACTED_VALUE : implode(', ', $values);
        }

        /** @var array<string, string> $headers */
        $log = new WebhookEventLog();
        $log->setGateway($gateway);
        $log->setPayload($payload);
        $log->setRequestHeaders($headers);
        $log->setStatus(WebhookEventStatus::RECEIVED);

        $this->entityManager->persist($log);
        $this->entityManager->flush();

        $request->attributes->set('_webhook_event_log', $log);
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -1024)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $log = $event->getRequest()->attributes->get('_webhook_event_log');

        // onKernelException already recorded the real error.
        if (! $log instanceof WebhookEventLog || $log->getStatus() === WebhookEventStatus::FAILED) {
            return;
        }

        // A rejected webhook (bad signature, malformed payload) is answered with an error
        // response rather than an exception, so the status code is what tells it apart.
        $response = $event->getResponse();

        if ($response->getStatusCode() >= Response::HTTP_BAD_REQUEST) {
            $log->setStatus(WebhookEventStatus::FAILED);
            $log->setErrorMessage(sprintf('HTTP %d: %s', $response->getStatusCode(), mb_substr((string) $response->getContent(), 0, 500)));
        } else {
            $log->setStatus(WebhookEventStatus::PROCESSED);
        }

        $log->setProcessedAt(CarbonImmutable::now());

        $this->entityManager->flush();
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -1024)]
    public function onKernelException(ExceptionEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $log = $event->getRequest()->attributes->get('_webhook_event_log');

        if (! $log instanceof WebhookEventLog) {
            return;
        }

        $throwable = $event->getThrowable();

        $log->setStatus(WebhookEventStatus::FAILED);
        $log->setErrorMessage($this->extractErrorMessage($throwable));
        $log->setProcessedAt(CarbonImmutable::now());

        $this->entityManager->flush();
    }

    private function extractErrorMessage(Throwable $throwable): string
    {
        return sprintf('[%s] %s', $throwable::class, $throwable->getMessage());
    }

    private function isSensitiveHeader(string $name): bool
    {
        return in_array(strtolower($name), self::SENSITIVE_HEADERS, strict: true);
    }
}
