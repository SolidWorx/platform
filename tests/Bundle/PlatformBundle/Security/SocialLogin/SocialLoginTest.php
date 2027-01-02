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

use Carbon\CarbonImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\GoogleProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Identity;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\Purpose;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use function base64_encode;
use function hash;
use function json_encode;
use function parse_str;
use function parse_url;
use function rtrim;
use function strtr;

#[CoversClass(SocialLogin::class)]
#[CoversClass(GoogleProvider::class)]
final class SocialLoginTest extends TestCase
{
    private const string REDIRECT = 'https://app.example.com/social-login/google/callback';

    private Session $session;

    /**
     * @var array<array-key, mixed>
     */
    private array $query = [];

    /**
     * @var array<string, mixed>
     */
    private array $claims = [];

    /**
     * @var array<array-key, mixed>
     */
    private array $sent = [];

    #[Override]
    protected function setUp(): void
    {
        CarbonImmutable::setTestNow('2027-01-01 12:00:00');
        $this->session = new Session(new MockArraySessionStorage());
    }

    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function testTheFullRoundTrip(): void
    {
        $this->start();

        self::assertSame('client', $this->query['client_id']);
        self::assertSame(self::REDIRECT, $this->query['redirect_uri']);
        self::assertSame('S256', $this->query['code_challenge_method']);

        $identity = $this->finish($this->state());

        self::assertSame('google-1', $identity->id);
        self::assertSame('ada@example.com', $identity->email);
        self::assertSame('the-code', $this->sent['code']);

        $verifier = $this->sent['code_verifier'];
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

    public function testAnAnswerThatTookTooLongIsRefused(): void
    {
        $this->start();
        CarbonImmutable::setTestNow('2027-01-01 12:10:01');

        $this->assertFails('expired', $this->state());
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
    public function testATokenThatIsNotMeantForThisRequestIsRefused(array $claims): void
    {
        $this->claims = $claims;
        $this->start();

        $this->assertFails('failed', $this->state());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badClaims(): iterable
    {
        yield 'another application' => [[
            'aud' => 'someone-else',
        ]];
        yield 'another issuer' => [[
            'iss' => 'https://evil.example',
        ]];
        yield 'expired' => [[
            'exp' => 1,
        ]];
        yield 'another nonce' => [[
            'nonce' => 'x',
        ]];
        yield 'no id' => [[
            'sub' => '',
        ]];
        yield 'no address' => [[
            'email' => null,
        ]];
    }

    /**
     * Only the JSON value true counts, not text that looks like it.
     */
    public function testAnUnclearAnswerAboutTheAddressMeansNotConfirmed(): void
    {
        $this->claims = [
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
        $this->claims = $claims;
        $this->start();

        self::assertSame($expected, $this->finish($this->state())->isEmailVerified);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'Gmail' => [[
            'email' => 'Ada@Gmail.com',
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

        $url = $socialLogin->start($this->request(), $provider, Purpose::Login);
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
        $request = Request::create(self::REDIRECT, 'GET', $query);
        $request->setSession($this->session);

        return $request;
    }

    private function socialLogin(): SocialLogin
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            self::assertSame('https://oauth2.googleapis.com/token', $url);
            self::assertIsString($options['body']);
            parse_str($options['body'], $this->sent);

            $claims = [
                ...[
                    'iss' => 'https://accounts.google.com',
                    'aud' => 'client',
                    'exp' => CarbonImmutable::now()->getTimestamp() + 3600,
                    'nonce' => $this->query['nonce'] ?? '',
                    'sub' => 'google-1',
                    'email' => 'ada@example.com',
                    'email_verified' => true,
                    'given_name' => 'Ada',
                ],
                ...$this->claims,
            ];

            return new JsonMockResponse([
                'id_token' => 'header.' . rtrim(strtr(base64_encode((string) json_encode($claims)), '+/', '-_'), '=') . '.signature',
            ]);
        });

        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn(self::REDIRECT);

        return new SocialLogin([new GoogleProvider($http, 'client', 'secret')], $urls);
    }
}
