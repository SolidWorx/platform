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

use EmailChecker\Constraints\NotThrowawayEmailValidator;
use EmailChecker\EmailChecker;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\PreferencesType;
use SolidWorx\Platform\PlatformBundle\Preferences\PlatformPreferences;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceProviderInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferencesRegistry;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceType;
use SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormExtensionInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use function array_column;
use function array_keys;

#[CoversClass(PreferencesType::class)]
#[AllowMockObjectsWithoutExpectations]
final class PreferencesTypeTest extends TypeTestCase
{
    public function testAnApplicationRegisteredPreferenceBecomesAFieldOnThePage(): void
    {
        $form = $this->factory->create(PreferencesType::class, new ClockTestUser());

        $preferences = $form->get('preferences');

        self::assertTrue($preferences->has('digest'));
        self::assertInstanceOf(CheckboxType::class, $preferences->get('digest')->getConfig()->getType()->getInnerType());
        self::assertSame('Send me a weekly digest', $preferences->get('digest')->getConfig()->getOption('label'));
        self::assertInstanceOf(ChoiceType::class, $preferences->get('landing_page')->getConfig()->getType()->getInnerType());
        // The platform's own preference sits on the same page, before the application's.
        self::assertSame([PlatformPreferences::TIME_FORMAT, PlatformPreferences::WEEK_START, 'digest', 'landing_page', 'nickname'], array_keys($preferences->all()));
    }

    public function testTheWeekStartIsAnOptionalChoiceOfMondaySundayAndSaturday(): void
    {
        $user = new ClockTestUser();
        $form = $this->factory->create(PreferencesType::class, $user);
        $field = $form->get('preferences')->get(PlatformPreferences::WEEK_START);

        self::assertInstanceOf(ChoiceType::class, $field->getConfig()->getType()->getInnerType());
        self::assertFalse($field->getConfig()->getOption('required'));
        self::assertNull($field->getData(), 'Nothing is selected until the user chooses, so the tenant or app default applies.');

        $form->submit([
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '24',
                PlatformPreferences::WEEK_START => 'saturday',
                'nickname' => 'Jo',
            ],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame('saturday', $user->getPreferences()[PlatformPreferences::WEEK_START]);

        $form = $this->factory->create(PreferencesType::class, $user);
        self::assertSame('saturday', $form->get('preferences')->get(PlatformPreferences::WEEK_START)->getData());

        $form->submit([
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '24',
                PlatformPreferences::WEEK_START => '',
                'nickname' => 'Jo',
            ],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertArrayNotHasKey(PlatformPreferences::WEEK_START, $user->getPreferences());
    }

    #[DataProvider('weekStarts')]
    public function testEachSupportedWeekStartIsAccepted(string $value): void
    {
        $user = new ClockTestUser();
        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '24',
                PlatformPreferences::WEEK_START => $value,
            ],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame($value, $user->getPreferences()[PlatformPreferences::WEEK_START]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function weekStarts(): iterable
    {
        yield 'monday' => ['monday'];
        yield 'sunday' => ['sunday'];
        yield 'saturday' => ['saturday'];
    }

    public function testAWeekStartOutsideTheSupportedDaysIsRejected(): void
    {
        $user = new ClockTestUser();
        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '24',
                PlatformPreferences::WEEK_START => 'friday',
            ],
        ]);

        self::assertFalse($form->isValid());
        self::assertSame([], $user->getPreferences());
    }

    public function testTheFormStartsFromTheUsersStoredValuesAndDefaults(): void
    {
        $user = new ClockTestUser()->setTimezone('Europe/Amsterdam')->setPreferences([
            'landing_page' => 'reports',
        ]);

        $form = $this->factory->create(PreferencesType::class, $user);

        self::assertSame('Europe/Amsterdam', $form->get('timezone')->getData());
        self::assertSame('reports', $form->get('preferences')->get('landing_page')->getData());
        self::assertTrue($form->get('preferences')->get('digest')->getData());
        self::assertSame('24', $form->get('preferences')->get(PlatformPreferences::TIME_FORMAT)->getData());
    }

