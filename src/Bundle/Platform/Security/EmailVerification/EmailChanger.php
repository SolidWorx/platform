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

namespace SolidWorx\Platform\PlatformBundle\Security\EmailVerification;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Exception\UntrustedLinkHostException;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use function mb_strtolower;

/**
 * Moves an account to another address.
 *
 * With email verification on, the new address only counts once its owner confirmed it: until then
 * the user signs in with the old one, and password resets go there. The old address is told at once, so
 * its owner can act before the change is made.
 */
final readonly class EmailChanger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserLookup $users,
        private AccountNotifier $notifier,
        #[Autowire(service: 'limiter.solidworx_platform_email_change')]
        private RateLimiterFactoryInterface $limiter,
        // Not registered while email verification is turned off.
        private ?EmailVerifier $emailVerifier = null,
    ) {
    }

    /**
     * @return bool false when the address belongs to someone else. With verification on that is never said:
     *              the owner of the address gets an email instead
     *
     * @throws RateLimitExceededException after too many changes: each can mail an address of the user's choice
     * @throws TransportExceptionInterface
     * @throws UntrustedLinkHostException
     */
    public function change(User $user, string $email): bool
    {
        $email = mb_strtolower($email);

        if ($email === mb_strtolower((string) $user->getEmail())) {
            $user->setPendingEmail(email: null);
            $this->entityManager->flush();

            return true;
        }

        $this->limiter->create($user->getId()->toRfc4122())->consume()->ensureAccepted();

        $owner = $this->users->byEmail($email);
        $isTaken = $owner instanceof UserInterface && ! $owner->getId()->equals($user->getId());

        if (! $this->emailVerifier instanceof EmailVerifier) {
            if ($isTaken) {
                return false;
            }

            $user->setEmail($email);
            $this->entityManager->flush();

            return true;
        }

        $user->setPendingEmail($email);
        $this->entityManager->flush();

        if ($user->isVerified()) {
            $this->notifier->notify((string) $user->getEmail(), 'email_change');
        }

        if ($isTaken) {
            $this->notifier->notify($email, 'email_taken');
        } else {
            $this->emailVerifier->sendEmailConfirmation($user);
        }

        return true;
    }
}
