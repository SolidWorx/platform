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

use Override;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Signs someone in who comes back from a provider.
 *
 * An authenticator like any other, so the second step, disabled accounts, the new session id and the page the
 * user asked for first all work as they do for the login form.
 */
final class SocialLoginAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly SocialLogin $socialLogin,
        private readonly AccountLinker $accountLinker,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        // Those of the login form, set by AuthenticationCompilerPass.
        private readonly ?AuthenticationSuccessHandlerInterface $successHandler = null,
        private readonly ?AuthenticationFailureHandlerInterface $failureHandler = null,
    ) {
    }

    #[Override]
    public function supports(Request $request): bool
    {
        return $request->attributes->get('_route') === SocialLogin::CALLBACK_ROUTE && $this->socialLogin->purpose($request) === Purpose::Login;
    }

    #[Override]
    public function authenticate(Request $request): SelfValidatingPassport
    {
        try {
            $provider = $this->socialLogin->get($request->attributes->getString('provider')) ?? throw new SocialLoginException('failed');
            $user = $this->accountLinker->resolve($provider, $this->socialLogin->finish($request, $provider));
        } catch (SocialLoginException $exception) {
            $this->logger->info('Signing in with a provider failed.', [
                'reason' => $exception->reason,
                'exception' => $exception->getPrevious(),
            ]);

            throw new CustomUserMessageAuthenticationException($this->translator->trans('social_login.error.' . $exception->reason, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN), previous: $exception);
        }

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn (): User => $user));
    }

    #[Override]
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return $this->successHandler?->onAuthenticationSuccess($request, $token);
    }

    #[Override]
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return $this->failureHandler?->onAuthenticationFailure($request, $exception);
    }
}
