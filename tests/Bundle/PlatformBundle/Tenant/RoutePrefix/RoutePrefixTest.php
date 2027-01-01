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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\RoutePrefix;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\TenantAwareItem;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Ulid;
use function json_encode;
use function restore_exception_handler;

/**
 * The tenant lives in the URL and nowhere else, proven with real requests.
 */
#[CoversNothing]
final class RoutePrefixTest extends TestCase
{
    private RoutePrefixTestKernel $kernel;

    private KernelBrowser $browser;

    private User $user;

    protected function setUp(): void
    {
        $this->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        restore_exception_handler();
    }

    public function testTwoTabsEachSaveInTheirOwnWorkspace(): void
    {
        $a = $this->workspace('A', $this->user);
        $b = $this->workspace('B', $this->user);

        // Both tabs are open before either saves, in one browser with one session.
        $tabA = $this->get('/workspaces/' . $a);
        $tabB = $this->get('/workspaces/' . $b);

        $this->submitItem($tabA, 'from tab A');
        self::assertSame('/workspaces/' . $a, $this->location());
        $this->submitItem($tabB, 'from tab B');
        self::assertSame('/workspaces/' . $b, $this->location());
        $this->submitItem($tabA, 'from tab A again');

        self::assertSame(['from tab A', 'from tab A again'], $this->items($a));
        self::assertSame(['from tab B'], $this->items($b));
    }

    public function testLiveComponentsOfTwoTabsStayInTheirOwnWorkspace(): void
    {
        $a = $this->workspace('A', $this->user);
        $b = $this->workspace('B', $this->user);

        $tabA = $this->get('/workspaces/' . $a);
        $tabB = $this->get('/workspaces/' . $b);

        self::assertSame('/workspaces/' . $a . '/_components/ItemCounter', $this->component($tabA)->attr('data-live-url-value'));

        $this->callAction($tabA, 'add');
        self::assertStringContainsString('count:1', $this->content());
        // The answer of the endpoint names its workspace again, so the next request does too.
        self::assertStringContainsString('/workspaces/' . $a . '/_components/ItemCounter', $this->content());

        $this->callAction($tabB, 'add');
        self::assertStringContainsString('count:1', $this->content());
        $this->callAction($tabA, 'add');
        self::assertStringContainsString('count:2', $this->content());

        self::assertCount(2, $this->items($a));
        self::assertCount(1, $this->items($b));
    }

    public function testALiveComponentRequestWithoutAWorkspaceIsRefused(): void
    {
        $a = $this->workspace('A', $this->user);
        $tab = $this->get('/workspaces/' . $a);

        $this->browser->xmlHttpRequest('POST', '/_components/ItemCounter/add', $this->componentData($tab), server: [
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
        ]);

        self::assertSame(403, $this->statusCode());
        self::assertSame([], $this->items($a));
    }

    public function testAnAccessRuleAlsoCoversThePageUnderThePrefix(): void
    {
        $a = $this->workspace('A', $this->user);

        foreach ([
            '/reports/sales',
            '/workspaces/' . $a . '/reports/sales',
            '/workspaces/' . $a . '/reports/sales?x=/reports/open',
            '/workspaces/' . $a . '/%72eports/sales',
            // The router decodes a slash before it matches, so these open the same page.
            '/workspaces%2F' . $a . '/reports/sales',
            '/workspaces/' . $a . '%2Freports/sales',
            '/workspaces/' . $a . '/reports%2Fsales',
            // Still one address after decoding, not a query or a fragment.
            '/workspaces/' . $a . '/reports/open%3Fx',
            '/workspaces/' . $a . '/reports/open%23x',
            '/workspaces/' . $a . '/reports/open%253Fx',
        ] as $path) {
            $this->get($path);
            self::assertSame(403, $this->statusCode(), $path);
        }

        $this->browser->request('GET', '/index.php/workspaces/' . $a . '/reports/sales', server: [
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => '/index.php',
        ]);
        self::assertSame(403, $this->statusCode());

        // The first rule that matches the page decides, as it does without the prefix.
        $this->get('/workspaces/' . $a . '/reports/open');
        self::assertSame(200, $this->statusCode());
        // A controller sees nothing of how the rule was found.
        self::assertSame('tenant,report', $this->content());
    }

