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

namespace SolidWorx\Platform\PlatformBundle\Security\RecentLogin;

use Carbon\CarbonImmutable;
use SolidWorx\Platform\PlatformBundle\Exception\RecentLoginRequiredException;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use function is_array;
use function is_int;

/**
 * Knows when the user last proved who they are in this session.
 *
 * Coming back with a remember-me cookie proves nothing, so that does not count.
 */
final readonly class RecentLogin
{
    private const string SESSION_KEY = '_solidworx_platform_recent_login';

    public function __construct(
        private RequestStack $requestStack,
        private Security $security,
        #[Autowire(param: 'solidworx_platform.security.recent_login.lifetime')]
        private int $lifetime,
    ) {
    }

    public function isRecent(): bool
    {
        $user = $this->security->getUser();
        $request = $this->requestStack->getMainRequest();

        if (! $user instanceof UserInterface || ! $request instanceof Request || ! $request->hasSession()) {
            return false;
        }

        $login = $request->getSession()->get(self::SESSION_KEY);

        // The id, so that one user's sign-in never counts for the next one in the same browser.
        return is_array($login)
            && ($login['user'] ?? null) === $user->getId()->toRfc4122()
            && is_int($login['at'] ?? null)
            && CarbonImmutable::now()->getTimestamp() - $login['at'] < $this->lifetime;
    }

    /**
     * @throws RecentLoginRequiredException
     */
    public function require(): void
    {
        if (! $this->isRecent()) {
            throw new RecentLoginRequiredException();
        }
    }

    public function confirm(Request $request, UserInterface $user): void
    {
        $request->getSession()->set(self::SESSION_KEY, [
            'user' => $user->getId()->toRfc4122(),
            'at' => CarbonImmutable::now()->getTimestamp(),
        ]);
    }
}
