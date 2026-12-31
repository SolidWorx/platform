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
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\PreferencesType;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The profile "Preferences" page: timezone, language and the preferences applications register.
 *
 * Like every profile page it is bound to the signed-in user only. It exists when
 * `platform.preferences.enabled` is on; a user class that does not implement
 * {@see UserPreferencesAwareInterface} gets a 404, as it has nowhere to store the values.
 */
#[Route(path: self::PATH, name: self::ROUTE_NAME, methods: ['GET', 'POST'])]
#[IsGranted(attribute: 'IS_AUTHENTICATED_FULLY')]
#[WithoutTenant(onlyWithRoutePrefix: true)]
final class EditPreferences extends BaseController
{
    public const string PATH = '/profile/preferences';

    public const string ROUTE_NAME = 'solidworx_platform_profile_preferences';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform.preferences.templates.edit')]
        private readonly string $template,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->currentUser();

        if (! $user instanceof UserPreferencesAwareInterface) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(PreferencesType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return new RedirectResponse($this->generateUrl(self::ROUTE_NAME))
                ->withFlash(Flash::Success, $this->translator->trans('preferences.flash.saved', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
        }

        return $this->render(
            $this->template,
            [
                'form' => $form,
                'user' => $user,
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
