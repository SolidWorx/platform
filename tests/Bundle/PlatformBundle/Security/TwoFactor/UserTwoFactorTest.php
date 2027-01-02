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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\TwoFactor;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\TwoFactor\Traits\UserTwoFactor;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;

#[CoversTrait(UserTwoFactor::class)]
final class UserTwoFactorTest extends TestCase
{
    /**
     * Authenticator apps that ignore the QR code's period always use 30 seconds, so any other
     * period makes their codes fail most of the time.
     */
    public function testTotpUsesTheStandardThirtySecondPeriod(): void
    {
        $user = new ProfileUser();
        $user->setEmail('user@example.com');
        $user->setTotpSecret('JBSWY3DPEHPK3PXP');

        $configuration = $user->getTotpAuthenticationConfiguration();

        self::assertNotNull($configuration);
        self::assertSame(30, $configuration->getPeriod());
        self::assertSame(6, $configuration->getDigits());
        self::assertSame(TotpConfiguration::ALGORITHM_SHA1, $configuration->getAlgorithm());
    }

    public function testABackupCodeIsStoredHashedAndWorksOnce(): void
    {
        $user = new ProfileUser();
        $user->setBackUpCodes(['AAAA-1111', 'BBBB-2222']);

        self::assertNotContains('AAAA-1111', $user->getBackupCodes());
        self::assertTrue($user->isBackupCode('AAAA-1111'));
        self::assertFalse($user->isBackupCode('CCCC-3333'));
        self::assertFalse($user->isBackupCode($user->getBackupCodes()[0]), 'The hash itself is no code.');

        $user->invalidateBackupCode('AAAA-1111');

        self::assertFalse($user->isBackupCode('AAAA-1111'));
        self::assertTrue($user->isBackupCode('BBBB-2222'));
    }

    /**
     * Otherwise updating the platform would lock out everyone who needs one of their old codes.
     */
    public function testACodeStoredBeforeTheyWereHashedStillWorks(): void
    {
        $user = new ProfileUser();
        new ReflectionProperty(User::class, 'backupCodes')->setValue($user, ['AAAA-1111']);

        self::assertTrue($user->isBackupCode('AAAA-1111'));

        $user->invalidateBackupCode('AAAA-1111');

        self::assertSame([], $user->getBackupCodes());
    }
}
