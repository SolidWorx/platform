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
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Command\ExpireInvitationsCommand;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationExpiredEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationExpirer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantPermissions;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Ulid;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(InvitationExpirer::class)]
#[CoversClass(InvitationExpiredEvent::class)]
#[CoversClass(ExpireInvitationsCommand::class)]
#[CoversClass(Invitation::class)]
#[CoversClass(InvitationRepository::class)]
final class InvitationExpirerTest extends TenantOrmTestCase
{
    private EntityManagerInterface $em;

    private InvitationRepository $invitations;

    private UserTenantRepository $memberships;

    private TenantContext $context;

    private Tenant $tenant;

    private User $owner;

    private UserTenant $ownership;

    /**
     * @var list<TemplatedEmail>
     */
    private array $sent = [];

    /**
     * The invitation of each event, and the tenant in scope when it was dispatched.
     *
     * @var list<array{Invitation, ?Ulid}>
     */
    private array $expired = [];

    private bool $mailFails = false;

    protected function setUp(): void
    {
        $this->em = $this->createTenantEntityManager();
        $this->invitations = new InvitationRepository($this->createRegistry($this->em));
        $this->memberships = new UserTenantRepository($this->createRegistry($this->em));
        $this->context = new TenantContext(new EventDispatcher());
        $this->sent = [];
        $this->expired = [];
        $this->mailFails = false;

        $this->tenant = $this->persistTenant($this->em, 'Acme');
        $this->owner = $this->persistUser($this->em, 'owner@example.com');
        $this->ownership = $this->persistMembership($this->em, $this->owner, $this->tenant, 'owner');
        $this->em->flush();
    }

    public function testMarksAnExpiredInvitationAndTellsTheInviter(): void
    {
        $invitation = $this->invitation('late@example.com', '-1 hour');

        $this->assertSame(1, $this->expirer()->expire());

        $this->assertNotNull($invitation->getExpiredAt());
        $this->assertCount(1, $this->expired);
        $this->assertSame($invitation, $this->expired[0][0]);
        $this->assertTrue($this->expired[0][1]?->equals($this->tenant->getId()));
        $this->assertFalse($this->context->hasTenant());

        $this->assertCount(1, $this->sent);
        $this->assertSame('owner@example.com', $this->sent[0]->getTo()[0]->getAddress());
        $this->assertSame('The invitation for late@example.com to join Acme has expired', $this->sent[0]->getSubject());
    }

