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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Tenant\Invitation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\TenantRedirector;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\InvitationRegistrationType;
use SolidWorx\Platform\PlatformBundle\Model\Tenant;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationSentEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitedUserFactory;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use function is_string;

#[CoversClass(AcceptInvitation::class)]
#[UsesClass(BaseController::class)]
#[UsesClass(RedirectResponse::class)]
#[UsesClass(TenantRedirector::class)]
#[UsesClass(TenantSessionStorage::class)]
#[UsesClass(InvitationManager::class)]
#[UsesClass(InvitationMailer::class)]
#[UsesClass(InvitationTokens::class)]
#[UsesClass(InvitationSentEvent::class)]
#[UsesClass(InvitationAcceptedEvent::class)]
#[UsesClass(Invitation::class)]
#[UsesClass(InvitationRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(EmailLinkContext::class)]
#[UsesClass(MemberSeats::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(TenantPermissionChecker::class)]
#[UsesClass(TenantPermissionVoter::class)]
#[UsesClass(ActorToken::class)]
#[UsesClass(TenantRole::class)]
#[UsesClass(Tenant::class)]
#[UsesClass(User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(TenantMetadataListener::class)]
#[UsesClass(TenantFilter::class)]
final class AcceptInvitationTest extends TenantOrmTestCase
{
    /**
     * The firewall has more authenticators than the login form (remember me, two-factor), and
     * Security::login() refuses to pick one: it has to be named.
     */
    public function testSigningUpJoinsTheTenantAndSignsInWithTheLoginForm(): void
    {
        $em = $this->createTenantEntityManager();
        $tenant = $this->persistTenant($em, 'Acme');
        $owner = $this->persistUser($em, 'owner@example.com');
        $this->persistMembership($em, $owner, $tenant, 'owner');
        // Persisted by the controller; the fixture only gives it the id the tests assign.
        $invited = $this->persistUser($em, 'new@example.com');
        $em->detach($invited);
        $em->flush();

        $registry = $this->createRegistry($em);
        $memberships = new UserTenantRepository($registry);
        $invitationRepository = new InvitationRepository($registry);
        $roles = new TenantRoles();
        $translator = PlatformTranslator::create();

        $token = '';
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static function (string $route, array $parameters) use (&$token): string {
            $token = is_string($parameters['token'] ?? null) ? $parameters['token'] : '';

            return '/invitation/' . $token;
        });

        $manager = new InvitationManager(
            $em,
            $invitationRepository,
            $memberships,
            $roles,
            TenantPermissions::checker($memberships, $roles),
            new InvitationTokens('secret'),
            new InvitationMailer(self::createStub(MailerInterface::class), $translator, new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack(), '', debug: true), $urls, 'email.html.twig', emailSubject: null),
            new MemberSeats($memberships, $invitationRepository, new NoopFeatureGate()),
            new EventDispatcher(),
            new NullLogger(),
            UserTenant::class,
            604800,
        );
        $manager->invite($tenant, 'new@example.com', 'member', $owner);

        $userFactory = self::createStub(InvitedUserFactory::class);
        $userFactory->method('create')->willReturn($invited);

        $passwordHasher = self::createStub(UserPasswordHasherInterface::class);
        $passwordHasher->method('hashPassword')->willReturn('hashed');

        $security = $this->createMock(Security::class);
        $security->expects($this->once())
            ->method('login')
            ->with($invited, 'form_login', 'main');

        $request = Request::create('/invitation/' . $token, 'POST');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $requestStack = new RequestStack([$request]);

        $sessionStorage = new TenantSessionStorage($requestStack, '_tenant_id');

        $formFactory = self::createStub(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($this->submittedForm());

        $container = new Container();
        $container->set('form.factory', $formFactory);
        $container->set('security.token_storage', new TokenStorage());

        $controller = new AcceptInvitation(
            $manager,
            $userFactory,
            $em,
            $passwordHasher,
            $security,
            $sessionStorage,
            new TenantRedirector($sessionStorage, $urls, defaultRoute: null),
            $translator,
            'invitation.html.twig',
            'main',
        );
        $controller->setContainer($container);

        $response = $controller($request, $token);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/', $response->getTargetUrl());
        $this->assertTrue($memberships->hasAccess($invited, $tenant));
        $this->assertEquals($tenant->getId(), $sessionStorage->getTenantId());
    }

    /**
     * @return FormInterface<mixed>
     */
    private function submittedForm(): FormInterface
    {
        $fields = [
            InvitationRegistrationType::FIRST_NAME => 'Ada',
            InvitationRegistrationType::LAST_NAME => 'Lovelace',
            InvitationRegistrationType::PASSWORD => 'a-long-password',
        ];

        $form = self::createStub(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(true);
        $form->method('get')->willReturnCallback(static function (string $name) use ($fields): FormInterface {
            $field = self::createStub(FormInterface::class);
            $field->method('getData')->willReturn($fields[$name] ?? null);

            return $field;
        });

        return $form;
    }
}
