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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Security\ReAuthenticationEntryPoint;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Http\EntryPoint\ReAuthenticationEntryPointInterface;

#[CoversClass(ReAuthenticationEntryPoint::class)]
final class ReAuthenticationEntryPointTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function referers(): iterable
    {
        yield 'the page with the button' => ['https://app.example.com/profile?tab=1', 'https://app.example.com/profile?tab=1'];
        yield 'another site' => ['https://evil.example/profile', null];
        yield 'a host that starts the same' => ['https://app.example.com.evil.example/', null];
        yield 'none' => ['', null];
    }

    #[DataProvider('referers')]
    public function testAnActionGoesBackToItsPageAndNeverToAnotherSite(string $referer, ?string $expected): void
    {
        self::assertSame($expected, $this->targetAfter(Request::create('https://app.example.com/_components/x/disable', 'POST', server: [
            'HTTP_REFERER' => $referer,
        ])));
    }

    public function testThePageSymfonyRememberedIsKept(): void
    {
        self::assertSame('/remembered', $this->targetAfter(Request::create('https://app.example.com/profile/email', server: [
            'HTTP_REFERER' => 'https://app.example.com/profile',
        ])));
    }

    private function targetAfter(Request $request): mixed
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('_security.main.target_path', '/remembered');
        $request->setSession($session);

        $response = new Response();
        $formLogin = self::createStub(ReAuthenticationEntryPointInterface::class);
        $formLogin->method('startReAuthentication')->willReturn($response);

        self::assertSame($response, new ReAuthenticationEntryPoint($formLogin)->startReAuthentication($request, new NullToken()));

        return $session->get('_security.main.target_path');
    }
}
