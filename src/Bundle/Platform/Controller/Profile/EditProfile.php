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
use SolidWorx\Platform\PlatformBundle\Exception\UntrustedLinkHostException;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailChanger;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Edits the signed-in user's own details.
 *
 * The form is bound to {@see self::currentUser()} and nothing else, so the only account this
 * action can ever write to is the one behind the session. The form type is whatever
 * `platform.profile.form_type` names — {@see ProfileType} unless an application replaced it —
 * which is also the boundary that decides which columns are writable: a field the form does not
 * declare cannot be set, no matter what the request body contains.
 *
 * The platform's own form has no email address: {@see ChangeEmail} changes that. For a form type of an
 * application that does have it, this page needs a recent sign-in, and the new address still has to be
 * confirmed before it is used.
 */
#[Route(path: self::PATH, name: self::ROUTE_NAME, methods: ['GET', 'POST'])]
#[IsGranted(attribute: 'IS_AUTHENTICATED_FULLY')]
#[WithoutTenant(onlyWithRoutePrefix: true)]
final class EditProfile extends BaseController
{
    /**
     * The path of the edit-profile page.
     */
    public const string PATH = '/profile/edit';

    /**
     * The route name of the edit-profile page.
     */
    public const string ROUTE_NAME = 'solidworx_platform_profile_edit';

    /**
     * @param class-string<FormTypeInterface<mixed>> $formType The class configured under `platform.profile.form_type`
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform.profile.templates.edit')]
        private readonly string $template,
        #[Autowire(param: 'solidworx_platform.profile.form_type')]
        private readonly string $formType,
        private readonly EmailChanger $emailChanger,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->currentUser();

        $originalEmail = (string) $user->getEmail();
        $wasVerified = $user->isVerified();

        $form = $this->createForm($this->formType, $user);

        if ($form->has('email')) {
            $this->denyAccessUnlessGranted('IS_AUTHENTICATED_VERY_RECENTLY');
        }

        $form->handleRequest($request);
        // A rejected submission is not a successful GET; 422 keeps Turbo and friends from
        // treating the re-rendered form as a new page.
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ($form->isSubmitted() && $form->isValid()) {
            $response = new RedirectResponse($this->generateUrl(ShowProfile::ROUTE_NAME));
            $email = (string) $user->getEmail();

            if (! $user instanceof User || $email === $originalEmail) {
                $this->entityManager->flush();

                return $response->withFlash(Flash::Success, $this->trans('profile.flash.updated'));
            }

            // The form wrote the address onto the user. It only becomes theirs once it is confirmed.
            $user->setEmail($originalEmail);
            $user->setVerified($wasVerified);

            try {
                if ($this->emailChanger->change($user, $email)) {
                    return $response->withFlash(Flash::Info, $this->trans($user->getPendingEmail() === null ? 'profile.flash.updated' : 'profile.flash.updated_verification_sent'));
                }

                $form->get('email')->addError(new FormError($this->translator->trans('solidworx_platform.email.taken', domain: 'validators')));
            } catch (RateLimitExceededException) {
                $form->get('email')->addError(new FormError($this->trans('change_email.too_many')));
                $status = Response::HTTP_TOO_MANY_REQUESTS;
            } catch (TransportExceptionInterface | UntrustedLinkHostException) {
                return $response->withFlash(Flash::Warning, $this->trans('profile.flash.updated_verification_failed'));
            }
        }

        if ($form->isSubmitted()) {
            // The form has written the rejected values onto the signed-in user. Left there, a new email address
            // ends up in the session, no longer matches the database, and signs the user out.
            $this->entityManager->refresh($user);
        }

        return $this->render(
            $this->template,
            [
                'form' => $form,
                'user' => $user,
            ],
            new Response(status: $status),
        );
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
    }
}
