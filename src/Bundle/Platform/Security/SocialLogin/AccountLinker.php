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

namespace SolidWorx\Platform\PlatformBundle\Security\SocialLogin;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitedUserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function mb_substr;

/**
 * Decides which account an {@see Identity} belongs to.
 *
 * An existing account is only joined when both sides confirmed the address. If the provider did not, anyone
 * could claim the address there. If this application did not, whoever signed up here with the address of
 * someone else would share the account with its real owner.
 */
final readonly class AccountLinker
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserLookup $users,
        private InvitedUserFactory $userFactory,
        private AccountNotifier $notifier,
        #[Autowire(param: 'solidworx_platform.security.registration.enabled')]
        private bool $isRegistrationEnabled,
    ) {
    }

    /**
     * @throws SocialLoginException
     */
    public function resolve(IdentityProvider $provider, Identity $identity): User
    {
        $user = $this->findByIdentity($provider, $identity);

        if ($user instanceof User) {
            return $user;
        }

        if (! $identity->isEmailVerified) {
            // The same answer as for an account that exists, so that it does not tell whether one does.
            throw new SocialLoginException('sign_in_first');
        }

        $user = $this->users->byEmail($identity->email);

        if (! $user instanceof UserInterface) {
            return $this->register($provider, $identity);
        }

        if (! $user instanceof User || ! $user->isVerified()) {
            throw new SocialLoginException('sign_in_first');
        }

        // Signing in refuses a disabled user; leave the account as it is.
        if (! $user->isEnabled()) {
            return $user;
        }

        // Somebody else at the provider has, or had, the same address. Never swap one for the other.
        if ($provider->getUserId($user) !== null) {
            throw new SocialLoginException('sign_in_first');
        }

        $this->connect($user, $provider, $identity);

        return $user;
    }

    /**
     * @throws SocialLoginException
     */
    public function connect(User $user, IdentityProvider $provider, Identity $identity): void
    {
        $owner = $this->findByIdentity($provider, $identity);

        if ($owner instanceof User) {
            if ($owner->getId()->equals($user->getId())) {
                return;
            }

            throw new SocialLoginException('in_use');
        }

        // Whoever signed up with the address of someone else would keep a way in after its owner confirms it.
        if (! $user->isVerified()) {
            throw new SocialLoginException('sign_in_first');
        }

        $provider->setUserId($user, $identity->id);
        $this->save();
        $this->notifier->notify((string) $user->getEmail(), 'provider_connected', [
            '%provider%' => $provider->getLabel(),
        ]);
    }

    /**
     * @throws SocialLoginException when the user would have no way left to sign in
     */
    public function disconnect(User $user, IdentityProvider $provider): void
    {
        if ((string) $user->getPassword() === '') {
            throw new SocialLoginException('password_needed');
        }

        if ($provider->getUserId($user) === null) {
            return;
        }

        $provider->setUserId($user, id: null);
        $this->save();
        $this->notifier->notify((string) $user->getEmail(), 'provider_disconnected', [
            '%provider%' => $provider->getLabel(),
        ]);
    }

    /**
     * @throws SocialLoginException
     */
    private function register(IdentityProvider $provider, Identity $identity): User
    {
        if (! $this->isRegistrationEnabled) {
            throw new SocialLoginException('no_account');
        }

        // No password: nothing matches an empty one. "Forgot password" gives the user one if they want it.
        $user = $this->userFactory->create($identity->email, mb_substr($identity->firstName, 0, 45), mb_substr($identity->lastName, 0, 45), '');

        if (! $user instanceof User) {
            throw new SocialLoginException('failed');
        }

        $user->setVerified(verified: true);
        $provider->setUserId($user, $identity->id);
        $this->entityManager->persist($user);
        $this->save();

        return $user;
    }

    private function findByIdentity(IdentityProvider $provider, Identity $identity): ?User
    {
        $user = $this->users->byProperty($provider->getUserProperty(), $identity->id);

        return $user instanceof User ? $user : null;
    }

    /**
     * @throws SocialLoginException
     */
    private function save(): void
    {
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new SocialLoginException('in_use', $exception);
        }
    }
}
