---
title: "Date, time and range pickers"
description: "DatePickerType, TimePickerType and DateRangePickerType: text inputs typed in the user's locale, with a calendar or time list, that store UTC and work in the user's timezone."
---

**Classes:** `SolidWorx\Platform\PlatformBundle\Form\Type\DatePickerType`, `TimePickerType`, `DateRangePickerType`
**Parent type:** `Symfony\Component\Form\Extension\Core\Type\TextType` (the range picker is a compound of two)
**Stores:** `DateTimeImmutable` (date and time pickers) or `SolidWorx\Platform\PlatformBundle\DatePicker\DateRange` (range picker)

## Overview

The three pickers are text inputs that read what the user types in their own locale, with a popup
to pick from: a calendar for dates and ranges, a list of times for times.

Key properties:

- **Graceful degradation**: every field is a real text input, so it still works without JavaScript.
  The button that opens the popup only shows once the controller connects.
- **The user's conventions**: dates are typed in the order and with the separators of the request
  locale (`3/9/2026` in `en`, `09.03.2026` in `de`, `2026/3/9` in `ja`), times on the user's 12 or 24
  hour clock (`3:30 PM`, `15:30`), and the calendar week starts on the user's week start day.
- **Forgiving input**: any separator works (`3-9-2026`, `3 9 2026`), a two-digit year is in this
  century, a missing year is the current one, eight digits without separators follow the locale's
  order, and an ISO `2026-03-09` is always understood. Times accept `1530`, `15:30`, `3.30pm`,
  `3 pm`, `3p` and the locale's own markers (`a. m.`, `午後`). Once understood, the text is rewritten
  in the locale's pattern.
