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

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\CustomDateRangePreset;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateRangeTransformer;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateTransformer;
use SolidWorx\Platform\PlatformBundle\Form\Type\DateRangePickerType;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\DatePickerContextFactory;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Validation;

#[CoversClass(DateRangePickerType::class)]
#[CoversClass(DatePickerContext::class)]
#[CoversClass(DateRangeTransformer::class)]
#[CoversClass(DateTransformer::class)]
#[CoversClass(DateRange::class)]
final class DateRangePickerTypeTest extends TestCase
{
    public function testTwoTypedDatesBecomeARangeInTheUsersTimezone(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York'))->create(DateRangePickerType::class);
        $form->submit([
            'start' => '3/2/2026',
            'end' => '3/8/2026',
        ]);

        $this->assertTrue($form->isSynchronized());
        $this->assertTrue($form->isValid());
        $range = $form->getData();
        $this->assertInstanceOf(DateRange::class, $range);
        $this->assertSame('America/New_York', $range->getTimezone()->getName());
        $this->assertSame('2026-03-02T05:00:00+00:00', $range->startsAt()->format(DATE_ATOM));
        // The 8th is the day the clocks go forward, so the range ends at 04:00 UTC.
        $this->assertSame('2026-03-09T04:00:00+00:00', $range->endsBefore()->format(DATE_ATOM));
        $this->assertSame(7, $range->days());
    }

    public function testGermanDatesAreReadDayFirst(): void
    {
        $form = $this->factory(DatePickerContextFactory::create('de', 'Europe/London'))->create(DateRangePickerType::class);
        $form->submit([
            'start' => '23.3.2026',
            'end' => '29.3.2026',
        ]);

        $range = $form->getData();
        $this->assertInstanceOf(DateRange::class, $range);
        $this->assertSame('2026-03-23T00:00:00+00:00', $range->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-29T23:00:00+00:00', $range->endsBefore()->format(DATE_ATOM));
    }

    public function testAStoredRangeIsShownInTheUsersLocale(): void
    {
        $range = DateRange::fromDates('2026-03-02', '2026-03-08', new DateTimeZone('America/New_York'));
        $view = $this->factory(DatePickerContextFactory::create('en_US', 'America/New_York'))->create(DateRangePickerType::class, $range)->createView();

        $this->assertSame('3/2/2026', $view['start']->vars['value']);
        $this->assertSame('3/8/2026', $view['end']->vars['value']);
    }

    public function testNoDatesIsNoRange(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DateRangePickerType::class);
        $form->submit([
            'start' => '',
            'end' => '',
        ]);

        $this->assertTrue($form->isSynchronized());
        $this->assertNull($form->getData());
    }

    public function testAnEndBeforeTheStartIsAnErrorOnTheRange(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DateRangePickerType::class);
        $form->submit([
            'start' => '3/9/2026',
            'end' => '3/1/2026',
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(['solidworx_platform.date_picker.invalid_range'], $this->errors($form));
    }

    public function testOneEndAloneIsAnErrorOnTheRange(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DateRangePickerType::class);
        $form->submit([
            'start' => '3/9/2026',
            'end' => '',
        ]);

        $this->assertSame(['solidworx_platform.date_picker.invalid_range'], $this->errors($form));
    }

