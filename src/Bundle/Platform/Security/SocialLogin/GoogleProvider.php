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

use League\OAuth2\Client\Provider\GoogleUser;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use Override;
use SolidWorx\Platform\PlatformBundle\Model\User;
use function is_string;

final readonly class GoogleProvider implements IdentityProvider
{
    public const string NAME = 'google';

    public const string AUTHORIZATION_HOST = 'accounts.google.com';

    #[Override]
    public function getName(): string
    {
        return self::NAME;
    }

    #[Override]
    public function getLabel(): string
    {
        return 'Google';
    }

    #[Override]
    public function getIdentity(ResourceOwnerInterface $owner): Identity
    {
        $claims = $owner->toArray();
        $id = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;

        if (! $owner instanceof GoogleUser || ! is_string($id) || $id === '' || ! is_string($email) || $email === '') {
            throw new SocialLoginException('failed');
        }

        return new Identity(
            $id,
            $email,
            // Google only hosts Gmail addresses and those of a Workspace domain. Any other address was confirmed
            // once, when the account was made, and may belong to someone else by now.
            ($claims['email_verified'] ?? null) === true && $owner->isEmailTrustworthy(),
            $owner->getFirstName() ?? '',
            $owner->getLastName() ?? '',
        );
    }

    #[Override]
    public function getUserProperty(): string
    {
        return 'googleId';
    }

    #[Override]
    public function getUserId(User $user): ?string
    {
        return $user->getGoogleId();
    }

    #[Override]
    public function setUserId(User $user, ?string $id): void
    {
        $user->setGoogleId($id);
    }
}
