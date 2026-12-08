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

namespace SolidWorx\Platform\Tests\Bundle\Saas\EventSubscriber;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SolidWorx\Platform\SaasBundle\Entity\WebhookEventLog;
use SolidWorx\Platform\SaasBundle\Enum\WebhookEventStatus;
use SolidWorx\Platform\SaasBundle\EventSubscriber\WebhookRequestLogSubscriber;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(WebhookRequestLogSubscriber::class)]
final class WebhookRequestLogSubscriberTest extends TestCase
{
    public function testAnAcceptedWebhookIsLoggedAsProcessed(): void
    {
        $log = $this->handle(new Response('', Response::HTTP_ACCEPTED));

        $this->assertSame(WebhookEventStatus::PROCESSED, $log->getStatus());
        $this->assertNull($log->getErrorMessage());
    }

    public function testARejectedWebhookIsLoggedAsFailed(): void
    {
        $log = $this->handle(new Response('Invalid authentication token.', Response::HTTP_UNAUTHORIZED));

        $this->assertSame(WebhookEventStatus::FAILED, $log->getStatus());
        $this->assertSame('HTTP 401: Invalid authentication token.', $log->getErrorMessage());
    }

    public function testAnExceptionKeepsItsMessageAfterTheErrorResponse(): void
    {
        $log = $this->handle(new Response('<html>error page</html>', Response::HTTP_INTERNAL_SERVER_ERROR), new RuntimeException('boom'));

        $this->assertSame(WebhookEventStatus::FAILED, $log->getStatus());
        $this->assertSame('[RuntimeException] boom', $log->getErrorMessage());
    }

    private function handle(Response $response, ?RuntimeException $exception = null): WebhookEventLog
    {
        $subscriber = new WebhookRequestLogSubscriber(self::createStub(EntityManagerInterface::class));
        $kernel = self::createStub(HttpKernelInterface::class);

        $request = Request::create('/webhook/lemon_squeezy', 'POST', content: '{}');
        $request->attributes->set('_route', '_webhook_controller');
        $request->attributes->set('type', 'lemon_squeezy');

        $subscriber->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));

        if ($exception instanceof RuntimeException) {
            $subscriber->onKernelException(new ExceptionEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $exception));
        }

        $subscriber->onKernelResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));

        $log = $request->attributes->get('_webhook_event_log');
        $this->assertInstanceOf(WebhookEventLog::class, $log);

        return $log;
    }
}
