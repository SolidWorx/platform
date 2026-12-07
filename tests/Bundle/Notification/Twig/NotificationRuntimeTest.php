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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Twig;

use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\NotificationBundle\Twig\NotificationExtension;
use SolidWorx\Platform\NotificationBundle\Twig\NotificationRuntime;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\Notification\Controller\NotificationControllerTestKernel;
use SolidWorx\Platform\Tests\Bundle\Notification\Controller\NotificationWebTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUser;
use Twig\Environment;

#[CoversClass(NotificationRuntime::class)]
#[CoversClass(NotificationExtension::class)]
final class NotificationRuntimeTest extends NotificationWebTestCase
{
    private const string TEMPLATE = '{{ notification_count() }}|{{ notifications()|map(n => n.title)|join(",") }}|{{ notification_support_id() }}';

    public function testAnonymousGetsNothing(): void
    {
        $this->notification('Visible');

        self::assertSame('0||', $this->render(self::TEMPLATE));
    }

    public function testNonPlatformUserGetsNothing(): void
    {
        $this->notification('Visible');
        $this->login(new InMemoryUser('bob', password: null));

        self::assertSame('0||', $this->render(self::TEMPLATE));
    }

    public function testActiveNotificationsForTheUser(): void
    {
        $this->notification('Old', publishedAt: '2026-05-01');
        $this->notification('New', publishedAt: '2026-05-02', level: Level::Urgent);
        $this->notification('Expired', expiresAt: '2026-05-20');
        $this->notification('Other user', recipientId: self::ulid());
        $this->notification('Other tenant', tenantId: self::ulid());
        $dismissed = $this->notification('Dismissed');
        $entityManager = $this->entityManager();
        $entityManager->persist(new Dismissal($dismissed, $this->user->getId()));
        $entityManager->flush();

        $this->login($this->user);

        self::assertSame('2|New,Old|' . NotificationControllerTestKernel::INSTALL_ID, $this->render(self::TEMPLATE));
        self::assertSame('New', $this->render('{{ notifications("urgent")|map(n => n.title)|join(",") }}'));
        self::assertSame('New', $this->render('{{ notifications(limit: 1)|map(n => n.title)|join(",") }}'));
    }

    public function testTenantScoping(): void
    {
        $tenant = self::ulid();
        $this->notification('Mine', tenantId: $tenant);
        $this->notification('Other tenant', tenantId: self::ulid());

        $this->login($this->user);
        self::service(TenantContext::class)->setTenant($tenant);

        self::assertSame('1|Mine|' . $tenant, $this->render(self::TEMPLATE));
    }

    public function testSupportIdIsEmptyWithoutTenantOrInstallId(): void
    {
        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        $runtime = new NotificationRuntime(
            self::createStub(NotificationRepository::class),
            $security,
            new MockClock(),
            installId: null,
            tenantContext: new TenantContext(new EventDispatcher()),
        );

        self::assertSame('', $runtime->supportId());
    }

    /**
     * The navbar and the mobile sidebar both render the bell: one query each per request, not per call.
     */
    public function testQueriesAreMemoisedUntilReset(): void
    {
        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $repository = $this->createMock(NotificationRepository::class);
        $repository->expects(self::exactly(2))->method('countActive')->willReturn(3);
        $repository->expects(self::exactly(3))->method('findActive')->willReturn([]);

        $runtime = new NotificationRuntime($repository, $security, new MockClock(), installId: null, tenantContext: new TenantContext(new EventDispatcher()));

        self::assertSame(3, $runtime->count());
        self::assertSame(3, $runtime->count());
        $runtime->notifications();
        $runtime->notifications();
        // A different level or limit is a different query.
        $runtime->notifications('urgent', 1);
        $runtime->notifications('urgent', 1);

        $runtime->reset();

        $runtime->count();
        $runtime->notifications();
    }

    private function login(SecurityUser $user): void
    {
        self::service(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function render(string $template): string
    {
        return self::service(Environment::class)->createTemplate($template)->render();
    }
}