    public function testTheEmailRenders(): void
    {
        $this->invitation('late@example.com', '-1 hour');
        $this->expirer()->expire();

        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../../../../src/Bundle/Platform/Resources/views'), [
            'strict_variables' => true,
        ]);
        $twig->addExtension(new TranslationExtension(PlatformTranslator::create()));

        $html = $twig->render('Invitation/expired.html.twig', $this->sent[0]->getContext());

        $this->assertStringContainsString('Your invitation for late@example.com to join Acme expired', $html);
        $this->assertStringContainsString('href="/tenant/members"', $html);
    }

    public function testTheInviterIsWrittenToInTheirOwnLanguage(): void
    {
        $this->owner->setLocale('fr');
        $this->invitation('late@example.com', '-1 hour');

        $this->expirer()->expire();

        $this->assertSame('L’invitation envoyée à late@example.com pour rejoindre Acme a expiré', $this->sent[0]->getSubject());
        $this->assertSame('fr', $this->sent[0]->getLocale());
    }

    public function testASecondRunDoesNothing(): void
    {
        $this->invitation('late@example.com', '-1 hour');
        $this->expirer()->expire();

        $this->assertSame(0, $this->expirer()->expire());
        $this->assertCount(1, $this->expired);
        $this->assertCount(1, $this->sent);
    }

    public function testLeavesOpenAcceptedAndRevokedInvitationsAlone(): void
    {
        $open = $this->invitation('open@example.com', '+1 hour');
        $accepted = $this->invitation('accepted@example.com', '-1 hour');
        $accepted->markAccepted();
        $revoked = $this->invitation('revoked@example.com', '-1 hour');
        $revoked->revoke();
        $this->em->flush();

        $this->assertSame(0, $this->expirer()->expire());
        $this->assertNull($open->getExpiredAt());
        $this->assertNull($accepted->getExpiredAt());
        $this->assertNull($revoked->getExpiredAt());
        $this->assertSame([], $this->sent);
    }

    /**
     * The read and the update are apart, so one sent again in between must keep its new life.
     */
    public function testAnInvitationSentAgainSinceItWasReadIsNotMarked(): void
    {
        $invitation = $this->invitation('late@example.com', '-1 hour');
        $now = CarbonImmutable::now();
        $this->assertCount(1, $this->invitations->findNewlyExpired($now));

        $invitation->renew('new-hash', $now->addDay());
        $this->em->flush();

        $this->assertFalse($this->invitations->markExpired($invitation, $now));
        $this->assertTrue($invitation->isPending());
    }

    public function testAnInvitationSentAgainCanExpireAgain(): void
    {
        $invitation = $this->invitation('late@example.com', '-1 hour');
        $this->expirer()->expire();

        $invitation->renew('new-hash', CarbonImmutable::now()->subMinute());
        $this->em->flush();
        $this->assertNull($invitation->getExpiredAt());

        $this->assertSame(1, $this->expirer()->expire());
        $this->assertCount(2, $this->sent);
    }

    public function testInvitationsOfEveryTenantAreMarkedWithTheirOwnTenantInScope(): void
    {
        $other = $this->persistTenant($this->em, 'Other');
        $this->persistMembership($this->em, $this->owner, $other, 'owner');
        $this->invitation('first@example.com', '-2 hours');
        $this->invitation('second@example.com', '-1 hour', $other);

        $this->assertSame(2, $this->expirer()->expire());
        $this->assertTrue($this->expired[0][1]?->equals($this->tenant->getId()));
        $this->assertTrue($this->expired[1][1]?->equals($other->getId()));
    }

    public function testAnOldExpiryIsMarkedWithoutAnEmail(): void
    {
        $this->invitation('ancient@example.com', '-8 days');

        $this->assertSame(1, $this->expirer()->expire());
        $this->assertCount(1, $this->expired);
        $this->assertSame([], $this->sent);
    }

    public function testNobodyIsToldWhenTheInviterIsGone(): void
    {
        $this->em->persist(new Invitation($this->tenant, 'late@example.com', 'member', 'hash', null, CarbonImmutable::now()->subHour()));
        $this->em->flush();

        $this->assertSame(1, $this->expirer()->expire());
        $this->assertSame([], $this->sent);
    }

    public function testAnInviterWhoCanNoLongerInviteIsNotTold(): void
    {
        $this->invitation('late@example.com', '-1 hour');
        $this->ownership->deactivate();
        $this->em->flush();

        $this->assertSame(1, $this->expirer()->expire());
        $this->assertSame([], $this->sent);
    }

    public function testNobodyIsToldWhenThePersonJoinedOrWasInvitedAgain(): void
    {
        $joined = $this->persistUser($this->em, 'joined@example.com');
        $this->persistMembership($this->em, $joined, $this->tenant, 'member');
        $this->invitation('joined@example.com', '-1 hour');
        $this->invitation('again@example.com', '-1 hour');
        $this->invitation('again@example.com', '+1 day');

        $this->assertSame(2, $this->expirer()->expire());
        $this->assertSame([], $this->sent);
    }

    public function testTheEmailCanBeTurnedOff(): void
    {
        $this->invitation('late@example.com', '-1 hour');

        $this->assertSame(1, $this->expirer(notify: false)->expire());
        $this->assertCount(1, $this->expired);
        $this->assertSame([], $this->sent);
    }

    public function testAFailingEmailDoesNotStopTheRest(): void
    {
        $this->mailFails = true;
        $first = $this->invitation('first@example.com', '-2 hours');
        $second = $this->invitation('second@example.com', '-1 hour');

        $this->assertSame(2, $this->expirer()->expire());
        $this->assertNotNull($first->getExpiredAt());
        $this->assertNotNull($second->getExpiredAt());
    }

    public function testTheCommandSaysHowManyItMarked(): void
    {
        $this->invitation('late@example.com', '-1 hour');

        $input = new ArrayInput([]);
        $output = new BufferedOutput();
        $command = new ExpireInvitationsCommand($this->expirer());
        $command->setIo(new IO($input, $output));

        $this->assertSame(0, $command->run($input, $output));
        $this->assertStringContainsString('Marked 1 invitation(s) as expired.', $output->fetch());
    }

    private function invitation(string $email, string $expires, ?Tenant $tenant = null): Invitation
    {
        $invitation = new Invitation($tenant ?? $this->tenant, $email, 'member', 'hash-' . new Ulid()->toBase32(), $this->owner, CarbonImmutable::now()->modify($expires));
        $this->em->persist($invitation);
        $this->em->flush();

        return $invitation;
    }

    private function expirer(bool $notify = true): InvitationExpirer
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
        $urls->method('generate')->willReturn('/tenant/members');

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvitationExpiredEvent::class, function (InvitationExpiredEvent $event): void {
            $this->expired[] = [$event->getInvitation(), $this->context->getTenantId()];
        });

        $linkContext = new EmailLinkContext(self::createStub(RouterInterface::class), new RequestStack(), '', true);
        $permissions = TenantPermissions::checker($this->memberships, new TenantRoles());
        $translator = PlatformTranslator::create();

        $manager = new InvitationManager(
            $this->em,
            $this->invitations,
            $this->memberships,
            new TenantRoles(),
            $permissions,
            new InvitationTokens('secret'),
            new InvitationMailer($mailer, $translator, $linkContext, $urls, '@SolidWorxPlatform/Invitation/email.html.twig', null),
            new MemberSeats($this->memberships, $this->invitations, new NoopFeatureGate()),
            $dispatcher,
            new NullLogger(),
            UserTenant::class,
            604800,
        );

        return new InvitationExpirer(
            $this->invitations,
            $manager,
            $this->memberships,
            $permissions,
            new TenantManager($this->context, $this->em, new TenantLock()),
            $dispatcher,
            $mailer,
            $translator,
            $linkContext,
            $urls,
            new NullLogger(),
            $notify,
            '@SolidWorxPlatform/Invitation/expired.html.twig',
        );
    }
}
