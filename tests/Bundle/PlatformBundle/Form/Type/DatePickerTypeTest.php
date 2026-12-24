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
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\CalendarNames;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateTransformer;
use SolidWorx\Platform\PlatformBundle\Form\Type\DatePickerType;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\DatePickerContextFactory;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Validation;

#[CoversClass(DatePickerType::class)]
#[CoversClass(DatePickerContext::class)]
#[CoversClass(DateTransformer::class)]
#[CoversClass(CalendarNames::class)]
final class DatePickerTypeTest extends TestCase
{
    public function testTextTypedInUsEnglishIsMidnightInTheUsersTimezone(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York'))->create(DatePickerType::class);
        $form->submit('3/9/2026');

        $this->assertTrue($form->isSynchronized());
        $date = $form->getData();
        $this->assertInstanceOf(DateTimeImmutable::class, $date);
        $this->assertSame('2026-03-09 00:00:00 America/New_York', $date->format('Y-m-d H:i:s e'));
        $this->assertSame('2026-03-09T04:00:00+00:00', $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM));
    }

    public function testTextTypedInGermanIsReadDayFirst(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('de', 'Europe/Berlin'))->create(DatePickerType::class);
        $form->submit('9.3.2026');

        $date = $form->getData();
        $this->assertInstanceOf(DateTimeImmutable::class, $date);
        $this->assertSame('2026-03-08T23:00:00+00:00', $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM));
    }

    public function testAStoredInstantIsShownInTheUsersLocaleAndTimezone(): void
    {
        $stored = CarbonImmutable::parse('2026-03-10 02:00:00 UTC');

        $english = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York'))->create(DatePickerType::class, $stored)->createView();
        $german = $this->factory(DatePickerContextFactory::create('de', 'Europe/Berlin'))->create(DatePickerType::class, $stored)->createView();

        $this->assertSame('3/9/2026', $english->vars['value']);
        $this->assertSame('10.3.2026', $german->vars['value']);
    }

    public function testTextThatIsNotADateIsATranslatedFormError(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DatePickerType::class);
        $form->submit('31/31/2026');

        $this->assertFalse($form->isSynchronized());
        $this->assertFalse($form->isValid());
        $error = $form->getErrors()[0];
        $this->assertInstanceOf(FormError::class, $error);
        $this->assertSame('solidworx_platform.date_picker.invalid_date', $error->getMessageTemplate());
    }

    public function testTheViewCarriesWhatTheCalendarNeeds(): void
    {
        // 03:00 UTC on the 11th is still the 10th in New York.
        $context = DatePickerContextFactory::create('en_US', 'America/New_York', '2026-03-11 03:00:00 UTC', 'sunday');
        $view = $this->factory($context)->create(DatePickerType::class)->createView();
        $values = $view->vars['date_picker'];

        $this->assertIsArray($values);
        $this->assertSame('date', $values['mode']);
        $this->assertSame('M/d/y', $values['datePattern']);
        $this->assertSame('MMMM y', $values['monthYearPattern']);
        $this->assertSame('EEEE, MMMM d, y', $values['dayLabelPattern']);
        $this->assertSame(7, $values['weekStart']);
        $this->assertSame('2026-03-10', $values['today']);
        $this->assertSame(2026, $values['referenceYear']);
        $this->assertIsArray($values['months']);
        $this->assertSame('March', $values['months'][2]);
        $this->assertIsArray($values['weekdays']);
        $this->assertSame([7, 1, 2, 3, 4, 5, 6], array_column($values['weekdays'], 'iso'));
        $this->assertIsArray($values['weekdays'][0]);
        $this->assertSame('Su', $values['weekdays'][0]['short']);
        $this->assertSame(['', ''], [$values['min'], $values['max']]);
        $this->assertIsArray($view->vars['attr']);
        $this->assertSame('12/31/2026', $view->vars['attr']['placeholder']);
        $this->assertIsArray($view->vars['block_prefixes']);
        $this->assertContains('date_picker', $view->vars['block_prefixes']);
    }

    public function testAMondayWeekStartsTheCalendarOnMonday(): void
    {
        $view = $this->factory(DatePickerContextFactory::create('de', 'Europe/Berlin', weekStart: 'monday'))->create(DatePickerType::class)->createView();
        $values = $view->vars['date_picker'];

        $this->assertIsArray($values);
        $this->assertSame(1, $values['weekStart']);
        $this->assertIsArray($values['weekdays']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($values['weekdays'], 'iso'));
        $this->assertSame('d.M.y', $values['datePattern']);
        $this->assertIsArray($values['months']);
        $this->assertSame('März', $values['months'][2]);
    }

    public function testMinAndMaxLimitTheCalendarAndAreCheckedOnTheServer(): void
    {
        $factory = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York', '2026-03-11 15:00:00 UTC'));
        $options = [
            'min' => 'today',
            'max' => CarbonImmutable::parse('2026-04-01 02:00:00 UTC'),
        ];

        $values = $factory->create(DatePickerType::class, data: null, options: $options)->createView()->vars['date_picker'];
        $this->assertIsArray($values);
        $this->assertSame('2026-03-11', $values['min']);
        $this->assertSame('2026-03-31', $values['max']);

        $tooEarly = $factory->create(DatePickerType::class, data: null, options: $options);
        $tooEarly->submit('3/10/2026');
        $this->assertTrue($tooEarly->isSynchronized());
        $this->assertFalse($tooEarly->isValid());

        $inside = $factory->create(DatePickerType::class, data: null, options: $options);
        $inside->submit('3/31/2026');
        $this->assertTrue($inside->isValid());

        $tooLate = $factory->create(DatePickerType::class, data: null, options: $options);
        $tooLate->submit('4/1/2026');
        $this->assertFalse($tooLate->isValid());
    }

    public function testEmptyTextIsNoDate(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DatePickerType::class);
        $form->submit('');

        $this->assertTrue($form->isSynchronized());
        $this->assertNull($form->getData());
    }

    private function factory(DatePickerContext $context): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new DatePickerType($context)], []))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }
}
