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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\Token;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\LicensingBundle\Token\Claims;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TokenVerifier::class)]
#[CoversClass(Claims::class)]
final class TokenVerifierTest extends TestCase
{
    private const int T = 1796051767;

    private TokenFactory $factory;

    private TokenVerifier $verifier;

    protected function setUp(): void
    {
        $this->factory = new TokenFactory();
        $this->verifier = $this->verifier();
    }

    public function testValidTokenReturnsClaims(): void
    {
        $claims = $this->verifier->verify($this->factory->sign($this->payload()));

        self::assertInstanceOf(Claims::class, $claims);
        self::assertTrue($claims->grants('remove_branding', self::T));
        self::assertFalse($claims->grants('other', self::T));
        self::assertSame(self::T + 604800, $claims->expiresAt);
    }

    /**
     * Separate process: the userland function must not leak into other tests.
     */
    #[RunInSeparateProcess]
    public function testUserlandNativeVerifierIsIgnored(): void
    {
        require __DIR__ . '/Fixtures/userland_native_verifier.php';

        self::assertNull($this->verifier->verify('forged'));
        self::assertInstanceOf(Claims::class, $this->verifier->verify($this->factory->sign($this->payload())));
    }

    public function testWrongInstallIsNull(): void
    {
        self::assertNull($this->verifier->verify($this->factory->sign([
            'ins' => 'other',
        ] + $this->payload())));
    }

    public function testWrongAppIsNull(): void
    {
        self::assertNull($this->verifier->verify($this->factory->sign([
            'app' => 'other',
        ] + $this->payload())));
    }

    public function testExpiredIsNull(): void
    {
        self::assertNull($this->verifier->verify($this->factory->sign([
            'exp' => self::T,
        ] + $this->payload())));
    }

    public function testUnknownKidIsNull(): void
    {
        self::assertNull($this->verifier->verify($this->factory->sign($this->payload(), 'nope')));
    }

    public function testWrongKeyIsNull(): void
    {
        self::assertNull($this->verifier(new TokenFactory())->verify($this->factory->sign($this->payload())));
    }

    public function testTamperedPayloadIsNull(): void
    {
        $parts = explode('.', $this->factory->sign($this->payload()));
        $parts[2] = TokenFactory::b64(json_encode([
            'exp' => self::T + 999999,
        ] + $this->payload(), JSON_THROW_ON_ERROR));

        self::assertNull($this->verifier->verify(implode('.', $parts)));
    }

    #[DataProvider('malformed')]
    public function testMalformedIsNull(string $token): void
    {
        self::assertNull($this->verifier->verify($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'empty' => [''];
        yield 'three parts' => ['v1.test.abc'];
        yield 'v2 prefix' => ['v2.test.abc.def'];
        yield 'bad base64' => ['v1.test.!!!.@@@'];
    }

    public function testNonJsonOrBadClaimsAreNull(): void
    {
        foreach ([
            'ent' => 'x',
            'exp' => '123',
            'iat' => null,
        ] as $key => $bad) {
            self::assertNull($this->verifier->verify($this->factory->sign([
                $key => $bad,
            ] + $this->payload())), $key);
        }

        self::assertNull($this->verifier->verify($this->factory->sign([
            'ent' => [
                'x' => [
                    'until' => 'soon',
                ],
            ],
        ] + $this->payload())));
    }

    public function testUntilInPastDoesNotGrant(): void
    {
        $claims = $this->verifier->verify($this->factory->sign([
            'ent' => [
                'remove_branding' => [
                    'until' => self::T - 1,
                ],
            ],
        ] + $this->payload()));

        self::assertNotNull($claims);
        self::assertFalse($claims->grants('remove_branding', self::T));
    }

    public function testUntilInFutureGrants(): void
    {
        $claims = $this->verifier->verify($this->factory->sign([
            'ent' => [
                'remove_branding' => [
                    'until' => self::T + 1,
                ],
            ],
        ] + $this->payload()));

        self::assertNotNull($claims);
        self::assertTrue($claims->grants('remove_branding', self::T));
    }

    public function testNeedsRefreshAfterRfa(): void
    {
        $claims = $this->verifier->verify($this->factory->sign([
            'rfa' => self::T,
        ] + $this->payload()));

        self::assertNotNull($claims);
        self::assertTrue($claims->needsRefresh(self::T));
        self::assertFalse($claims->needsRefresh(self::T - 1));
    }

    private function verifier(?TokenFactory $factory = null): TokenVerifier
    {
        return new TokenVerifier(($factory ?? $this->factory)->publicKeys(), 'solidinvoice', 'install-1', new MockClock('@' . self::T));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'iss' => 'https://licensing.solidworx.co',
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => [
                'remove_branding' => [
                    'until' => null,
                ],
            ],
            'iat' => self::T,
            'rfa' => self::T + 86400,
            'exp' => self::T + 604800,
        ];
    }
}
