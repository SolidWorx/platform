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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Form\Type;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\TimeTransformer;
use SolidWorx\Platform\PlatformBundle\Form\Type\TimePickerType;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\DatePickerContextFactory;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Validator\Validation;

#[CoversClass(TimePickerType::class)]
#[CoversClass(DatePickerContext::class)]
#[CoversClass(TimeTransformer::class)]
final class TimePickerTypeTest extends TestCase
{
    public function testATwelveHourTimeWithoutAReferenceDateStandsOnItsOwn(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York', timeFormat: '12'))->create(TimePickerType::class);
        $form->submit('3:30 pm');

        $this->assertTrue($form->isSynchronized());
        $time = $form->getData();
        $this->assertInstanceOf(DateTimeImmutable::class, $time);
        $this->assertSame('1970-01-01T15:30:00+00:00', $time->format(DATE_ATOM));
        $this->assertSame('3:30 PM', $form->createView()->vars['value']);
    }

    public function testATwentyFourHourTimeOnAReferenceDateIsAUtcInstant(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('de', 'Africa/Johannesburg', timeFormat: '24'))->create(TimePickerType::class, data: null, options: [
            'reference_date' => CarbonImmutable::parse('2026-03-09 12:00:00 UTC'),
        ]);
        $form->submit('09:00');

        $time = $form->getData();
        $this->assertInstanceOf(DateTimeImmutable::class, $time);
        $this->assertSame('2026-03-09T07:00:00+00:00', $time->format(DATE_ATOM));
    }

    public function testAStoredInstantIsShownOnTheUsersClock(): void
    {
        $stored = CarbonImmutable::parse('2026-03-09 19:05:00 UTC');
        $options = [
            'reference_date' => $stored,
        ];

        $english = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York', timeFormat: '12'))->create(TimePickerType::class, $stored, $options)->createView();
        $german = $this->factory(DatePickerContextFactory::create('de', 'Europe/Berlin', timeFormat: '24'))->create(TimePickerType::class, $stored, $options)->createView();

        $this->assertSame('3:05 PM', $english->vars['value']);
        $this->assertSame('20:05', $german->vars['value']);
    }

    public function testTheViewCarriesThePatternAndTheDayPeriods(): void
    {
        $view = $this->factory(DatePickerContextFactory::create('en_US', timeFormat: '12'))->create(TimePickerType::class, data: null, options: [
            'step' => 15,
        ])->createView();
        $values = $view->vars['date_picker'];

        $this->assertSame([
            'mode' => 'time',
            'timePattern' => 'h:mm a',
            'am' => 'AM',
            'pm' => 'PM',
            'step' => 15,
        ], $values);
        $this->assertIsArray($view->vars['attr']);
        $this->assertSame('3:30 PM', $view->vars['attr']['placeholder']);

        $german = $this->factory(DatePickerContextFactory::create('de', timeFormat: '24'))->create(TimePickerType::class)->createView();
        $this->assertIsArray($german->vars['date_picker']);
        $this->assertSame('HH:mm', $german->vars['date_picker']['timePattern']);
    }

    public function testTextThatIsNotATimeIsATranslatedFormError(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(TimePickerType::class);
        $form->submit('25:61');

        $this->assertFalse($form->isSynchronized());
        $error = $form->getErrors()[0];
        $this->assertInstanceOf(FormError::class, $error);
        $this->assertSame('solidworx_platform.date_picker.invalid_time', $error->getMessageTemplate());
    }

    public function testTheStepMustFitInADay(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->factory(DatePickerContextFactory::create())->create(TimePickerType::class, data: null, options: [
            'step' => 0,
        ]);
    }

    private function factory(DatePickerContext $context): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new TimePickerType($context)], []))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }
}
