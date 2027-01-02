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

use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2PKCEClient;
use KnpU\OAuth2ClientBundle\Exception\InvalidStateException;
use KnpU\OAuth2ClientBundle\Exception\MissingAuthorizationCodeException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use UnexpectedValueException;
use function array_filter;
use function array_find;
use function array_values;
use function is_array;
use function is_string;
use function iterator_to_array;

/**
 * Sends people to a provider and reads the answer. KnpUOAuth2ClientBundle talks to the provider; this class
 * remembers in the session which one a browser went to, and why.
 */
final readonly class SocialLogin
{
    public const string CALLBACK_ROUTE = '_solidworx_platform_social_login_callback';

    public const string CALLBACK_PATH = '/social-login/{provider}/callback';

    private const string SESSION_KEY = '_solidworx_platform_social_login';

    /**
     * @param iterable<IdentityProvider> $providers
     */
    public function __construct(
        #[AutowireIterator(tag: IdentityProvider::TAG)]
        private iterable $providers,
        private ClientRegistry $clients,
    ) {
    }

    /**
     * @return list<IdentityProvider>
     */
    public function providers(): array
    {
        return iterator_to_array($this->providers, preserve_keys: false);
    }

    /**
     * @return list<IdentityProvider> the ones the user connected
     */
    public function connectedTo(User $user): array
    {
        return array_values(array_filter($this->providers(), static fn (IdentityProvider $provider): bool => $provider->getUserId($user) !== null));
    }

    public function get(string $name): ?IdentityProvider
    {
        return array_find($this->providers(), static fn (IdentityProvider $provider): bool => $provider->getName() === $name);
    }

    public function start(Request $request, IdentityProvider $provider, Purpose $purpose): RedirectResponse
    {
        $request->getSession()->set(self::SESSION_KEY, [
            'provider' => $provider->getName(),
            'purpose' => $purpose->value,
        ]);

        // Somebody with several accounts can choose one. A provider that does not know the option ignores it.
        return $this->client($request, $provider)->redirect(options: [
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Why this browser went to the provider, or null when it did not.
     */
    public function purpose(Request $request): ?Purpose
    {
        $attempt = $request->hasSession() ? $request->getSession()->get(self::SESSION_KEY) : null;

        return is_array($attempt) && is_string($attempt['purpose'] ?? null) ? Purpose::tryFrom($attempt['purpose']) : null;
    }

    /**
     * @throws SocialLoginException
     */
    public function finish(Request $request, IdentityProvider $provider): Identity
    {
        // Removed whatever happens, so that an answer is only ever used once.
        $attempt = $request->getSession()->remove(self::SESSION_KEY);

        if (! is_array($attempt) || ($attempt['provider'] ?? null) !== $provider->getName()) {
            throw new SocialLoginException('expired');
        }

        try {
            return $provider->getIdentity($this->client($request, $provider)->fetchUser());
        } catch (InvalidStateException $exception) {
            throw new SocialLoginException('expired', $exception);
        } catch (MissingAuthorizationCodeException $exception) {
            throw new SocialLoginException('cancelled', $exception);
        } catch (IdentityProviderException | GuzzleException | UnexpectedValueException | InvalidArgumentException $exception) {
            throw new SocialLoginException('failed', $exception);
        }
    }

    /**
     * The client of the bundle with PKCE, which the bundle itself only uses for a few providers.
     */
    private function client(Request $request, IdentityProvider $provider): OAuth2PKCEClient
    {
        return new OAuth2PKCEClient($this->clients->getClient($provider->getName())->getOAuth2Provider(), new RequestStack([$request]));
    }
}