- **UTC in, user's timezone out**: values are worked out in the user's timezone and come back as
  instants you can store in UTC (see [Timezones](#timezones-and-the-model-value)).
- **Accessible**: the calendar follows the WAI-ARIA date picker dialog pattern and the time list the
  combobox pattern.
- **Auto-registered**: the form types are wired automatically by `PlatformBundle`.

## Requirements

The widgets are rendered by the platform form theme. Register it once in your Twig configuration
(without it, the fields fall back to plain text inputs):

```yaml
# config/packages/twig.yaml
twig:
    form_themes:
        - '@SolidWorxPlatform/Form/theme.html.twig'
```

The frontend assets must be built so the [`date-picker` Stimulus controller](../frontend/controllers.md#date-picker)
and its styles are available:

```bash
cd assets
bun install
bun run build
```

## Where the user's settings come from

The pickers read everything from the signed-in user, through `UserClock` and the request. See
[Preferences: timezone, locale and formatting](../security/profile.md#preferences-timezone-locale-and-formatting)
for how each one is resolved.

| Setting | Source | Used for |
|---------|--------|----------|
| Locale | the request locale | date order and separators, month and weekday names, AM/PM markers |
| Timezone | `UserClock::timezone()` (user, then tenant, then `platform.preferences.default_timezone`) | which day an instant falls on, "today", presets, `min` and `max` |
| Week start | `UserClock::weekStart()` (user, then tenant, then `default_week_start`) | the first column of the calendar, the week presets |
| 12 or 24 hour clock | `UserClock::timeFormat()` (the user's `time_format` preference, then `default_time_format`) | how times are typed and listed |

Nothing has to be passed to the form: a user in Tokyo with a Sunday week and a 12 hour clock gets
exactly that.

## DatePickerType

A calendar date.

```php
use SolidWorx\Platform\PlatformBundle\Form\Type\DatePickerType;

$builder->add('dueOn', DatePickerType::class, [
    'min' => 'today',
    'max' => '+1 year',
]);
```

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `min` | `string` \| `DateTimeInterface` \| `null` | `null` | The first day that can be picked. |
| `max` | `string` \| `DateTimeInterface` \| `null` | `null` | The last day that can be picked. |
| `invalid_message` | `string` | `'solidworx_platform.date_picker.invalid_date'` | The error for text that is not a date. |

`min` and `max` take an instant, read as the day it falls on in the user's timezone, or a string read
from the user's "now" (`'2026-03-01'`, `'today'`, `'+1 year'`, `'-30 days'`). They grey out the days
outside the range in the calendar **and** are checked on the server, as `GreaterThanOrEqual` and
`LessThanOrEqual` constraints added to the field's own.

The placeholder is 31 December of this year in the locale's pattern, so the user sees the field order.
Pass your own `attr.placeholder` to change it.

## TimePickerType

A clock time.

```php
use SolidWorx\Platform\PlatformBundle\Form\Type\TimePickerType;

// A time on its own: "opens at 09:00".
$builder->add('opensAt', TimePickerType::class, ['step' => 15]);

// A time on a given day, as an instant.
$builder->add('startsAt', TimePickerType::class, [
    'reference_date' => $item->getDate(),
]);
```

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `step` | `int` | `30` | Minutes between the times in the list, from 1 to 720. Any minute can still be typed. |
| `reference_date` | `DateTimeInterface` \| `null` | `null` | The day the time is on. Changes the model value (below). |
| `invalid_message` | `string` | `'solidworx_platform.date_picker.invalid_time'` | The error for text that is not a time. |

## DateRangePickerType

A run of whole days, from a start to an end date, both included. It renders two text inputs (`start`
and `end`) and a calendar where the first pick is the start and the second the end, with a list of
presets beside it.

```php
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\Form\Type\DateRangePickerType;

$builder->add('period', DateRangePickerType::class, [
    'presets' => [DateRangePreset::ThisWeek, DateRangePreset::LastWeek, DateRangePreset::ThisMonth],
    'max' => 'today',
]);
```

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `presets` | `DateRangePresetInterface[]` | `DateRangePreset::defaults()` | The presets listed beside the calendar. Pass `[]` for none. |
| `min` | `string` \| `DateTimeInterface` \| `null` | `null` | As in `DatePickerType`, checked on both ends. |
| `max` | `string` \| `DateTimeInterface` \| `null` | `null` | As in `DatePickerType`, checked on both ends. |
| `invalid_message` | `string` | `'solidworx_platform.date_picker.invalid_range'` | The error for an end before the start, or only one end filled in. |

Leaving both inputs empty gives `null`. Errors on either end are reported once, on the range field.

### Presets

`DateRangePreset` ships these ranges. Each one is worked out from the user's own "now", in their
timezone, and the week presets start on their week start day.

| Case | Range |
|------|-------|
| `Today` | today |
| `Yesterday` | yesterday |
| `ThisWeek` | the 7 days of the current week |
| `LastWeek` | the 7 days of the previous week |
| `Last7Days` | the last 7 days, today included |
| `ThisMonth` | the whole current month |
| `LastMonth` | the whole previous month |
| `Last30Days` | the last 30 days, today included |
| `ThisYear` | 1 January to 31 December of this year |

`DateRangePreset::defaults()` is every case except `Last7Days`.

### Custom presets

Build a preset of your own with `CustomDateRangePreset`: a stable key, a translatable label and a
closure that resolves the range from the user's "now" (already in their timezone) and week start.

```php
use SolidWorx\Platform\PlatformBundle\DatePicker\CustomDateRangePreset;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use Symfony\Component\Translation\TranslatableMessage;

$lastQuarter = new CustomDateRangePreset(
    'last_quarter',
    new TranslatableMessage('report.range.last_quarter', domain: 'messages'),
    static function (DateTimeImmutable $now, WeekStart $weekStart): DateRange {
        $quarterStarts = $now->setDate((int) $now->format('Y'), intdiv((int) $now->format('n') - 1, 3) * 3 + 1, 1)->setTime(0, 0);

        return new DateRange($quarterStarts->modify('-3 months'), $quarterStarts->modify('-1 day'));
    },
);

$builder->add('period', DateRangePickerType::class, [
    'presets' => [DateRangePreset::ThisMonth, DateRangePreset::LastMonth, $lastQuarter],
]);
```

For a preset you reuse, or one that needs services, implement `DateRangePresetInterface` instead
(`getKey()`, `getLabel()`, `resolve(DateTimeImmutable $now, WeekStart $weekStart): DateRange`).

## Timezones and the model value

Store instants in UTC, and let the pickers do the conversion. With the platform's
[UTC date type](../configuration/index.md#doctrine-platformdoctrine) on (`platform.doctrine.types.enable_utc_date`), a
`datetime_immutable` column is always written and read in UTC.

A plain calendar date or clock time can also live in a `date_immutable` or `time_immutable` column. A
value at midnight is shown as the date it holds, and a time without `reference_date` as the wall
clock time it holds, so neither shifts when PHP's default timezone is not UTC.

| Field | Model value |
|-------|-------------|
| `DatePickerType` | Midnight of the chosen day **in the user's timezone**. 9 March picked in Johannesburg is `2026-03-09 00:00 +02:00`, stored as `2026-03-08 22:00 UTC`, and shown as 9 March again to that user. |
| `TimePickerType` without `reference_date` | The time on its own: 1 January 1970 at that time, in UTC, with no timezone conversion. `09:00` is `1970-01-01 09:00 UTC` whoever types it. |
| `TimePickerType` with `reference_date` | That time on the reference date in the user's timezone, as a UTC instant. `09:00` in Johannesburg becomes `07:00 UTC`. |
| `DateRangePickerType` | A `DateRange` in the user's timezone. |

Existing values go the other way: a stored instant is shown as the day (or time) it falls on in the
user's timezone, on their clock.

## Querying with a DateRange

`DateRange` holds two midnights in one timezone, `start` and `end`, both days included. Never compare
those directly with UTC columns; use the two methods that turn them into UTC instants:

- `startsAt()`: the first instant of the range, in UTC;
- `endsBefore()`: the first instant **after** the range (midnight after its last day), in UTC. Compare
  with `<`.

Because the conversion happens from local midnights, a week with a daylight saving change still
covers exactly its days.

```php
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;

public function findInRange(DateRange $range): array
{
    return $this->createQueryBuilder('i')
        ->andWhere('i.createdAt >= :from AND i.createdAt < :until')
        ->setParameter('from', $range->startsAt())
        ->setParameter('until', $range->endsBefore())
        ->getQuery()
        ->getResult();
}
```

A filter form passes the range straight through:

```php
$form = $this->createFormBuilder()
    ->add('period', DateRangePickerType::class, ['required' => false])
    ->getForm()
    ->handleRequest($request);

$period = $form->get('period')->getData(); // ?DateRange
$items = $period instanceof DateRange ? $repository->findInRange($period) : $repository->findAll();
```

The rest of `DateRange`:

| Member | Description |
|--------|-------------|
| `new DateRange($start, $end, ?DateTimeZone $timezone = null)` | Each end is taken as the day it falls on in `$timezone` (or in `$start`'s timezone). Throws when the end is before the start. |
| `DateRange::fromDates('2026-03-01', '2026-03-31', $timezone)` | From two `Y-m-d` dates. |
| `getTimezone()` | The range's timezone. |
| `days()` | The number of days, counting both ends. |
| `contains(DateTimeInterface $instant)` | Whether an instant falls inside the range. |
| `equals(DateRange $other)` | Whether two ranges cover the same days. |

To build a range for the current user yourself (in a report, say), resolve a preset with the clock:

```php
$range = DateRangePreset::ThisWeek->resolve($clock->now(), $clock->weekStart());
```

## Translations

The labels (`Choose a date`, `Start date`, `Quick ranges`, the preset names, …) are in the platform's
`SolidWorxPlatform` domain under `date_picker.*`, and the error messages in `validators` under
`solidworx_platform.date_picker.*`, in every language the platform ships. Month and weekday names come
from ICU for the request locale.
