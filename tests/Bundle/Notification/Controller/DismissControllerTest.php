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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\NotificationBundle\Controller\DismissController;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use function sprintf;

#[CoversClass(DismissController::class)]
final class DismissControllerTest extends NotificationWebTestCase
{
    public function testDismissesOwnNotificationOverXhr(): void
    {
        $notification = $this->notification(recipientId: $this->user->getId());
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(1, $this->dismissals());
        // Dismissing hides it for the user; the notification itself stays.
        self::assertInstanceOf(Notification::class, $this->entityManager()->find(Notification::class, $notification->getId()));
    }

    public function testXRequestedWithIsXhr(): void
    {
        $notification = $this->notification();
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(1, $this->dismissals());
    }

    public function testDismissesInCurrentTenant(): void
    {
        $tenant = self::ulid();
        $notification = $this->notification(tenantId: $tenant);
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TEST_TENANT' => (string) $tenant,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(1, $this->dismissals());
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('redirects')]
    public function testFormPostRedirects(array $server, string $location): void
    {
        $notification = $this->notification();
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), $server);

        self::assertResponseRedirects($location);
        self::assertSame(1, $this->dismissals());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function redirects(): iterable
    {
        // BrowserKit sends the previous page as Referer unless told otherwise.
        yield 'no referer' => [[
            'HTTP_REFERER' => '',
        ], '/notifications'];
        yield 'same-host referer' => [[
            'HTTP_REFERER' => 'http://localhost/dashboard?tab=1',
        ], 'http://localhost/dashboard?tab=1'];
        yield 'relative referer' => [[
            'HTTP_REFERER' => '/dashboard',
        ], '/dashboard'];
        yield 'foreign host' => [[
            'HTTP_REFERER' => 'https://evil.example/phish',
        ], '/notifications'];
        yield 'same host, other scheme' => [[
            'HTTP_REFERER' => 'https://localhost/dashboard',
        ], '/notifications'];
        yield 'protocol-relative' => [[
            'HTTP_REFERER' => '//evil.example/phish',
        ], '/notifications'];
        yield 'backslash protocol-relative' => [[
            'HTTP_REFERER' => '/\\evil.example/phish',
        ], '/notifications'];
        yield 'tab protocol-relative' => [[
            'HTTP_REFERER' => "/\t/evil.example/phish",
        ], '/notifications'];
        yield 'userinfo' => [[
            'HTTP_REFERER' => 'http://localhost@evil.example/phish',
        ], '/notifications'];
        yield 'host prefix' => [[
            'HTTP_REFERER' => 'http://localhost.evil.example/phish',
        ], '/notifications'];
        yield 'javascript' => [[
            'HTTP_REFERER' => 'javascript:alert(1)',
        ], '/notifications'];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('xhrOrForm')]
    public function testInvalidCsrfIsForbiddenAndDismissesNothing(?string $token, array $server): void
    {
        $notification = $this->notification();
        $this->client->loginUser($this->user);
        $this->csrf();

        $this->dismiss((string) $notification->getId(), $token, $server);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, $this->dismissals());
    }

    /**
     * @return iterable<string, array{?string, array<string, string>}>
     */
    public static function xhrOrForm(): iterable
    {
        yield 'missing, form' => [null, []];
        yield 'missing, xhr' => [null, [
            'HTTP_ACCEPT' => 'application/json',
        ]];
        yield 'wrong, form' => ['wrong', []];
        yield 'wrong, xhr' => ['wrong', [
            'HTTP_ACCEPT' => 'application/json',
        ]];
    }

    public function testOtherTenantsNotificationIsNotFound(): void
    {
        $notification = $this->notification(tenantId: self::ulid());
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TEST_TENANT' => (string) self::ulid(),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(0, $this->dismissals());
    }

    public function testTenantNotificationWithoutTenantIsNotFound(): void
    {
        $notification = $this->notification(tenantId: self::ulid());
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(0, $this->dismissals());
    }

    public function testOtherUsersNotificationIsNotFound(): void
    {
        $notification = $this->notification(recipientId: self::ulid());
        $this->client->loginUser($this->user);

        $this->dismiss((string) $notification->getId(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(0, $this->dismissals());
    }

    public function testUnknownIdIsNotFound(): void
    {
        $this->client->loginUser($this->user);

        $this->dismiss((string) new Ulid(), $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdIsNotFound(string $id): void
    {
        $this->client->loginUser($this->user);

        $this->dismiss($id, $this->csrf(), [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'garbage' => ['not-a-ulid'];
        yield 'uuid' => ['0190d1a2-7c3e-7b4f-8a1b-2c3d4e5f6a7b'];
        yield 'too long' => ['01J00000000000000000000000X'];
    }

    public function testAnonymousIsDenied(): void
    {
        $notification = $this->notification();

        $this->dismiss((string) $notification->getId(), 'any', [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN]);
        self::assertSame(0, $this->dismissals());
    }

    public function testDismissingTwiceIsIdempotent(): void
    {
        $notification = $this->notification();
        $this->client->loginUser($this->user);
        $token = $this->csrf();

        $this->dismiss((string) $notification->getId(), $token, [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $this->dismiss((string) $notification->getId(), $token, [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(1, $this->dismissals());
    }

    private function csrf(): string
    {
        $this->client->request('GET', '/_test/csrf');

        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * @param array<string, string> $server
     */
    private function dismiss(string $id, ?string $token, array $server = []): void
    {
        $this->client->request('POST', sprintf('/notifications/%s/dismiss', $id), $token === null ? [] : [
            '_token' => $token,
        ], server: $server);
    }
}
