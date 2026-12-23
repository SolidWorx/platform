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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Controller\Profile;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditPreferences;
use SolidWorx\Platform\PlatformBundle\Enum\Flash;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\PreferencesType;
use SolidWorx\Platform\PlatformBundle\Response\RedirectResponse;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[CoversClass(EditPreferences::class)]
final class EditPreferencesTest extends TestCase
{
    public function testASavedFormIsFlushedAndRedirectsBackWithAFlash(): void
    {
        $user = new ProfileUser();

        $form = self::createStub(FormInterface::class);
        $form->method('handleRequest')->willReturn($form);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(true);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        // Bound to the signed-in user and nothing else.
        $formFactory->expects($this->once())->method('create')->with(PreferencesType::class, $user)->willReturn($form);

        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn(EditPreferences::PATH);

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $container = new Container();
        $container->set('form.factory', $formFactory);
        $container->set('router', $router);
        $container->set('security.token_storage', $tokenStorage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $controller = new EditPreferences($entityManager, PlatformTranslator::create(), 'preferences.html.twig');
        $controller->setContainer($container);

        $response = $controller(Request::create(EditPreferences::PATH, 'POST'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(Flash::Success, $response->getFlashes()[0]['type']);
        $this->assertSame('Your preferences have been saved.', $response->getFlashes()[0]['message']);
        $this->assertSame(EditPreferences::PATH, $response->getTargetUrl());
    }
}
