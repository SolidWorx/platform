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

namespace SolidWorx\Platform\PlatformBundle\Security\TwoFactor;

use SensitiveParameter;
use SolidWorx\Platform\PlatformBundle\Contracts\Doctrine\Repository\UserRepository;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;

/**
 * Turns the second sign-in step on and off for a user, and tells them by email when it does.
 *
 * The methods do not ask whether the user may do this. Check the code of a new authenticator app and
 * `IS_AUTHENTICATED_VERY_RECENTLY` before you call them.
 */
final readonly class TwoFactorManager
{
    public function __construct(
        private UserRepository $userRepository,
        private BackupCodeGeneratorInterface $backupCodeGenerator,
        private AccountNotifier $notifier,
    ) {
    }

    /**
     * @return list<string> the new backup codes, to show now: only their hashes are kept. Empty when the
     *                      user still has codes
     */
    public function enableApp(User $user, #[SensitiveParameter] string $secret): array
    {
        return $this->enable($user, static fn (): User => $user->setTotpSecret($secret));
    }

    /**
     * @return list<string> see {@see self::enableApp()}
     */
    public function enableEmail(User $user): array
    {
        return $this->enable($user, static fn (): User => $user->enableEmailAuth(enabled: true));
    }

    public function disableApp(User $user): void
    {
        $this->disable($user, static fn (): User => $user->setTotpSecret(''));
    }

    public function disableEmail(User $user): void
    {
        $this->disable($user, static fn (): User => $user->enableEmailAuth(enabled: false));
    }

    /**
     * @return list<string> the new backup codes. The old ones stop working
     */
    public function renewBackupCodes(User $user): array
    {
        $codes = $this->backupCodeGenerator->generateBackupCodes();
        $user->setBackUpCodes($codes);
        $this->userRepository->save($user);

        return $codes;
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string>
     */
    private function enable(User $user, callable $change): array
    {
        $wasEnabled = $user->is2FaEnabled();
        $change();
        $codes = [];

        if ($user->getBackupCodes() === []) {
            $codes = $this->backupCodeGenerator->generateBackupCodes();
            $user->setBackUpCodes($codes);
        }

        // A device trusted before never passed the step that is asked for now.
        $user->forgetTrustedDevices();
        $this->userRepository->save($user);

        if (! $wasEnabled) {
            $this->notifier->notify((string) $user->getEmail(), 'two_factor_enabled');
        }

        return $codes;
    }

    /**
     * @param callable(): mixed $change
     */
    private function disable(User $user, callable $change): void
    {
        $wasEnabled = $user->is2FaEnabled();
        $change();

        if (! $user->is2FaEnabled()) {
            $user->setBackUpCodes([]);
        }

        $user->forgetTrustedDevices();

        $this->userRepository->save($user);

        if ($wasEnabled && ! $user->is2FaEnabled()) {
            $this->notifier->notify((string) $user->getEmail(), 'two_factor_disabled');
        }
    }
}
