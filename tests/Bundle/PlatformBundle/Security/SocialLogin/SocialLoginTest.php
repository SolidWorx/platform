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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\SocialLogin;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\GoogleProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Identity;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\IdentityProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Purpose;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginException;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\FakeGoogle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use function base64_encode;
use function hash;
use function parse_str;
use function parse_url;
use function rtrim;
use function strtr;

#[CoversClass(SocialLogin::class)]
#[CoversClass(GoogleProvider::class)]
final class SocialLoginTest extends TestCase
{
    private Session $session;

    /**
     * @var array<array-key, mixed>
     */
    private array $query = [];

    private FakeGoogle $google;

    #[Override]
    protected function setUp(): void
    {
        $this->google = new FakeGoogle();
        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testTheFullRoundTrip(): void
    {
        $this->start();

        self::assertSame('client', $this->query['client_id']);
        self::assertSame(FakeGoogle::REDIRECT, $this->query['redirect_uri']);
        self::assertSame('S256', $this->query['code_challenge_method']);
        self::assertSame('select_account', $this->query['prompt']);

        $identity = $this->finish($this->state());

        self::assertSame('google-1', $identity->id);
        self::assertSame('ada@example.com', $identity->email);
        self::assertSame('Ada', $identity->firstName);
        self::assertSame('the-code', $this->google->sent['code']);

        $verifier = $this->google->sent['code_verifier'];
        self::assertIsString($verifier);
        self::assertSame($this->query['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }

    /**
     * Without this, a link from someone else could sign the visitor in to that person's account.
     */
    public function testAnAnswerThisBrowserDidNotAskForIsRefused(): void
    {
        $this->assertFails('expired', 'anything');

        $this->start();
        $this->assertFails('expired', 'another-state');
    }

    public function testAnAnswerWorksOnce(): void
    {
        $this->start();
        $state = $this->state();
        $this->finish($state);

        $this->assertFails('expired', $state);
    }

    public function testAWrongStateUsesUpTheAttempt(): void
    {
        $this->start();
        $this->assertFails('expired', 'guess');
        $this->assertFails('expired', $this->state());
    }

    /**
     * The state is the same for every provider, so the name has to be checked too.
     */
    public function testAnAnswerOfAnotherProviderIsRefused(): void
    {
        $this->start();
        $other = self::createStub(IdentityProvider::class);
        $other->method('getName')->willReturn('other');

        try {
            $this->socialLogin()->finish($this->request([
                'state' => $this->state(),
                'code' => 'the-code',
            ]), $other);
            self::fail('Expected a refusal.');
        } catch (SocialLoginException $exception) {
            self::assertSame('expired', $exception->reason);
        }
    }

    public function testAnAnswerWithoutACodeWasCancelled(): void
    {
        $this->start();

        $this->assertFails('cancelled', $this->state(), code: '');
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('badClaims')]
    public function testAnAccountWithoutAnIdOrAddressIsRefused(array $claims): void
    {
        $this->google->claims = [...$this->google->claims, ...$claims];
        $this->start();

        $this->assertFails('failed', $this->state());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badClaims(): iterable
    {
        yield 'no id' => [[
            'sub' => '',
        ]];
        yield 'no address' => [[
            'email' => null,
        ]];
    }

    #[TestWith(['{"error":"invalid_grant"}'])]
    #[TestWith(['{}'])]
    #[TestWith(['<html>'])]
    public function testACodeGoogleDoesNotAcceptIsRefused(string $token): void
    {
        $this->google->token = $token;
        $this->start();

        $this->assertFails('failed', $this->state());
    }

    /**
     * Only the JSON value true counts, not text that looks like it.
     */
    public function testAnUnclearAnswerAboutTheAddressMeansNotConfirmed(): void
    {
        $this->google->claims = [
            ...$this->google->claims,
            'email' => 'ada@gmail.com',
            'email_verified' => 'true',
        ];
        $this->start();

        self::assertFalse($this->finish($this->state())->isEmailVerified);
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('addresses')]
    public function testOnlyAnAddressGoogleHostsCountsAsConfirmed(array $claims, bool $expected): void
    {
        $this->google->claims = [...$this->google->claims, ...$claims];
        $this->start();

        self::assertSame($expected, $this->finish($this->state())->isEmailVerified);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'Gmail' => [[
            'email' => 'ada@gmail.com',
        ], true];
        yield 'a Workspace domain' => [[
            'hd' => 'example.com',
        ], true];
        yield 'an address from elsewhere, which may have a new owner' => [[], false];
        yield 'a domain that ends the same' => [[
            'email' => 'ada@notgmail.com',
        ], false];
    }

    private function start(): void
    {
        $socialLogin = $this->socialLogin();
        $provider = $socialLogin->get('google');
        self::assertInstanceOf(GoogleProvider::class, $provider);

        $url = $socialLogin->start($this->request(), $provider, Purpose::Login)->getTargetUrl();
        self::assertSame('accounts.google.com', parse_url($url, PHP_URL_HOST));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $this->query);
        self::assertSame(Purpose::Login, $socialLogin->purpose($this->request()));
    }

    private function finish(string $state, string $code = 'the-code'): Identity
    {
        $socialLogin = $this->socialLogin();
        $provider = $socialLogin->get('google');
        self::assertInstanceOf(GoogleProvider::class, $provider);

        return $socialLogin->finish($this->request([
            'state' => $state,
            'code' => $code,
        ]), $provider);
    }

    private function assertFails(string $reason, string $state, string $code = 'the-code'): void
    {
        try {
            $this->finish($state, $code);
            self::fail('Expected a refusal.');
        } catch (SocialLoginException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    private function state(): string
    {
        $state = $this->query['state'] ?? null;
        self::assertIsString($state);

        return $state;
    }

    /**
     * @param array<string, string> $query
     */
    private function request(array $query = []): Request
    {
        $request = Request::create(FakeGoogle::REDIRECT, 'GET', $query);
        $request->setSession($this->session);

        return $request;
    }

    private function socialLogin(): SocialLogin
    {
        return new SocialLogin([new GoogleProvider()], $this->google->clients());
    }
}
