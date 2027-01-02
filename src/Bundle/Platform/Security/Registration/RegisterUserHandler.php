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

namespace SolidWorx\Platform\PlatformBundle\Security\Registration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\AccountNotifier;
use SolidWorx\Platform\PlatformBundle\Security\UserLookup;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitedUserFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The new user gets the verification link, as every new user does. The owner of an address that is
 * taken gets a note instead, because the page must not say that it is.
 */
#[AsMessageHandler]
final readonly class RegisterUserHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserLookup $users,
        private InvitedUserFactory $userFactory,
        private AccountNotifier $notifier,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function __invoke(RegisterUser $message): void
    {
        $this->localeSwitcher->runWithLocale($message->locale, function () use ($message): void {
            $existing = $this->users->byEmail($message->email);

            if ($existing instanceof UserInterface) {
                // Someone who was locked out is not told to sign in.
                if (! $existing instanceof User || $existing->isEnabled()) {
                    $this->notifier->notify($message->email, 'email_taken');
                }

                return;
            }

            $user = $this->userFactory->create($message->email, $message->firstName, $message->lastName, $message->hashedPassword);
            $user->setVerified(verified: false);

            if ($user instanceof User && $message->timezone !== null) {
                $user->setTimezone($message->timezone);
            }

            try {
                $this->entityManager->persist($user);
                $this->entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                // The form was sent twice at the same moment.
                $this->notifier->notify($message->email, 'email_taken');
            }
        });
    }
}
