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

namespace SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Controller\BaseController;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\TenantRedirector;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Exception\MemberException;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\InvitationRegistrationType;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitedUserFactory;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webmozart\Assert\Assert;
use function is_string;
use function mb_strtolower;

/**
 * The page an invitation link opens, signed in or not:
 *
 * - signed in as the invited address: a button to join;
 * - signed in as someone else: told so, with the way to sign out;
 * - signed out, and the address has an account: sent to sign in, then back here;
 * - signed out, and it has none: a minimal sign-up (name and password) that joins as it creates the account.
 *
 * Being signed in is never enough. The invitation names an address, and only that address's owner can
 * accept it. A link that is expired, revoked, used or not valid says so and does nothing else.
 */
#[AsTaggedItem(index: 'controller.service_arguments')]
#[WithoutTenant]
final class AcceptInvitation extends BaseController
{
    use TargetPathTrait;

    public const string PATH_PREFIX = '/invitation/';

    public const string ROUTE_NAME = 'solidworx_platform_invitation_accept';

    private const string CSRF_TOKEN_ID = 'solidworx_platform_invitation_accept';

    public function __construct(
        private readonly InvitationManager $invitations,
        private readonly InvitedUserFactory $userFactory,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly Security $security,
        private readonly TenantSessionStorage $sessionStorage,
        private readonly TenantRedirector $redirector,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'solidworx_platform_ui.template.tenant_invitation')]
        private readonly string $template,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.invitations.firewall')]
        private readonly string $firewall,
    ) {
    }

    #[Route(path: self::PATH_PREFIX . '{token}', name: self::ROUTE_NAME, requirements: [
        'token' => '[A-Za-z0-9_.-]+',
    ], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $token): Response
    {
        try {
            $invitation = $this->invitations->find($token);
        } catch (MemberException $memberException) {
            return $this->page('error', [
                'message' => $this->translator->trans($memberException->getTranslationKey(), domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            ], Response::HTTP_GONE);
        }

        $user = $this->getUser();

        if ($user instanceof UserInterface) {
            // The page is public, so a login still waiting for its second factor gets here too.
            // Refusing it sends them to the two-factor page.
            if (! $this->security->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
                throw $this->createAccessDeniedException();
            }

            return $this->signedIn($request, $invitation, $user);
        }

        $invited = $this->invitations->findInvitedUser($invitation);

        if ($invited instanceof UserInterface) {
            // Back to this page once signed in.
            $this->saveTargetPath($request->getSession(), $this->firewall, $request->getUri());

            return $this->page('sign_in', [
                'invitation' => $invitation,
                'login_route' => '_login_' . $this->firewall,
            ]);
        }

        return $this->signUp($request, $invitation);
    }

    private function signedIn(Request $request, Invitation $invitation, UserInterface $user): Response
    {
        if (mb_strtolower((string) $user->getEmail()) !== $invitation->getEmail()) {
            return $this->page('wrong_email', [
                'invitation' => $invitation,
                'user' => $user,
            ], Response::HTTP_FORBIDDEN);
        }

        if (! $request->isMethod(Request::METHOD_POST)) {
            return $this->page('confirm', [
                'invitation' => $invitation,
                'csrf_token_id' => self::CSRF_TOKEN_ID,
            ]);
        }

        $submitted = $request->request->get('_token');

        if (! is_string($submitted) || ! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $submitted)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->invitations->accept($invitation, $user);
        } catch (MemberException $memberException) {
            return $this->page('error', [
                'message' => $this->translator->trans($memberException->getTranslationKey(), domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            ], Response::HTTP_FORBIDDEN);
        }

        return $this->joined($invitation);
    }

    private function signUp(Request $request, Invitation $invitation): Response
    {
        $form = $this->createForm(InvitationRegistrationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = $form->get(InvitationRegistrationType::PASSWORD)->getData();
            $firstName = $form->get(InvitationRegistrationType::FIRST_NAME)->getData();
            $lastName = $form->get(InvitationRegistrationType::LAST_NAME)->getData();
            Assert::stringNotEmpty($password);
            Assert::stringNotEmpty($firstName);
            Assert::stringNotEmpty($lastName);

            // Hashed against a stand-in first: the hasher needs a user, and the real one has no
            // password yet.
            $user = $this->userFactory->create($invitation->getEmail(), $firstName, $lastName, '');
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));

            $this->entityManager->persist($user);

            try {
                $this->invitations->accept($invitation, $user, newUser: true);
            } catch (MemberException $memberException) {
                return $this->page('error', [
                    'message' => $this->translator->trans($memberException->getTranslationKey(), domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                ], Response::HTTP_FORBIDDEN);
            }

            $this->security->login($user, 'form_login', $this->firewall);

            return $this->joined($invitation);
        }

        return $this->page('sign_up', [
            'invitation' => $invitation,
            'form' => $form,
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    private function joined(Invitation $invitation): RedirectResponse
    {
        // Lands in the workspace just joined rather than wherever the session was last.
        $this->sessionStorage->setTenantId($invitation->getTenant()->getId());

        return new RedirectResponse($this->redirector->defaultPath($invitation->getTenant()->getId()))
            ->withFlash(Flash::Success, $this->translator->trans('invitation.flash.joined', [
                '%tenant%' => $invitation->getTenant()->getName(),
            ], SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $state, array $context, int $status = Response::HTTP_OK): Response
    {
        $response = $this->render($this->template, [
            'state' => $state,
            ...$context,
        ], new Response(status: $status));

        // The token is in the URL: keep it out of the Referer header of any link on the page.
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
