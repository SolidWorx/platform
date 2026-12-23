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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Twig\Components\Tenant;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ManageMember;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MembersTableEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberRow;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Twig\Components\Tenant\Members;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The members component: what each role is offered, and the template that shows it.
 */
#[CoversClass(Members::class)]
#[CoversClass(MemberRow::class)]
#[CoversClass(MembersTableEvent::class)]
#[UsesClass(MemberSeats::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter::class)]
#[UsesClass(ActorToken::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole::class)]
#[UsesClass(TenantContext::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(InvitationRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(Invitation::class)]
#[UsesClass(NoopFeatureGate::class)]
#[UsesClass(ManageMember::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class MembersTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private Tenant $tenant;

    private User $owner;

    private User $admin;

    private User $member;

    private User $other;

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->tenant = $this->persistTenant($this->em, 'Acme');
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->admin = $this->persistUser($this->em, 'admin@example.com');
        $this->member = $this->persistUser($this->em, 'member@example.com');
        $this->other = $this->persistUser($this->em, 'deactivated@example.com');
        $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->persistMembership($this->em, $this->admin, $this->tenant, 'admin');
        $this->persistMembership($this->em, $this->member, $this->tenant, 'member');
        $this->persistMembership($this->em, $this->other, $this->tenant, 'member', deactivated: true);

        $stranger = $this->persistUser($this->em, 'stranger@example.com');
        $elsewhere = $this->persistTenant($this->em, 'Elsewhere');
        $this->persistMembership($this->em, $stranger, $elsewhere, 'owner');
        $this->em->flush();
    }

    public function testAnOwnerCanManageEveryoneButTheLastOwnerIsProtected(): void
    {
        $component = $this->component($this->owner);

        $this->assertTrue($component->isAvailable());
        $this->assertTrue($component->isManager());

        $rows = $this->rowsByEmail($component);

        // The only owner: no role change, deactivation, removal or leaving until someone else owns.
        $this->assertSame([], $rows['owner@example.com']->assignableRoles);
        $this->assertFalse($rows['owner@example.com']->canDeactivate);
        $this->assertFalse($rows['owner@example.com']->canRemove);
        $this->assertFalse($rows['owner@example.com']->canLeave);

        $this->assertSame(['owner', 'admin', 'member'], $rows['admin@example.com']->assignableRoles);
        $this->assertTrue($rows['admin@example.com']->canTransferOwnership);
        $this->assertTrue($rows['member@example.com']->canDeactivate);
        $this->assertTrue($rows['member@example.com']->canRemove);
        $this->assertTrue($rows['deactivated@example.com']->canReactivate);
        $this->assertFalse($rows['deactivated@example.com']->canDeactivate);
    }

    public function testAnAdminCannotTouchAnOwnerOrHandOutOwnership(): void
    {
        $component = $this->component($this->admin);
        $rows = $this->rowsByEmail($component);

        $this->assertTrue($component->isManager());
        $this->assertFalse($rows['owner@example.com']->hasActions());
        $this->assertSame(['admin', 'member'], $rows['member@example.com']->assignableRoles);
        $this->assertFalse($rows['member@example.com']->canTransferOwnership);
        $this->assertTrue($rows['admin@example.com']->canLeave);
        $this->assertSame(['admin', 'member'], $component->getInvitableRoles());
    }

    public function testAMemberReadsTheListAndCanLeave(): void
    {
        $component = $this->component($this->member);
        $rows = $this->rowsByEmail($component);

        $this->assertTrue($component->isAvailable());
        $this->assertFalse($component->isManager());
        $this->assertCount(4, $component->getRows());
        $this->assertSame([], $component->getInvitations());
        $this->assertSame([], $component->getInvitableRoles());
        $this->assertFalse($rows['admin@example.com']->hasActions());
        $this->assertTrue($rows['member@example.com']->canLeave);
    }

    public function testRendersNothingForANonMemberOrADeactivatedMember(): void
    {
        $this->assertFalse($this->component($this->persistUser($this->em, 'nobody@example.com'))->isAvailable());
        $this->assertFalse($this->component($this->other)->isAvailable());
        $this->assertFalse($this->component(null)->isAvailable());
        $this->assertSame([], $this->component(null)->getRows());
    }

    public function testOpenInvitationsAreForManagersOfThisTenantOnly(): void
    {
        $elsewhere = $this->persistTenant($this->em, 'Elsewhere 2');
        $this->em->persist(new Invitation($this->tenant, 'one@example.com', 'member', str_repeat('a', 64), $this->owner, new \DateTimeImmutable('+1 day')));
        $this->em->persist(new Invitation($elsewhere, 'two@example.com', 'member', str_repeat('b', 64), null, new \DateTimeImmutable('+1 day')));
        $this->em->flush();

        $this->assertCount(1, $this->component($this->admin)->getInvitations());
        $this->assertSame('one@example.com', $this->component($this->admin)->getInvitations()[0]->getEmail());
        $this->assertSame([], $this->component($this->member)->getInvitations());
    }

    public function testKnowsWhenThePlanHasNoSeatLeft(): void
    {
        $gate = self::createStub(FeatureGate::class);
        // Three active members: a limit of 3 is reached.
        $gate->method('canUse')->willReturnCallback(static fn (string $key, int $usage): bool => $key === 'members' && $usage < 3);

        $this->assertFalse($this->component($this->owner, $gate)->hasFreeSeat());
        $this->assertTrue($this->component($this->owner)->hasFreeSeat());
    }

    public function testListenersAddColumnsAndActions(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MembersTableEvent::class, static function (MembersTableEvent $event): void {
            $event->addColumn('seen', 'Last seen', 'seen.html.twig');
            $event->addAction('action.html.twig');
        });

        $html = $this->render($this->component($this->owner, dispatcher: $dispatcher), [
            'seen.html.twig' => '<span class="seen">seen {{ membership.user.email }} manager={{ manager ? 1 : 0 }}</span>',
            'action.html.twig' => '<a class="dropdown-item extra" href="#">extra</a>',
        ]);

        $this->assertStringContainsString('Last seen', $html);
        $this->assertStringContainsString('seen member@example.com manager=1', $html);
        $this->assertStringContainsString('class="dropdown-item extra"', $html);
    }

    public function testTheTemplateOffersAnAdminTheRightControls(): void
    {
        $html = $this->render($this->component($this->admin));

        // The invite form, with the roles an admin can hand out.
        $this->assertStringContainsString('/generated/solidworx_platform_tenant_invitation_invite', $html);
        $this->assertStringNotContainsString('<option value="owner"', $html);
        // The owner's row offers nothing; the member's offers a role form and removal.
        $this->assertStringContainsString('solidworx_platform_tenant_member_role', $html);
        $this->assertStringContainsString('solidworx_platform_tenant_member_remove', $html);
        $this->assertStringNotContainsString('solidworx_platform_tenant_member_transfer', $html);
        $this->assertStringContainsString('Has access', $html);
        $this->assertStringContainsString('Deactivated', $html);
    }

    public function testTheTemplateOffersAMemberNoControlsButLeaving(): void
    {
        $html = $this->render($this->component($this->member));

        $this->assertStringNotContainsString('solidworx_platform_tenant_invitation_invite', $html);
        $this->assertStringNotContainsString('solidworx_platform_tenant_member_role', $html);
        $this->assertStringNotContainsString('solidworx_platform_tenant_member_remove', $html);
        $this->assertStringContainsString('solidworx_platform_tenant_member_leave', $html);
    }

    public function testTheTemplateExplainsAFullPlanInsteadOfTheInviteForm(): void
    {
        $gate = self::createStub(FeatureGate::class);
        $gate->method('canUse')->willReturn(false);

        $html = $this->render($this->component($this->owner, $gate));

        $this->assertStringContainsString('Your plan has no seat left.', $html);
        $this->assertStringNotContainsString('solidworx_platform_tenant_invitation_invite', $html);
    }

    public function testTheTemplateRendersNothingToANonMember(): void
    {
        $outsider = $this->persistUser($this->em, 'nobody@example.com');

        $this->assertSame('', trim($this->render($this->component($outsider))));
    }

    /**
     * @return array<string, MemberRow>
     */
    private function rowsByEmail(Members $component): array
    {
        $rows = [];

        foreach ($component->getRows() as $row) {
            $rows[(string) $row->membership->getUser()->getEmail()] = $row;
        }

        return $rows;
    }

    private function component(?User $user, ?FeatureGate $gate = null, ?EventDispatcher $dispatcher = null): Members
    {
        $registry = $this->createRegistry($this->em);
        $context = new TenantContext(new EventDispatcher());
        $context->setTenant($this->tenant);

        $memberships = new UserTenantRepository($registry);
        $roles = new TenantRoles();
        $tokens = new TokenStorage();

        if ($user instanceof User) {
            $tokens->setToken(new ActorToken($user));
        }

        $authorization = new AuthorizationChecker($tokens, TenantPermissions::decisionManager($memberships, $roles, $context));

        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturnCallback(static fn (mixed $attribute, mixed $subject = null): bool => $authorization->isGranted($attribute, $subject));

        return new Members(
            $security,
            $context,
            $memberships,
            new InvitationRepository($registry),
            $roles,
            new MemberSeats($memberships, new InvitationRepository($registry), $gate ?? new NoopFeatureGate()),
            $dispatcher ?? new EventDispatcher(),
        );
    }

    /**
     * @param array<string, string> $templates
     */
    private function render(Members $component, array $templates = []): string
    {
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(__DIR__ . '/../../../../../../src/Bundle/Ui/templates', 'Ui');

        $twig = new Environment(new ChainLoader([new ArrayLoader($templates), $filesystem]), [
            'strict_variables' => true,
        ]);
        $twig->addExtension(new TranslationExtension(PlatformTranslator::create()));
        $twig->addFunction(new TwigFunction('ux_icon', static fn (string $name): string => ''));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-' . $id));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/generated/' . $route));
        $twig->addFilter(new TwigFilter('user_date', static fn (\DateTimeInterface $date): string => $date->format('Y-m-d')));

        return $twig->render('@Ui/components/Tenant/Members.html.twig', [
            'isAvailable' => $component->isAvailable(),
            'isManager' => $component->isManager(),
            'canInvite' => $component->canInvite(),
            'rows' => $component->getRows(),
            'invitations' => $component->getInvitations(),
            'invitableRoles' => $component->getInvitableRoles(),
            'defaultInviteRole' => $component->getDefaultInviteRole(),
            'hasFreeSeat' => $component->hasFreeSeat(),
            'columns' => $component->getColumns(),
            'extraActions' => $component->getExtraActions(),
            'csrfTokenId' => $component->getCsrfTokenId(),
        ]);
    }
}
