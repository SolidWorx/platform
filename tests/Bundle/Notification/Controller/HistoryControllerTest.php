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
use SolidWorx\Platform\NotificationBundle\Controller\HistoryController;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use Symfony\Component\HttpFoundation\Response;
use function sprintf;

#[CoversClass(HistoryController::class)]
final class HistoryControllerTest extends NotificationWebTestCase
{
    public function testListsDismissedAndExpiredNotifications(): void
    {
        $this->notification('Active one', publishedAt: '2026-05-03');
        $this->notification('Expired one', publishedAt: '2026-05-02', expiresAt: '2026-05-20');
        $dismissed = $this->notification('Dismissed one', publishedAt: '2026-05-01');
        $entityManager = $this->entityManager();
        $entityManager->persist(new Dismissal($dismissed, $this->user->getId()));
        $entityManager->flush();

        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/notifications');

        self::assertResponseIsSuccessful();
        $items = $crawler->filter('.list-group-item');
        self::assertCount(3, $items);
        self::assertStringContainsString('Active one', $items->eq(0)->text());
        self::assertStringNotContainsString('Expired', $items->eq(0)->text());
        self::assertStringContainsString('Expired one', $items->eq(1)->text());
        self::assertCount(1, $items->eq(1)->filter('.badge:contains("Expired")'));
        self::assertStringContainsString('Dismissed one', $items->eq(2)->text());
        // Bodies go through notification_body().
        self::assertStringContainsString('<p>Body of Active one</p>', (string) $this->client->getResponse()->getContent());
    }

    public function testHidesOtherTenantsAndUsersNotifications(): void
    {
        $tenant = self::ulid();
        $this->notification('Mine', tenantId: $tenant, recipientId: $this->user->getId());
        $this->notification('Global');
        $this->notification('Other tenant', tenantId: self::ulid());
        $this->notification('Other user', tenantId: $tenant, recipientId: self::ulid());

        $this->client->loginUser($this->user);
        $this->client->request('GET', '/notifications', server: [
            'HTTP_X_TEST_TENANT' => (string) $tenant,
        ]);

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Mine', $content);
        self::assertStringContainsString('Global', $content);
        self::assertStringNotContainsString('Other tenant', $content);
        self::assertStringNotContainsString('Other user', $content);
        self::assertSelectorTextContains('footer', sprintf('Support ID: %s', $tenant));
    }

    public function testPaginates(): void
    {
        for ($i = 1; $i <= 26; ++$i) {
            $this->notification(sprintf('Item %02d', $i), publishedAt: sprintf('2026-05-01 00:%02d:00', $i));
        }

        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/notifications');
        self::assertCount(25, $crawler->filter('.list-group-item'));
        self::assertStringContainsString('Item 26', $crawler->filter('.list-group-item')->first()->text());
        self::assertCount(0, $crawler->filter('a[rel="prev"]'));
        self::assertSame('/notifications?page=2', $crawler->filter('a[rel="next"]')->attr('href'));

        $crawler = $this->client->request('GET', '/notifications?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.list-group-item'));
        self::assertStringContainsString('Item 01', $crawler->filter('.list-group-item')->text());
        self::assertSame('/notifications?page=1', $crawler->filter('a[rel="prev"]')->attr('href'));
        self::assertCount(0, $crawler->filter('a[rel="next"]'));
    }

    public function testNoNextLinkWhenThePageIsExactlyFull(): void
    {
        for ($i = 1; $i <= 25; ++$i) {
            $this->notification(sprintf('Item %02d', $i));
        }

        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/notifications');

        self::assertCount(25, $crawler->filter('.list-group-item'));
        self::assertCount(0, $crawler->filter('a[rel="next"]'));
    }

    public function testInvalidPageFallsBackToFirst(): void
    {
        $this->notification('Only');
        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/notifications?page=-3');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.list-group-item'));
        self::assertCount(0, $crawler->filter('a[rel="prev"]'));
    }

    public function testEmptyHistory(): void
    {
        $this->client->loginUser($this->user);

        $this->client->request('GET', '/notifications');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No notifications');
        // No tenant: the install id is the support id.
        self::assertSelectorTextContains('footer', 'Support ID: ' . NotificationControllerTestKernel::INSTALL_ID);
    }

    public function testAnonymousIsDenied(): void
    {
        $this->client->request('GET', '/notifications');

        self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN]);
    }
}
