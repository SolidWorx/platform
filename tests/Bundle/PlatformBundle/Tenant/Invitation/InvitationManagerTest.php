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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\Invitation;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationSentEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use function array_filter;
use function array_key_last;
use function array_values;
use function is_string;
use function str_replace;

#[CoversClass(InvitationManager::class)]
#[CoversClass(InvitationMailer::class)]
#[CoversClass(Invitation::class)]
#[CoversClass(InvitationRepository::class)]
#[CoversClass(MemberException::class)]
#[CoversClass(SeatLimitReachedException::class)]
#[CoversClass(InvitationSentEvent::class)]
#[CoversClass(InvitationAcceptedEvent::class)]
#[UsesClass(InvitationTokens::class)]
#[UsesClass(MemberSeats::class)]
#[UsesClass(TenantRoles::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Permission\ActorToken::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole::class)]
#[UsesClass(UserTenantRepository::class)]
#[UsesClass(EntityRepository::class)]
#[UsesClass(EmailLinkContext::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\Tenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\User::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Model\UserTenant::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener::class)]
#[UsesClass(\SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter::class)]
final class InvitationManagerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private UserTenantRepository $memberships;

    private Tenant $tenant;

    private User $owner;

    private User $admin;

    /**
     * @var list<TemplatedEmail>
     */
    private array $sent = [];

    /**
     * @var list<object>
     */
    private array $events = [];

    private bool $mailFails = false;

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->memberships = new UserTenantRepository($this->createRegistry($this->em));
        $this->sent = [];
        $this->events = [];
        $this->mailFails = false;

        $this->tenant = $this->persistTenant($this->em, 'Acme');
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->admin = $this->persistUser($this->em, 'admin@example.com');
        $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->persistMembership($this->em, $this->admin, $this->tenant, 'admin');
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function testInvitesSomeoneWhoHasNoAccountYet(): void
    {
        $manager = $this->manager();

        $invitation = $manager->invite($this->tenant, '  New.Person@Example.com ', 'member', $this->owner);

        $this->assertSame('new.person@example.com', $invitation->getEmail());
        $this->assertSame('member', $invitation->getRole());
        $this->assertTrue($invitation->isPending());
        $this->assertSame($this->owner, $invitation->getInvitedBy());

        $this->assertCount(1, $this->sent);
        $this->assertSame('new.person@example.com', $this->sent[0]->getTo()[0]->getAddress());
        $this->assertSame('You are invited to join Acme', $this->sent[0]->getSubject());

        $this->assertInstanceOf(InvitationSentEvent::class, $this->events[0]);
        $this->assertFalse($this->events[0]->isResent());

        // A week, by default.
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addDays(7)->getTimestamp(), $invitation->getExpiresAt()->getTimestamp(), 5);
    }

    public function testOnlyTheHashOfTheTokenIsStored(): void
    {
        $invitation = $this->manager()->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $token = $this->tokenFromEmail();

        $this->assertNotSame($token, $invitation->getTokenHash());
        $this->assertSame(64, strlen($invitation->getTokenHash()));
        $this->assertSame($invitation->getTokenHash(), new InvitationTokens('secret')->hashOf($token));
    }

    public function testANewPersonSignsUpAndJoins(): void
    {
        $manager = $this->manager();
        $manager->invite($this->tenant, 'new@example.com', 'admin', $this->owner);

        $invitation = $manager->find($this->tokenFromEmail());
        $this->assertNotInstanceOf(\SolidWorx\Platform\PlatformBundle\Model\UserInterface::class, $manager->findInvitedUser($invitation));

        $newUser = $this->persistUser($this->em, 'new@example.com');
        $membership = $manager->accept($invitation, $newUser, newUser: true);

        $this->assertSame('admin', $membership->getRole());
        $this->assertTrue($this->memberships->hasAccess($newUser, $this->tenant));
        $this->assertTrue($invitation->isAccepted());

        $accepted = array_values(array_filter($this->events, static fn (object $event): bool => $event instanceof InvitationAcceptedEvent));
        $this->assertCount(1, $accepted);
        $this->assertTrue($accepted[0]->isNewUser());
        $this->assertSame($newUser, $accepted[0]->getUser());
    }

    public function testAnExistingUserWithTheMatchingEmailJoins(): void
    {
        $existing = $this->persistUser($this->em, 'Existing@Example.com');
        $this->em->flush();

        $manager = $this->manager();
        $manager->invite($this->tenant, 'existing@example.com', 'member', $this->admin);

        $invitation = $manager->find($this->tokenFromEmail());
        $this->assertSame($existing, $manager->findInvitedUser($invitation));

        $manager->accept($invitation, $existing);

        $this->assertSame('member', $this->memberships->findRole($existing, $this->tenant));
    }

    public function testASignedInUserWithAnotherEmailCannotAccept(): void
    {
        $manager = $this->manager();
        $manager->invite($this->tenant, 'invited@example.com', 'member', $this->owner);
        $invitation = $manager->find($this->tokenFromEmail());

        $someoneElse = $this->persistUser($this->em, 'other@example.com');
        $this->em->flush();

        try {
            $manager->accept($invitation, $someoneElse);
            self::fail('Someone else accepted the invitation.');
        } catch (MemberException $memberException) {
            $this->assertSame('invitation.error.wrong_email', $memberException->getTranslationKey());
        }

        $this->assertFalse($this->memberships->hasAccess($someoneElse, $this->tenant));
        $this->assertTrue($invitation->isPending());
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $manager = $this->manager();
        $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $token = $this->tokenFromEmail();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(7)->addSecond());

        $this->assertFindFails($manager, $token, 'invitation.error.expired');
    }

    public function testARevokedTokenIsRefused(): void
    {
        $manager = $this->manager();
        $invitation = $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $token = $this->tokenFromEmail();

        $manager->revoke($invitation, $this->admin);

        $this->assertTrue($invitation->isRevoked());
        $this->assertFindFails($manager, $token, 'invitation.error.revoked');
        $this->assertSame([], $this->pending());
    }

    public function testAResendMakesTheOldLinkInvalid(): void
    {
        $manager = $this->manager();
        $invitation = $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $oldToken = $this->tokenFromEmail();
        $oldHash = $invitation->getTokenHash();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(3));
        $manager->resend($invitation, $this->admin);
        $newToken = $this->tokenFromEmail();

        $this->assertNotSame($oldHash, $invitation->getTokenHash());
        $this->assertNotSame($oldToken, $newToken);
        $this->assertCount(2, $this->sent);
        $this->assertFindFails($manager, $oldToken, 'invitation.error.invalid');
        $this->assertSame($invitation, $manager->find($newToken));
        // A fresh week from the resend.
        $this->assertEqualsWithDelta(CarbonImmutable::now()->addDays(7)->getTimestamp(), $invitation->getExpiresAt()->getTimestamp(), 5);
        $this->assertInstanceOf(InvitationSentEvent::class, $this->events[1]);
        $this->assertTrue($this->events[1]->isResent());
    }

    public function testAnExpiredInvitationCanBeSentAgain(): void
    {
        $manager = $this->manager();
        $invitation = $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(10));
        $this->assertTrue($invitation->isExpired());

        $manager->resend($invitation, $this->owner);

        $this->assertTrue($invitation->isPending());
    }

    public function testAUsedTokenIsRefused(): void
    {
        $manager = $this->manager();
        $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $token = $this->tokenFromEmail();
        $user = $this->persistUser($this->em, 'new@example.com');

        $manager->accept($manager->find($token), $user);

        $this->assertFindFails($manager, $token, 'invitation.error.used');
    }

    public function testATokenNotMadeHereIsRefused(): void
    {
        $this->assertFindFails($this->manager(), 'not.a-token', 'invitation.error.invalid');
        $this->assertFindFails($this->manager(), 'x', 'invitation.error.invalid');
    }

    public function testTheSeatLimitCountsMembersAndOpenInvitations(): void
    {
        // Two members already; room for one more.
        $manager = $this->manager(seats: 3);

        $manager->invite($this->tenant, 'one@example.com', 'member', $this->owner);

        try {
            $manager->invite($this->tenant, 'two@example.com', 'member', $this->owner);
            self::fail('The seat limit was ignored.');
        } catch (SeatLimitReachedException $seatLimitReachedException) {
            $this->assertSame('members.error.seat_limit', $seatLimitReachedException->getTranslationKey());
        }

        $this->assertCount(1, $this->sent);
        $this->assertCount(1, $this->pending());
    }

    public function testSendingAnExpiredInvitationAgainNeedsAFreeSeat(): void
    {
        $manager = $this->manager(seats: 3);
        $expired = $this->expiredInvitation($manager, 'one@example.com');
        $manager->invite($this->tenant, 'two@example.com', 'member', $this->owner);

        self::assertThrows(SeatLimitReachedException::class, fn () => $manager->resend($expired, $this->owner), 'The seat limit was ignored.');
        $this->assertTrue($expired->isExpired());
        $this->assertCount(1, $this->pending());
    }

    public function testAnOpenInvitationIsSentAgainOnAFullPlan(): void
    {
        $manager = $this->manager(seats: 3);
        $invitation = $manager->invite($this->tenant, 'one@example.com', 'member', $this->owner);

        $manager->resend($invitation, $this->owner);

        $this->assertCount(2, $this->sent);
    }

    public function testAnExpiredInvitationIsNotSentAgainToAMemberOrSomeoneInvitedSince(): void
    {
        $manager = $this->manager();
        $joined = $this->expiredInvitation($manager, 'joined@example.com');
        $invited = $this->expiredInvitation($manager, 'invited@example.com');

        $this->persistMembership($this->em, $this->persistUser($this->em, 'joined@example.com'), $this->tenant, 'member');
        $this->em->flush();
        $manager->invite($this->tenant, 'invited@example.com', 'member', $this->owner);

        foreach ([[$joined, 'members.error.already_member'], [$invited, 'members.error.already_invited']] as [$invitation, $key]) {
            try {
                $manager->resend($invitation, $this->owner);
                self::fail('The expired invitation was opened again.');
            } catch (MemberException $memberException) {
                $this->assertSame($key, $memberException->getTranslationKey());
            }
        }
    }

    public function testRevokingFreesTheSeat(): void
    {
        $manager = $this->manager(seats: 3);
        $invitation = $manager->invite($this->tenant, 'one@example.com', 'member', $this->owner);
        $manager->revoke($invitation, $this->owner);

        $manager->invite($this->tenant, 'two@example.com', 'member', $this->owner);

        $this->assertCount(1, $this->pending());
    }

    public function testAnAdminCannotInviteAnOwner(): void
    {
        $manager = $this->manager();

        $this->expectException(MemberException::class);
        $manager->invite($this->tenant, 'new@example.com', 'owner', $this->admin);
    }

    public function testAMemberCannotInvite(): void
    {
        $member = $this->persistUser($this->em, 'member@example.com');
        $this->persistMembership($this->em, $member, $this->tenant, 'member');
        $this->em->flush();

        $this->expectException(MemberException::class);
        $this->manager()->invite($this->tenant, 'new@example.com', 'member', $member);
    }

    public function testAnOutsiderCannotInvite(): void
    {
        $outsider = $this->persistUser($this->em, 'outsider@example.com');
        $other = $this->persistTenant($this->em, 'Other');
        $this->persistMembership($this->em, $outsider, $other, 'owner');
        $this->em->flush();

        $this->expectException(MemberException::class);
        $this->manager()->invite($this->tenant, 'new@example.com', 'member', $outsider);
    }

    public function testAnOutsiderCannotResendOrRevoke(): void
    {
        $manager = $this->manager();
        $invitation = $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);

        $outsider = $this->persistUser($this->em, 'outsider@example.com');
        $other = $this->persistTenant($this->em, 'Other');
        $this->persistMembership($this->em, $outsider, $other, 'owner');
        $this->em->flush();

        foreach ([
            static fn () => $manager->resend($invitation, $outsider),
            static fn () => $manager->revoke($invitation, $outsider),
        ] as $attempt) {
            self::assertThrows(MemberException::class, $attempt, 'An outsider managed the invitation.');
        }

        $this->assertTrue($invitation->isPending());
    }

    public function testAnInvitationIsOnlyFoundInItsOwnTenant(): void
    {
        $invitation = $this->manager()->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $other = $this->persistTenant($this->em, 'Other');
        $this->em->flush();

        $repository = new InvitationRepository($this->createRegistry($this->em));

        $this->assertSame($invitation, $repository->findInTenant($invitation->getId(), $this->tenant));
        $this->assertNotInstanceOf(Invitation::class, $repository->findInTenant($invitation->getId(), $other));
        $this->assertSame([], $repository->findPending($other));
    }

    public function testRefusesAnAddressThatIsAlreadyAMemberOrAlreadyInvited(): void
    {
        $manager = $this->manager();

        try {
            $manager->invite($this->tenant, 'ADMIN@example.com', 'member', $this->owner);
            self::fail('A member was invited.');
        } catch (MemberException $memberException) {
            $this->assertSame('members.error.already_member', $memberException->getTranslationKey());
        }

        $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);

        try {
            $manager->invite($this->tenant, 'New@example.com', 'member', $this->owner);
            self::fail('An address was invited twice.');
        } catch (MemberException $memberException) {
            $this->assertSame('members.error.already_invited', $memberException->getTranslationKey());
        }
    }

    public function testRefusesAnInvalidAddressOrRole(): void
    {
        $manager = $this->manager();

        foreach ([['not an email', 'member'], ['new@example.com', 'billing']] as [$email, $role]) {
            self::assertThrows(MemberException::class, fn () => $manager->invite($this->tenant, $email, $role, $this->owner), 'A bad invitation was accepted.');
        }

        $this->assertSame([], $this->sent);
    }

    public function testADeactivatedMemberCannotRejoinWithAnInvitation(): void
    {
        $manager = $this->manager();
        $user = $this->persistUser($this->em, 'new@example.com');
        $manager->invite($this->tenant, 'new@example.com', 'member', $this->owner);
        $this->persistMembership($this->em, $user, $this->tenant, 'member', deactivated: true);
        $this->em->flush();

        $this->expectException(MemberException::class);
        $manager->accept($manager->find($this->tokenFromEmail()), $user);
    }

    public function testKeepsTheInvitationWhenTheEmailCannotBeSent(): void
    {
        $this->mailFails = true;

        try {
            $this->manager()->invite($this->tenant, 'new@example.com', 'member', $this->owner);
            self::fail('A mail failure was swallowed.');
        } catch (MemberException $memberException) {
            $this->assertSame('members.error.email_failed', $memberException->getTranslationKey());
        }

        $this->assertCount(1, $this->pending());
        $this->assertSame([], $this->events);
    }

    /**
     * @return list<Invitation>
     */
    private function pending(): array
    {
        return new InvitationRepository($this->createRegistry($this->em))->findPending($this->tenant);
    }

    private function assertFindFails(InvitationManager $manager, string $token, string $key): void
    {
        try {
            $manager->find($token);
            self::fail('The link still works.');
        } catch (MemberException $memberException) {
            $this->assertSame($key, $memberException->getTranslationKey());
        }
    }

    private function tokenFromEmail(): string
    {
        $key = array_key_last($this->sent);
        $this->assertNotNull($key);
        $url = $this->sent[$key]->getContext()['acceptUrl'] ?? null;
        $this->assertIsString($url);

        return str_replace('/invitation/', '', $url);
    }

    private function expiredInvitation(InvitationManager $manager, string $email): Invitation
    {
        $invitation = $manager->invite($this->tenant, $email, 'member', $this->owner);
        $invitation->renew($invitation->getTokenHash(), CarbonImmutable::now()->subDay());
        $this->em->flush();

        return $invitation;
    }

    private function manager(?int $seats = null): InvitationManager
    {
        $mailer = self::createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
            if ($this->mailFails) {
                throw new TransportException('down');
            }

            if ($message instanceof TemplatedEmail) {
                $this->sent[] = $message;
            }
        });

        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/invitation/' . (is_string($parameters['token'] ?? null) ? $parameters['token'] : ''));

        $linkContext = new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack(), '', true);

        $gate = $seats === null ? new NoopFeatureGate() : self::createStub(FeatureGate::class);

        if ($seats !== null) {
            $gate->method('canUse')->willReturnCallback(static fn (string $key, int $usage): bool => $key === 'members' && $usage < $seats);
        }

        $dispatcher = new EventDispatcher();

        foreach ([InvitationSentEvent::class, InvitationAcceptedEvent::class] as $event) {
            $dispatcher->addListener($event, function (object $event): void {
                $this->events[] = $event;
            });
        }

        return new InvitationManager(
            $this->em,
            new InvitationRepository($this->createRegistry($this->em)),
            $this->memberships,
            new TenantRoles(),
            TenantPermissions::checker($this->memberships, new TenantRoles()),
            new InvitationTokens('secret'),
            new InvitationMailer($mailer, PlatformTranslator::create(), $linkContext, $urls, '@SolidWorxPlatform/Invitation/email.html.twig', null),
            new MemberSeats($this->memberships, new InvitationRepository($this->createRegistry($this->em)), $gate),
            $dispatcher,
            new NullLogger(),
            UserTenant::class,
            604800,
        );
    }
}
