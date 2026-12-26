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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Form\Type\Profile;

use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Form\ConstraintsOptionExtension;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ProfileUser;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Validator\Constraints\UserPasswordValidator;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use function array_keys;
use function iterator_to_array;

#[CoversClass(ProfileType::class)]
#[AllowMockObjectsWithoutExpectations]
final class ProfileTypeTest extends TypeTestCase
{
    public function testItExposesTheFieldsEveryPlatformUserHas(): void
    {
        $form = $this->factory->create(ProfileType::class, new ProfileUser());

        self::assertSame(
            ['firstName', 'lastName', 'email', ProfileType::CURRENT_PASSWORD, 'mobile'],
            array_keys(iterator_to_array($form)),
        );
    }

    public function testItWritesTheSubmittedDetailsOntoTheUser(): void
    {
        $user = new ProfileUser();
        $user->setEmail('old@example.com');

        $form = $this->factory->create(ProfileType::class, $user);

        $form->submit([
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => 'ada@example.com',
            'mobile' => '+27 82 000 0000',
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertSame('Ada', $user->getFirstName());
        self::assertSame('Lovelace', $user->getLastName());
        self::assertSame('ada@example.com', $user->getEmail());
        self::assertSame('+27 82 000 0000', $user->getMobile());
    }

    /**
     * The mobile number is optional, so clearing the field has to be allowed to reach the setter.
     */
    public function testTheMobileNumberCanBeCleared(): void
    {
        $user = new ProfileUser();
        $user->setEmail('ada@example.com');
        $user->setMobile('+27 82 000 0000');

        $form = $this->factory->create(ProfileType::class, $user);

        $form->submit([
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => 'ada@example.com',
            'mobile' => '',
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertNull($user->getMobile());
    }

    /**
     * The form is the boundary that decides which columns a user can write to. Roles, the enabled
     * flag and the password hash are not fields, so a crafted request cannot set them.
     */
    public function testItRefusesToWriteFieldsItDoesNotDeclare(): void
    {
        $user = new ProfileUser();
        $user->setEmail('ada@example.com');
        $user->setPassword('hashed');

        $form = $this->factory->create(ProfileType::class, $user);

        $form->submit([
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => 'ada@example.com',
            'mobile' => '',
            'roles' => ['ROLE_ADMIN'],
            'enabled' => '1',
            'password' => 'chosen-by-the-attacker',
        ]);

        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertFalse($user->isEnabled());
        self::assertSame('hashed', $user->getPassword());
    }

    public function testItIsBoundToTheConfiguredUserClass(): void
    {
        $form = $this->factory->create(ProfileType::class, new ProfileUser());

        self::assertSame(ProfileUser::class, $form->getConfig()->getOption('data_class'));
    }

    /**
     * Taking somebody else's address would take their sign-in identifier with it, so the
     * uniqueness check is part of the form rather than left to the database index.
     */
    public function testItRejectsAnEmailAddressAnotherAccountAlreadyUses(): void
    {
        $form = $this->factory->create(ProfileType::class, new ProfileUser());

        $constraints = $form->getConfig()->getOption('constraints');

        self::assertIsArray($constraints);
        self::assertCount(1, $constraints);

        $constraint = $constraints[0];

        self::assertInstanceOf(UniqueEntity::class, $constraint);
        self::assertSame(['email'], $constraint->fields);
        self::assertSame(ProfileUser::class, $constraint->entityClass);
        self::assertSame('email', $constraint->errorPath);
    }

    /**
     * @return iterable<string, array{string, string|null, bool}>
     */
    public static function emailChanges(): iterable
    {
        yield 'same address, no password' => ['ada@example.com', null, true];
        yield 'new address, no password' => ['new@example.com', null, false];
        yield 'new address, wrong password' => ['new@example.com', 'wrong', false];
        yield 'new address, right password' => ['new@example.com', 'secret', true];
    }

    /**
     * Password resets go to the email address, so a session alone must not be enough to change it.
     */
    #[DataProvider('emailChanges')]
    public function testChangingTheEmailAddressNeedsTheCurrentPassword(string $email, ?string $password, bool $valid): void
    {
        $user = new ProfileUser();
        $user->setEmail('ada@example.com');
        $user->setPassword('secret');

        $form = $this->validatingFactory($user)->create(ProfileType::class, $user);

        $form->submit([
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => $email,
            ProfileType::CURRENT_PASSWORD => $password,
            'mobile' => '',
        ]);

        self::assertSame($valid, $form->isValid());
        self::assertCount($valid ? 0 : 1, $form->get(ProfileType::CURRENT_PASSWORD)->getErrors());
    }

    private function validatingFactory(ProfileUser $user): FormFactoryInterface
    {
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                'security.validator.user_password' => new UserPasswordValidator($tokenStorage, new PasswordHasherFactory([
                    ProfileUser::class => [
                        'algorithm' => 'plaintext',
                    ],
                ])),
                // Needs a database, and is covered above.
                'doctrine.orm.validator.unique' => self::createStub(ConstraintValidatorInterface::class),
            ]))
            ->getValidator();

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension($validator))
            ->addType(new ProfileType(ProfileUser::class))
            ->getFormFactory();
    }

    /**
     * @return list<PreloadedExtension>
     */
    #[Override]
    protected function getExtensions(): array
    {
        return [
            new PreloadedExtension(
                [new ProfileType(ProfileUser::class)],
                [
                    FormType::class => [new ConstraintsOptionExtension()],
                ],
            ),
        ];
    }
}