    public function testAnAccessRuleLetsInWhoItNames(): void
    {
        $a = $this->workspace('A', $this->user);
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->em()->flush();
        $this->browser->loginUser($this->user);

        $this->get('/workspaces/' . $a . '/reports/sales');
        self::assertSame(200, $this->statusCode());
        // A rule for the address under the prefix still counts too.
        $this->get('/workspaces/' . $a . '/reports/closed');
        self::assertSame(403, $this->statusCode());
    }

    public function testAnAccessRuleSendsASignedOutVisitorToSignIn(): void
    {
        $a = $this->workspace('A', $this->user);
        $signedOut = new KernelBrowser($this->kernel);

        $signedOut->request('GET', '/workspaces/' . $a . '/reports/sales');
        $prefixed = $signedOut->getResponse()->getStatusCode();
        $signedOut->request('GET', '/reports/sales');

        self::assertSame($signedOut->getResponse()->getStatusCode(), $prefixed);
        self::assertNotSame(200, $prefixed);
    }

    public function testLinksToWorkspacePagesCarryTheWorkspaceAndOthersDoNot(): void
    {
        $a = $this->workspace('A', $this->user);

        $page = $this->get('/workspaces/' . $a);
        self::assertSame('/workspaces/' . $a . '/tenant/members', $page->filter('#members')->attr('href'));
        self::assertSame('/workspaces/' . $a . '/autocomplete/x', $page->filter('#autocomplete')->attr('href'));
        self::assertSame('/profile', $page->filter('#profile')->attr('href'));

        // Outside a workspace there is nothing to carry, also right after a request that had one.
        $list = $this->get('/workspaces');
        self::assertSame('/tenant/members', $list->filter('#members')->attr('href'));
        self::assertSame('/_components/ItemCounter', $list->filter('#component')->attr('href'));
    }

    public function testMembersPageActsOnTheWorkspaceOfItsUrl(): void
    {
        $a = $this->workspace('A', $this->user);
        $b = $this->workspace('B', $this->user);
        $other = $this->user('other@example.com');
        $membershipB = $this->membership($other, $b, 'member');
        $this->membership($other, $a, 'member');

        $members = $this->get('/workspaces/' . $b . '/tenant/members');
        self::assertSame(200, $this->statusCode());
        $this->get('/workspaces/' . $a . '/tenant/members');

        $action = '/workspaces/' . $b . '/tenant/members/' . $membershipB . '/deactivate';
        $this->browser->submit($members->filter('form[action="' . $action . '"]')->form());

        self::assertSame('/workspaces/' . $b . '/tenant/members', $this->location());
        $em = $this->em();
        self::assertFalse($em->find(UserTenant::class, $membershipB)?->isActive());
    }

    public function testAPersonWithOneWorkspaceIsRedirectedAndNeverQuietlyGivenIt(): void
    {
        $a = $this->workspace('A', $this->user);

        $this->get('/forgotten');
        self::assertSame('/tenant/select', $this->location());
        self::assertStringNotContainsString('rendered', $this->content());

        $this->browser->followRedirect();
        self::assertSame('/workspaces/' . $a, $this->location());
    }

    public function testAPersonWithSeveralWorkspacesPicksOneAndLandsInIt(): void
    {
        $this->workspace('A', $this->user);
        $b = $this->workspace('B', $this->user);

        $this->get('/forgotten');
        $page = $this->browser->followRedirect();
        self::assertSame(200, $this->statusCode());

        $this->browser->submit($page->filter('form')->reduce(
            static fn (Crawler $form): bool => $form->filter('[name=tenant][value="' . $b . '"]')->count() > 0 || $form->filter('[name=tenant][value="' . Ulid::fromString($b)->toBase58() . '"]')->count() > 0,
        )->form());

        self::assertSame('/workspaces/' . $b, $this->location());

        // The choice is not remembered: a URL without a workspace still has none.
        $this->get('/forgotten');
        self::assertSame('/tenant/select', $this->location());
    }