    public function testAnEndThatIsNotADateIsReportedOnTheRangeOnce(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DateRangePickerType::class);
        $form->submit([
            'start' => '3/9/2026',
            'end' => 'soon',
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(['solidworx_platform.date_picker.invalid_date'], $this->errors($form));
    }

    public function testPresetsAreResolvedInTheUsersTimezoneAndWeek(): void
    {
        // Wednesday 11 March 2026, 01:00 in Johannesburg (still the 10th in UTC).
        $now = '2026-03-10 23:00:00 UTC';

        $sunday = $this->presets(DatePickerContextFactory::create('en_US', 'Africa/Johannesburg', $now, 'sunday'));
        $monday = $this->presets(DatePickerContextFactory::create('en_US', 'Africa/Johannesburg', $now, 'monday'));

        $this->assertSame(array_map(static fn (DateRangePreset $preset): string => $preset->value, DateRangePreset::defaults()), array_keys($sunday));
        $this->assertSame(['2026-03-11', '2026-03-11'], $sunday['today']);
        $this->assertSame(['2026-03-08', '2026-03-14'], $sunday['this_week']);
        $this->assertSame(['2026-03-09', '2026-03-15'], $monday['this_week']);
        $this->assertSame(['2026-03-02', '2026-03-08'], $monday['last_week']);
        $this->assertSame(['2026-02-01', '2026-02-28'], $monday['last_month']);
    }

    public function testPresetsCanBeChosenOrLeftOut(): void
    {
        $factory = $this->factory(DatePickerContextFactory::create());
        $custom = new CustomDateRangePreset(
            'next_week',
            new TranslatableMessage('next_week'),
            static fn (DateTimeImmutable $now): DateRange => new DateRange($now->modify('+1 day'), $now->modify('+7 days')),
        );

        $none = $factory->create(DateRangePickerType::class, data: null, options: [
            'presets' => [],
        ])->createView();
        $chosen = $factory->create(DateRangePickerType::class, data: null, options: [
            'presets' => [DateRangePreset::Last7Days, $custom],
        ])->createView();

        $this->assertSame([], $none->vars['presets']);
        $this->assertIsArray($chosen->vars['presets']);
        $this->assertSame(['last_7_days', 'next_week'], array_column($chosen->vars['presets'], 'key'));
        $resolved = $chosen->vars['presets'][1];
        $this->assertIsArray($resolved);
        $this->assertSame(['2026-03-12', '2026-03-18'], [$resolved['start'], $resolved['end']]);
    }

    public function testTheViewCarriesTheCalendarAndTheEndsLabels(): void
    {
        $view = $this->factory(DatePickerContextFactory::create('de', 'Europe/Berlin', weekStart: 'sunday'))->create(DateRangePickerType::class)->createView();
        $values = $view->vars['date_picker'];

        $this->assertIsArray($values);
        $this->assertSame('range', $values['mode']);
        $this->assertSame('d.M.y', $values['datePattern']);
        $this->assertSame(7, $values['weekStart']);
        $this->assertIsArray($view->vars['block_prefixes']);
        $this->assertContains('date_range_picker', $view->vars['block_prefixes']);

        $label = $view['start']->vars['label'];
        $this->assertInstanceOf(TranslatableMessage::class, $label);
        $this->assertSame('date_picker.start_date', $label->getMessage());
        $this->assertIsArray($view['end']->vars['attr']);
        $this->assertSame('31.12.2026', $view['end']->vars['attr']['placeholder']);
    }

    public function testMinAndMaxAreCheckedOnBothEnds(): void
    {
        $form = $this->factory(DatePickerContextFactory::create())->create(DateRangePickerType::class, data: null, options: [
            'min' => '2026-03-01',
            'max' => '2026-03-31',
        ]);
        $form->submit([
            'start' => '2/27/2026',
            'end' => '3/3/2026',
        ]);

        $this->assertTrue($form->isSynchronized());
        $this->assertFalse($form->isValid());
    }

    /**
     * @return array<string, array{string, string}>
     */
    private function presets(DatePickerContext $context): array
    {
        $presets = $this->factory($context)->create(DateRangePickerType::class)->createView()->vars['presets'];
        $this->assertIsArray($presets);
        $resolved = [];

        foreach ($presets as $preset) {
            $this->assertIsArray($preset);
            $this->assertIsString($preset['key']);
            $this->assertIsString($preset['start']);
            $this->assertIsString($preset['end']);
            $resolved[$preset['key']] = [$preset['start'], $preset['end']];
        }

        return $resolved;
    }

    /**
     * @param FormInterface<DateRange|null> $form
     *
     * @return list<string>
     */
    private function errors(FormInterface $form): array
    {
        $messages = [];

        foreach ($form->getErrors(deep: true) as $error) {
            $this->assertInstanceOf(FormError::class, $error);
            $messages[] = $error->getMessageTemplate();
        }

        return $messages;
    }

    private function factory(DatePickerContext $context): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new DateRangePickerType($context)], []))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }
}
