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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;

#[CoversClass(InvitationTokens::class)]
final class InvitationTokensTest extends TestCase
{
    public function testAGeneratedTokenHashesToWhatIsStored(): void
    {
        $tokens = new InvitationTokens('secret');
        ['token' => $token, 'hash' => $hash] = $tokens->generate();

        $this->assertSame($hash, $tokens->hashOf($token));
        $this->assertNotSame($token, $hash);
        $this->assertStringNotContainsString($token, $hash);
    }

    public function testTokensDiffer(): void
    {
        $tokens = new InvitationTokens('secret');

        $this->assertNotSame($tokens->generate()['token'], $tokens->generate()['token']);
    }

    public function testATokenSignedWithAnotherSecretIsRefused(): void
    {
        ['token' => $token] = new InvitationTokens('one')->generate();

        $this->assertNull(new InvitationTokens('two')->hashOf($token));
    }

    public function testATamperedOrMalformedTokenIsRefused(): void
    {
        $tokens = new InvitationTokens('secret');
        ['token' => $token] = $tokens->generate();
        [$random, $signature] = explode('.', $token);

        $this->assertNull($tokens->hashOf('x' . $random . '.' . $signature));
        $this->assertNull($tokens->hashOf($random));
        $this->assertNull($tokens->hashOf($random . '.' . $signature . '.extra'));
        $this->assertNull($tokens->hashOf(''));
    }
}
