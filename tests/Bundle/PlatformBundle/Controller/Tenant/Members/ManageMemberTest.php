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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Tenant\Members;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\ManageInvitations;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\CurrentTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ManageMember;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ShowMembers;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Exception\LastOwnerException;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The members and invitation actions, wired to the real voter, rules and database: who is allowed to
 * do what, and that nothing reaches across tenants.
 */
#[CoversClass(ManageMember::class)]
#[CoversClass(ManageInvitations::class)]
#[CoversClass(ShowMembers::class)]
#[CoversClass(CurrentTenant::class)]
#[UsesClass(MemberSeats::class)]
#[UsesClass(BaseController::class)]
#[UsesClass(RedirectResponse::class)]
#[UsesClass(MemberManager::class)]
#[UsesClass(MemberException::class)]
#[UsesClass(LastOwnerException::class)]
#[UsesClass(InvitationManager::class)]
#[UsesClass(InvitationMailer::class)]
#[UsesClass(InvitationTokens::class)]
#[UsesClass(Invitation::class)]
#[UsesClass(InvitationRepository::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(TenantRepository::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(EmailLinkContext::class)]
#[UsesClass(TenantSessionStorage::class)]
#[UsesClass(AcceptInvitation::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class ManageMemberTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private Tenant $tenant;

    private TokenStorage $tokens;

    private ManageMember $members;

    private ManageInvitations $invitations;

    private ShowMembers $page;

    private User $owner;

    private User $admin;

    private User $member;

    private UserTenant $ownerMembership;

    private UserTenant $adminMembership;

    private UserTenant $memberMembership;

    private bool $csrfValid = true;

    private InvitationRepository $invitationRepository;

    private UserTenantRepository $membershipRepository;

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->csrfValid = true;

        $this->tenant = $this->persistTenant($this->em, 'Acme');
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->admin = $this->persistUser($this->em, 'admin@example.com');
        $this->member = $this->persistUser($this->em, 'member@example.com');
        $this->ownerMembership = $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->adminMembership = $this->persistMembership($this->em, $this->admin, $this->tenant, 'admin');
        $this->memberMembership = $this->persistMembership($this->em, $this->member, $this->tenant, 'member');
        $this->em->flush();

        $registry = $this->createRegistry($this->em);
        $memberships = $this->membershipRepository = new UserTenantRepository($registry);
        $this->invitationRepository = new InvitationRepository($registry);
        $roles = new TenantRoles();
        $context = new TenantContext(new EventDispatcher());
        $context->setTenant($this->tenant);
        $this->tokens = new TokenStorage();

        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(fn (CsrfToken $token): bool => $this->csrfValid);

        $router = self::createStub(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $name): string => '/generated/' . $name);

        $container = new Container();
        $container->set('security.authorization_checker', new AuthorizationChecker($this->tokens, TenantPermissions::decisionManager($memberships, $roles, $context)));
        $container->set('security.token_storage', $this->tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('twig', new Environment(new ArrayLoader([
            'members.html.twig' => 'members',
        ])));

        $currentTenant = new CurrentTenant($context, new TenantRepository($registry));
        $translator = PlatformTranslator::create();
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        $this->members = new ManageMember(new MemberManager($this->em, $memberships, $roles, TenantPermissions::checker($memberships, $roles), new EventDispatcher(), new MemberSeats($memberships, new InvitationRepository($registry), new NoopFeatureGate())), $memberships, $currentTenant, new TenantSessionStorage($stack, '_tenant_id'), $translator);
        $this->members->setContainer($container);

        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/invitation/token');

        $invitationManager = new InvitationManager(
            $this->em,
            new InvitationRepository($registry),
            $memberships,
            $roles,
            TenantPermissions::checker($memberships, $roles),
            new InvitationTokens('secret'),
            new InvitationMailer(self::createStub(MailerInterface::class), $translator, new EmailLinkContext($router, new RequestStack(), '', true), $urls, 'email.html.twig', null),
            new MemberSeats($memberships, new InvitationRepository($registry), new NoopFeatureGate()),
            new EventDispatcher(),
            new NullLogger(),
            UserTenant::class,
            604800,
        );
        $this->invitations = new ManageInvitations($invitationManager, new InvitationRepository($registry), $currentTenant, $roles, $translator);
        $this->invitations->setContainer($container);

        $this->page = new ShowMembers('members.html.twig');
        $this->page->setContainer($container);
    }

    public function testAnAdminChangesAMembersRole(): void
    {
        $this->signIn($this->admin);

        $response = $this->members->changeRole($this->post([
            'role' => 'admin',
        ]), $this->memberMembership->getId()->toBase58());

        $this->assertSame('admin', $this->memberMembership->getRole());
        $this->assertFlash(Flash::Success, 'The role was changed.', $response);
    }

    public function testAnAdminCannotChangeAnOwner(): void
    {
        $this->signIn($this->admin);

        $response = $this->members->changeRole($this->post([
            'role' => 'member',
        ]), $this->ownerMembership->getId()->toBase58());

        $this->assertSame('owner', $this->ownerMembership->getRole());
        $this->assertFlash(Flash::Error, 'You are not allowed to do this.', $response);
    }

    public function testAnAdminCannotMakeAnOwner(): void
    {
        $this->signIn($this->admin);

        $response = $this->members->changeRole($this->post([
            'role' => 'owner',
        ]), $this->memberMembership->getId()->toBase58());

        $this->assertSame('member', $this->memberMembership->getRole());
        $this->assertFlash(Flash::Error, 'You are not allowed to do this.', $response);
    }

    public function testAnOwnerCanDoAllOfIt(): void
    {
        $this->signIn($this->owner);
        $id = $this->memberMembership->getId()->toBase58();

        $this->members->deactivate($this->post(), $id);
        $this->assertFalse($this->memberMembership->isActive());

        $this->members->reactivate($this->post(), $id);
        $this->assertTrue($this->memberMembership->isActive());

        $this->members->transferOwnership($this->post(), $id);
        $this->assertSame('owner', $this->memberMembership->getRole());
        $this->assertSame('admin', $this->ownerMembership->getRole());
    }

    public function testAMemberCannotManageMembers(): void
    {
        $this->signIn($this->member);

        $this->expectException(AccessDeniedException::class);
        $this->members->deactivate($this->post(), $this->adminMembership->getId()->toBase58());
    }

    public function testAMemberCannotInviteResendOrRevoke(): void
    {
        $this->signIn($this->owner);
        $this->invitations->invite($this->post([
            'email' => 'new@example.com',
            'role' => 'member',
        ]));
        $invitation = $this->invitationRepository->findOneBy([]);
        $this->assertInstanceOf(Invitation::class, $invitation);

        $this->signIn($this->member);

        foreach ([
            fn () => $this->invitations->invite($this->post([
                'email' => 'x@example.com',
                'role' => 'member',
            ])),
            fn () => $this->invitations->resend($this->post(), $invitation->getId()->toBase58()),
            fn () => $this->invitations->revoke($this->post(), $invitation->getId()->toBase58()),
        ] as $attempt) {
            self::assertThrows(AccessDeniedException::class, $attempt, 'A member managed invitations.');
        }

        $this->assertTrue($invitation->isPending());
    }

    public function testAnAdminInvitesAndRevokes(): void
    {
        $this->signIn($this->admin);

        $response = $this->invitations->invite($this->post([
            'email' => 'new@example.com',
            'role' => 'member',
        ]));
        $this->assertFlash(Flash::Success, 'The invitation was sent.', $response);

        $invitation = $this->invitationRepository->findOneBy([]);
        $this->assertInstanceOf(Invitation::class, $invitation);

        $this->invitations->revoke($this->post(), $invitation->getId()->toBase58());
        $this->assertTrue($invitation->isRevoked());
    }

    public function testAnAdminCannotInviteAnOwner(): void
    {
        $this->signIn($this->admin);

        $response = $this->invitations->invite($this->post([
            'email' => 'new@example.com',
            'role' => 'owner',
        ]));

        $this->assertFlash(Flash::Error, 'You are not allowed to do this.', $response);
        $this->assertNull($this->invitationRepository->findOneBy([]));
    }

    /**
     * A manager of tenant A cannot act on a membership or an invitation of tenant B, even with its
     * id: it is not found in the tenant in scope.
     */
    public function testNothingReachesAcrossTenants(): void
    {
        $other = $this->persistTenant($this->em, 'Other');
        $victim = $this->persistUser($this->em, 'victim@example.com');
        $victimMembership = $this->persistMembership($this->em, $victim, $other, 'member');
        $otherOwner = $this->persistUser($this->em, 'other-owner@example.com');
        $this->persistMembership($this->em, $otherOwner, $other, 'owner');
        $this->em->flush();

        $otherInvitation = new Invitation($other, 'x@example.com', 'member', str_repeat('a', 64), $otherOwner, new \DateTimeImmutable('+1 day'));
        $this->em->persist($otherInvitation);
        $this->em->flush();

        // An owner of the tenant in scope, with every right here.
        $this->signIn($this->owner);

        foreach ([
            fn () => $this->members->changeRole($this->post([
                'role' => 'admin',
            ]), $victimMembership->getId()->toBase58()),
            fn () => $this->members->deactivate($this->post(), $victimMembership->getId()->toBase58()),
            fn () => $this->members->remove($this->post(), $victimMembership->getId()->toBase58()),
            fn () => $this->members->transferOwnership($this->post(), $victimMembership->getId()->toBase58()),
            fn () => $this->invitations->resend($this->post(), $otherInvitation->getId()->toBase58()),
            fn () => $this->invitations->revoke($this->post(), $otherInvitation->getId()->toBase58()),
        ] as $attempt) {
            self::assertThrows(NotFoundHttpException::class, $attempt, 'An action reached into another tenant.');
        }

        $this->assertSame('member', $victimMembership->getRole());
        $this->assertTrue($victimMembership->isActive());
        $this->assertTrue($otherInvitation->isPending());
    }

    public function testAMemberOfAnotherTenantIsRefusedOutright(): void
    {
        $other = $this->persistTenant($this->em, 'Other');
        $stranger = $this->persistUser($this->em, 'stranger@example.com');
        $this->persistMembership($this->em, $stranger, $other, 'owner');
        $this->em->flush();

        $this->signIn($stranger);

        $this->expectException(AccessDeniedException::class);
        $this->members->deactivate($this->post(), $this->memberMembership->getId()->toBase58());
    }

    public function testADeactivatedAdminCannotManageMembers(): void
    {
        $this->adminMembership->deactivate();
        $this->em->flush();
        $this->signIn($this->admin);

        $this->expectException(AccessDeniedException::class);
        $this->members->deactivate($this->post(), $this->memberMembership->getId()->toBase58());
    }

    public function testAMissingOrInvalidCsrfTokenIsRefused(): void
    {
        $this->signIn($this->owner);
        $this->csrfValid = false;

        $this->expectException(AccessDeniedException::class);
        $this->members->deactivate($this->post(), $this->memberMembership->getId()->toBase58());
    }

    public function testTheLastOwnerCannotLeave(): void
    {
        $this->signIn($this->owner);

        $response = $this->members->leave($this->post());

        $this->assertFlash(Flash::Error, 'A workspace needs at least one owner. Make another member an owner first.', $response);
        $this->assertTrue($this->ownerMembership->isActive());
    }

    public function testAMemberLeavesAndLandsOnWorkspaceSelection(): void
    {
        $this->signIn($this->member);
        $id = $this->memberMembership->getId();

        $response = $this->members->leave($this->post());

        $this->assertSame('/generated/solidworx_platform_tenant_select', $response->getTargetUrl());
        $this->assertNull($this->membershipRepository->find($id));
    }

    public function testEveryMemberCanReadTheMembersPageButOutsidersCannot(): void
    {
        $this->signIn($this->member);
        $this->assertSame(200, $this->page->__invoke()->getStatusCode());

        $outsider = $this->persistUser($this->em, 'outsider@example.com');
        $this->em->flush();
        $this->signIn($outsider);

        $this->expectException(AccessDeniedException::class);
        $this->page->__invoke();
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields = []): Request
    {
        return Request::create('/', 'POST', [
            '_token' => 'valid',
            ...$fields,
        ]);
    }

    private function signIn(User $user): void
    {
        $this->tokens->setToken(new UsernamePasswordToken($user, 'main'));
    }

    private function assertFlash(Flash $type, string $message, RedirectResponse $response): void
    {
        $this->assertSame([[
            'type' => $type,
            'message' => $message,
        ]], $response->getFlashes());
    }
}
