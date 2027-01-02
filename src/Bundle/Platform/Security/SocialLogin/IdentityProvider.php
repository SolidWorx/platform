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

use SensitiveParameter;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A service people can sign in with. {@see GoogleProvider} is built in; implement this for another one
 * and it appears on the pages by itself.
 *
 * The platform keeps the state, the nonce and the PKCE verifier in the session and checks the state.
 */
#[AutoconfigureTag(name: self::TAG)]
interface IdentityProvider
{
    public const string TAG = 'solidworx_platform.identity_provider';

    /**
     * Part of the address of the sign-in pages: lower-case letters, digits and dashes.
     */
    public function getName(): string;

    /**
     * The name people know it by, such as "Google".
     */
    public function getLabel(): string;

    public function getAuthorizationUrl(string $redirectUri, string $state, string $nonce, string $codeChallenge): string;

    /**
     * Exchanges the code the provider sent back for the identity. The provider has to check that the answer
     * is meant for this application and this nonce.
     *
     * @throws SocialLoginException
     */
    public function fetchIdentity(#[SensitiveParameter] string $code, string $redirectUri, string $nonce, #[SensitiveParameter] string $codeVerifier): Identity;

    /**
     * The property of the user that holds the id of their account at the provider. Give the column a
     * unique index.
     */
    public function getUserProperty(): string;

    public function getUserId(User $user): ?string;

    public function setUserId(User $user, ?string $id): void;
}
