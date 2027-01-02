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

use Carbon\CarbonImmutable;
use JsonException;
use Override;
use SensitiveParameter;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function base64_decode;
use function count;
use function explode;
use function hash_equals;
use function http_build_query;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function str_ends_with;
use function strtolower;
use function strtr;

/**
 * Sign-in with Google (OpenID Connect, authorization code flow with PKCE).
 */
final readonly class GoogleProvider implements IdentityProvider
{
    public const string AUTHORIZATION_HOST = 'accounts.google.com';

    private const string AUTHORIZATION_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const array ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(param: 'solidworx_platform.security.social_login.google.client_id')]
        private string $clientId,
        #[Autowire(param: 'solidworx_platform.security.social_login.google.client_secret')]
        #[SensitiveParameter]
        private string $clientSecret,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'google';
    }

    #[Override]
    public function getLabel(): string
    {
        return 'Google';
    }

    #[Override]
    public function getAuthorizationUrl(string $redirectUri, string $state, string $nonce, string $codeChallenge): string
    {
        return self::AUTHORIZATION_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    #[Override]
    public function fetchIdentity(#[SensitiveParameter] string $code, string $redirectUri, string $nonce, #[SensitiveParameter] string $codeVerifier): Identity
    {
        try {
            $answer = $this->httpClient->request('POST', self::TOKEN_URL, [
                'body' => [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'code' => $code,
                    'code_verifier' => $codeVerifier,
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => $redirectUri,
                ],
                'timeout' => 10,
                'max_redirects' => 0,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new SocialLoginException('failed', $exception);
        }

        // The token comes straight from Google over TLS, so its signature adds nothing (OpenID Connect
        // Core, 3.1.3.7). The claims do have to be checked.
        $claims = self::claims($answer['id_token'] ?? null);

        $isValid = in_array($claims['iss'] ?? null, self::ISSUERS, strict: true)
            && ($claims['aud'] ?? null) === $this->clientId
            && is_int($claims['exp'] ?? null)
            && $claims['exp'] > CarbonImmutable::now()->getTimestamp()
            && is_string($claims['nonce'] ?? null)
            && hash_equals($nonce, $claims['nonce'])
            && is_string($claims['sub'] ?? null)
            && $claims['sub'] !== ''
            && is_string($claims['email'] ?? null)
            && $claims['email'] !== '';

        if (! $isValid) {
            throw new SocialLoginException('failed');
        }

        return new Identity(
            $claims['sub'],
            $claims['email'],
            ($claims['email_verified'] ?? false) === true && self::isAuthoritative($claims),
            is_string($claims['given_name'] ?? null) ? $claims['given_name'] : '',
            is_string($claims['family_name'] ?? null) ? $claims['family_name'] : '',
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

    /**
     * Google only hosts Gmail addresses and those of a Workspace domain. Any other address was confirmed once,
     * when the account was made, and may belong to someone else by now.
     *
     * @see https://developers.google.com/identity/sign-in/web/backend-auth
     *
     * @param array<array-key, mixed> $claims
     */
    private static function isAuthoritative(array $claims): bool
    {
        return (is_string($claims['email'] ?? null) && str_ends_with(strtolower($claims['email']), '@gmail.com'))
            || (is_string($claims['hd'] ?? null) && $claims['hd'] !== '');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function claims(#[SensitiveParameter] mixed $token): array
    {
        $parts = is_string($token) ? explode('.', $token) : [];

        if (count($parts) !== 3) {
            return [];
        }

        try {
            $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), strict: true), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($claims) ? $claims : [];
    }
}