    public function testTheSwitcherMovesToTheOtherWorkspace(): void
    {
        $a = $this->workspace('A', $this->user);
        $b = $this->workspace('B', $this->user);

        $page = $this->get('/workspaces/' . $a);
        $token = (string) $page->filter('form[action="/tenant/select"] input[name=_token]')->attr('value');
        $this->browser->request('POST', '/tenant/select', [
            '_token' => $token,
            'tenant' => $b,
        ]);

        self::assertSame('/workspaces/' . $b, $this->location());
    }

    public function testANewWorkspaceIsEntered(): void
    {
        $this->get('/forgotten');
        self::assertSame('/tenant/onboarding', $this->location());

        $page = $this->browser->followRedirect();
        $form = $page->filter('form')->reduce(static fn (Crawler $form): bool => $form->filter('input[name$="[name]"]')->count() > 0)->form();
        $form[(string) $page->filter('input[name$="[name]"]')->attr('name')] = 'Fresh';
        $this->browser->submit($form);

        $tenant = $this->em()->getRepository(Tenant::class)->findOneBy([
            'name' => 'Fresh',
        ]);
        self::assertInstanceOf(Tenant::class, $tenant);
        self::assertSame('/workspaces/' . $tenant->getId(), $this->location());

        // With a workspace of its own, cancelling creating another leads back to it.
        $this->get('/tenant/onboarding');
        self::assertSame(200, $this->statusCode());
    }

    public function testAcceptingAnInvitationEntersItsWorkspace(): void
    {
        $this->workspace('Mine', $this->user);
        $owner = $this->user('owner@example.com');
        $b = $this->workspace('Theirs', $owner);

        $tenant = $this->em()->find(Tenant::class, Ulid::fromString($b));
        self::assertInstanceOf(Tenant::class, $tenant);
        $mail = '';
        $this->service(EventDispatcherInterface::class)->addListener(MessageEvent::class, static function (MessageEvent $event) use (&$mail): void {
            $message = $event->getMessage();
            $mail = $message instanceof Email ? (string) $message->getHtmlBody() : '';
        });
        $this->service(InvitationManager::class)->invite($tenant, 'user@example.com', 'member', $owner);
        self::assertSame(1, preg_match('#/invitation/[A-Za-z0-9_.-]+#', $mail, $link), $mail);

        $page = $this->get($link[0]);
        self::assertSame(200, $this->statusCode());
        $this->browser->submit($page->filter('form[method=post]')->reduce(static fn (Crawler $form): bool => $form->filter('input[name=_token]')->count() > 0 && ! str_contains((string) $form->attr('action'), '/tenant/'))->form());

        self::assertSame('/workspaces/' . $b, $this->location());
    }

    public function testThePersonalPagesWorkWithoutAWorkspace(): void
    {
        $this->workspace('A', $this->user);

        $this->get('/profile');

        self::assertSame(200, $this->statusCode());
    }

    public function testAWorkspaceOfSomeoneElseLooksLikeOneThatDoesNotExist(): void
    {
        $a = $this->workspace('A', $this->user);
        $theirs = $this->workspace('Theirs', $this->user('owner@example.com'));

        $answers = [];

        foreach ([$theirs, (string) new Ulid(), 'not-an-id'] as $id) {
            foreach (['/workspaces/' . $id, '/workspaces/' . $id . '/tenant/members', '/workspaces/' . $id . '/_components/ItemCounter'] as $path) {
                $this->get($path);
                $answers[] = $this->statusCode();
            }

            $page = $this->get('/workspaces/' . $a);
            $this->browser->request('POST', '/tenant/select', [
                '_token' => (string) $page->filter('form[action="/tenant/select"] input[name=_token]')->attr('value'),
                'tenant' => $id,
            ]);
            $answers[] = $this->statusCode();
        }

        self::assertSame(array_fill(0, 12, 404), $answers);
    }

