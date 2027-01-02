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

namespace SolidWorx\Platform\PlatformBundle\Controller\Profile;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webmozart\Assert\Assert;

/**
 * Ends every other session of the user, every remembered sign-in and every trusted device. The browser
 * that asked stays signed in.
 */
#[Route(path: self::PATH, name: self::ROUTE_NAME, methods: ['POST'])]
#[IsGranted(attribute: 'IS_AUTHENTICATED')]
#[WithoutTenant]
final class SignOutEverywhere extends BaseController
{
    public const string PATH = '/profile/sign-out-everywhere';

    public const string ROUTE_NAME = 'solidworx_platform_profile_sign_out_everywhere';

    public const string CSRF_TOKEN_ID = 'solidworx_platform_sign_out_everywhere';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $this->currentUser();
        Assert::isInstanceOf($user, User::class);

        // Checked here rather than with #[IsCsrfTokenValid]: Symfony treats that failure as an
        // authentication error and sends a signed-in user to the login page.
        if (! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash(Flash::Error->value, $this->translator->trans('flash.session_expired', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));

            return $this->redirectToRoute(ShowProfile::ROUTE_NAME);
        }

        $user->endSessions();
        $this->entityManager->flush();

        $this->addFlash(Flash::Success->value, $this->translator->trans('profile.sessions.flash', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));

        return $this->redirectToRoute(ShowProfile::ROUTE_NAME);
    }
}