    public function testSubmittingWritesTheTimezoneLocaleAndPreferencesToTheUser(): void
    {
        $user = new ClockTestUser();

        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'timezone' => 'Africa/Johannesburg',
            'locale' => 'nl',
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '12',
                'landing_page' => 'reports',
                // The unchecked "digest" box is not submitted, which means false.
            ],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame('Africa/Johannesburg', $user->getTimezone());
        self::assertSame('nl', $user->getLocale());
        self::assertEquals([
            PlatformPreferences::TIME_FORMAT => '12',
            'landing_page' => 'reports',
            'digest' => false,
        ], $user->getPreferences());
    }

    public function testClearingTheTimezoneAndLocaleRestoresTheDefaults(): void
    {
        $user = new ClockTestUser()->setTimezone('Asia/Tokyo')->setLocale('fr');

        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'timezone' => '',
            'locale' => '',
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '24',
                'landing_page' => 'dashboard',
                'digest' => '1',
            ],
        ]);

        self::assertTrue($form->isValid());
        self::assertNull($user->getTimezone());
        self::assertNull($user->getLocale());
    }

    public function testAnUnknownTimezoneIsRejectedAndNothingIsWritten(): void
    {
        $user = new ClockTestUser();

        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'timezone' => 'Mars/Olympus_Mons',
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '12',
                'landing_page' => 'reports',
            ],
        ]);

        self::assertFalse($form->isValid());
        self::assertSame([], $user->getPreferences());
    }

    public function testAChoiceOutsideTheRegisteredOnesIsRejected(): void
    {
        $user = new ClockTestUser();

        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '12',
                'landing_page' => 'nowhere',
            ],
        ]);

        self::assertFalse($form->isValid());
        self::assertSame([], $user->getPreferences());
    }

    public function testAnIncompleteProfileDoesNotBlockSavingPreferences(): void
    {
        // A user without a first and last name, which the profile page requires.
        $user = new ClockTestUser();

        $form = $this->factory->create(PreferencesType::class, $user);
        $form->submit([
            'timezone' => 'Africa/Johannesburg',
            'preferences' => [
                PlatformPreferences::TIME_FORMAT => '12',
                'landing_page' => 'reports',
                'nickname' => 'Jo',
            ],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame('Africa/Johannesburg', $user->getTimezone());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidSubmissions')]
    public function testThePagesOwnFieldsAreStillValidated(array $data, string $field): void
    {
        $form = $this->factory->create(PreferencesType::class, new ClockTestUser());
        $form->submit($data);

        self::assertFalse($form->isValid());

        $error = $form->getErrors(true)->current();

        self::assertInstanceOf(FormError::class, $error);
        self::assertSame($field, $error->getOrigin()?->getName());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSubmissions(): iterable
    {
        $preferences = [
            PlatformPreferences::TIME_FORMAT => '24',
            'landing_page' => 'dashboard',
            'nickname' => 'Jo',
        ];

        yield 'unknown timezone' => [[
            'timezone' => 'Mars/Olympus_Mons',
            'preferences' => $preferences,
        ], 'timezone'];

        yield 'constraint on a registered preference' => [[
            'preferences' => [
                ...$preferences,
                'nickname' => 'Much too long',
            ],
        ], 'nickname'];
    }

    public function testOnlyEnabledLocalesAreOffered(): void
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(self::validatorExtension())
            ->addExtension(new PreloadedExtension([$this->type(['en', 'fr'])], []))
            ->getFormFactory();

        $view = $factory->create(PreferencesType::class, new ClockTestUser())->createView();

        $choices = $view['locale']->vars['choices'];

        self::assertIsArray($choices);
        self::assertSame(['en', 'fr'], array_column($choices, 'value'));
    }

    /**
     * @return list<FormExtensionInterface>
     */
    #[Override]
    protected function getExtensions(): array
    {
        return [self::validatorExtension(), new PreloadedExtension([$this->type()], [])];
    }

    private static function validatorExtension(): ValidatorExtension
    {
        return new ValidatorExtension(
            Validation::createValidatorBuilder()
                ->enableAttributeMapping()
                ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                    NotThrowawayEmailValidator::class => new NotThrowawayEmailValidator(new EmailChecker()),
                ]))
                ->getValidator(),
        );
    }

    /**
     * @param list<string> $enabledLocales
     */
    private function type(array $enabledLocales = []): PreferencesType
    {
        $registry = new PreferencesRegistry([
            new PlatformPreferences('24'),
            new readonly class() implements PreferenceProviderInterface {
                public function getPreferences(): iterable
                {
                    yield PreferenceDefinition::bool('digest', 'Send me a weekly digest', true);
                    yield PreferenceDefinition::choice('landing_page', 'Opens on', [
                        'Dashboard' => 'dashboard',
                        'Reports' => 'reports',
                    ], 'dashboard');
                    yield new PreferenceDefinition('nickname', PreferenceType::String, 'Nickname', formOptions: [
                        'constraints' => [new Length(max: 5)],
                    ]);
                }
            },
        ]);

        return new PreferencesType($registry, new UserPreferences($registry), ClockTestUser::class, $enabledLocales);
    }
}