    public function testALinkMadeForAnotherTenantPointsIntoIt(): void
    {
        $a = $this->workspace('A', $this->user);
        $urls = $this->service(UrlGeneratorInterface::class);

        $inside = $this->service(TenantManager::class)->runAs(Ulid::fromString($a), static fn (): string => $urls->generate('solidworx_platform_tenant_members'));

        self::assertSame('/workspaces/' . $a . '/tenant/members', $inside);
        self::assertFalse($this->service(TenantContext::class)->hasTenant());
        self::assertSame('/tenant/members', $urls->generate('solidworx_platform_tenant_members'));
        self::assertSame('/workspaces/' . $a . '/tenant/members', $urls->generate('solidworx_platform_tenant_members', [
            'tenant' => $a,
        ]));
    }

    private function boot(): void
    {
        $this->kernel = new RoutePrefixTestKernel();
        $this->kernel->boot();

        $em = $this->em();
        $schema = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $schema->dropDatabase();
        $schema->createSchema($metadata);

        $this->user = $this->user('user@example.com');
        $this->browser = new KernelBrowser($this->kernel);
        $this->browser->loginUser($this->user);
    }

    private function get(string $path): Crawler
    {
        return $this->browser->request('GET', $path);
    }

    private function submitItem(Crawler $page, string $name): void
    {
        $this->browser->submit($page->filter('form[name=form]')->form([
            'form[name]' => $name,
        ]));
    }

    private function component(Crawler $page): Crawler
    {
        return $page->filter('[data-live-name-value=ItemCounter]');
    }

    /**
     * @return array{data: string}
     */
    private function componentData(Crawler $page): array
    {
        return [
            'data' => (string) json_encode([
                'props' => json_decode((string) $this->component($page)->attr('data-live-props-value'), associative: true, flags: JSON_THROW_ON_ERROR),
                'updated' => [],
                'args' => [],
            ], JSON_THROW_ON_ERROR),
        ];
    }

    private function callAction(Crawler $page, string $action): void
    {
        $this->browser->xmlHttpRequest('POST', $this->component($page)->attr('data-live-url-value') . '/' . $action, $this->componentData($page), server: [
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
        ]);

        self::assertSame(200, $this->statusCode(), $this->content());
    }

    private function statusCode(): int
    {
        return $this->browser->getResponse()->getStatusCode();
    }

    private function location(): ?string
    {
        return $this->browser->getResponse()->headers->get('Location');
    }

    private function content(): string
    {
        return (string) $this->browser->getResponse()->getContent();
    }

    private function em(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    private function user(string $email): User
    {
        $user = new User();
        $user->setEmail($email)->setPassword('x')->setEnabled(true);
        $user->setVerified(true);
        $em = $this->em();
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function workspace(string $name, User $owner): string
    {
        $em = $this->em();
        $tenant = new Tenant($name);
        $em->persist($tenant);
        $em->flush();
        $this->membership($owner, (string) $tenant->getId(), 'owner');

        return (string) $tenant->getId();
    }

    private function membership(User $user, string $tenant, string $role): string
    {
        $em = $this->em();
        $member = $em->find(User::class, $user->getId());
        $workspace = $em->find(Tenant::class, Ulid::fromString($tenant));
        self::assertInstanceOf(User::class, $member);
        self::assertInstanceOf(Tenant::class, $workspace);
        $membership = new UserTenant($member, $workspace, $role);
        $em->persist($membership);
        $em->flush();

        return (string) $membership->getId();
    }

    /**
     * @return list<string>
     */
    private function items(string $tenant): array
    {
        /** @var list<string> */
        return $this->em()->getConnection()->fetchFirstColumn(
            'SELECT name FROM ' . $this->em()->getClassMetadata(TenantAwareItem::class)->getTableName() . ' WHERE tenant_id = ? ORDER BY id',
            [Ulid::fromString($tenant)->toBinary()],
        );
    }
}
