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

use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * What the platform has to know about a provider people can sign in with. The connection itself is a client of
 * KnpUOAuth2ClientBundle with the same name.
 */
#[AutoconfigureTag(name: self::TAG)]
interface IdentityProvider
{
    public const string TAG = 'solidworx_platform.identity_provider';

    /**
     * The key under `knpu_oauth2_client.clients`, and part of the address of the sign-in pages: lower-case
     * letters, digits and dashes.
     */
    public function getName(): string;

    /**
     * The name people know it by, such as "Google".
     */
    public function getLabel(): string;

    /**
     * @param ResourceOwnerInterface $owner the account, as the provider describes it
     *
     * @throws SocialLoginException when the id or the address is missing
     */
    public function getIdentity(ResourceOwnerInterface $owner): Identity;

    /**
     * The property of the user that holds the id of their account at the provider. Give the column a
     * unique index.
     */
    public function getUserProperty(): string;

    public function getUserId(User $user): ?string;

    public function setUserId(User $user, ?string $id): void;
}
