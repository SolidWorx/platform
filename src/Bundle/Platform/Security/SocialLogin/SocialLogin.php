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
use SolidWorx\Platform\PlatformBundle\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use function array_filter;
use function array_values;
use function base64_encode;
use function bin2hex;
use function hash;
use function hash_equals;
use function is_array;
use function is_int;
use function is_string;
use function iterator_to_array;
use function random_bytes;
use function rtrim;
use function strtr;

/**
 * Sends people to a provider and checks that the answer belongs to the question this browser asked.
 */
final readonly class SocialLogin
{
    public const string CALLBACK_ROUTE = '_solidworx_platform_social_login_callback';

    public const string CALLBACK_PATH = '/social-login/{provider}/callback';

    private const string SESSION_KEY = '_solidworx_platform_social_login';

    private const int LIFETIME = 600;

    /**
     * @param iterable<IdentityProvider> $providers
     */
    public function __construct(
        #[AutowireIterator(tag: IdentityProvider::TAG)]
        private iterable $providers,
        private UrlGeneratorInterface $urlGenerator,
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

    /**
     * @return string the address at the provider to go to
     */
    public function start(Request $request, IdentityProvider $provider, Purpose $purpose): string
    {
        $attempt = [
            'provider' => $provider->getName(),
            'purpose' => $purpose->value,
            'state' => bin2hex(random_bytes(32)),
            'nonce' => bin2hex(random_bytes(32)),
            'verifier' => bin2hex(random_bytes(32)),
            'expires' => CarbonImmutable::now()->getTimestamp() + self::LIFETIME,
        ];
        $request->getSession()->set(self::SESSION_KEY, $attempt);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $attempt['verifier'], binary: true)), '+/', '-_'), '=');

        return $provider->getAuthorizationUrl($this->redirectUri($provider), $attempt['state'], $attempt['nonce'], $challenge);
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

        if (
            ! is_array($attempt)
            || ($attempt['provider'] ?? null) !== $provider->getName()
            || ! is_int($attempt['expires'] ?? null)
            || $attempt['expires'] < CarbonImmutable::now()->getTimestamp()
            || ! is_string($attempt['state'] ?? null)
            || ! is_string($attempt['nonce'] ?? null)
            || ! is_string($attempt['verifier'] ?? null)
            || ! hash_equals($attempt['state'], $request->query->getString('state'))
        ) {
            throw new SocialLoginException('expired');
        }

        $code = $request->query->getString('code');

        if ($code === '') {
            throw new SocialLoginException('cancelled');
        }

        return $provider->fetchIdentity($code, $this->redirectUri($provider), $attempt['nonce'], $attempt['verifier']);
    }

    private function redirectUri(IdentityProvider $provider): string
    {
        // The host of the request is fine here: the provider refuses an address that is not registered.
        return $this->urlGenerator->generate(self::CALLBACK_ROUTE, [
            'provider' => $provider->getName(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
