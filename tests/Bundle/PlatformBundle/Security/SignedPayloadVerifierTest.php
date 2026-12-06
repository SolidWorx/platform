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
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;

#[CoversClass(SignedPayloadVerifier::class)]
final class SignedPayloadVerifierTest extends TestCase
{
    private TokenFactory $factory;

    private SignedPayloadVerifier $verifier;

    protected function setUp(): void
    {
        $this->factory = new TokenFactory();
        $this->verifier = new SignedPayloadVerifier($this->factory->publicKeys());
    }

    public function testValidTokenReturnsPayload(): void
    {
        $payload = [
            'a' => 1,
            'b' => [
                'c' => 'd',
            ],
        ];

        $this->assertSame($payload, $this->verifier->verify($this->factory->sign($payload)));
    }

    public function testUnknownKidReturnsNull(): void
    {
        $this->assertNull($this->verifier->verify($this->factory->sign([
            'a' => 1,
        ], 'other')));
    }

    public function testTamperedPayloadReturnsNull(): void
    {
        [$v, $kid, , $sig] = explode('.', $this->factory->sign([
            'a' => 1,
        ]));

        $this->assertNull($this->verifier->verify(implode('.', [$v, $kid, TokenFactory::b64('{"a":2}'), $sig])));
    }

    public function testWrongPartCountReturnsNull(): void
    {
        $this->assertNull($this->verifier->verify($this->factory->sign([
            'a' => 1,
        ]) . '.extra'));
    }

    public function testNonV1PrefixReturnsNull(): void
    {
        $token = $this->factory->sign([
            'a' => 1,
        ]);

        $this->assertNull($this->verifier->verify('v2' . substr($token, 2)));
    }

    public function testInvalidBase64ReturnsNull(): void
    {
        $this->assertNull($this->verifier->verify('v1.test.a$b.c$d'));
    }

    public function testNonArrayJsonReturnsNull(): void
    {
        // TokenFactory::sign() only takes arrays, so sign a JSON string by hand.
        $pair = sodium_crypto_sign_keypair();
        $signed = 'v1.k.' . TokenFactory::b64('"str"');
        $token = $signed . '.' . TokenFactory::b64(sodium_crypto_sign_detached($signed, sodium_crypto_sign_secretkey($pair)));
        $verifier = new SignedPayloadVerifier([
            'k' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ]);

        $this->assertNull($verifier->verify($token));
    }
}
