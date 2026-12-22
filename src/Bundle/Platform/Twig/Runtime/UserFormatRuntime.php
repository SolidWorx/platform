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

namespace SolidWorx\Platform\PlatformBundle\Twig\Runtime;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PlatformPreferences;
use SolidWorx\Platform\PlatformBundle\Preferences\TimeFormat;
use SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Extension\RuntimeExtensionInterface;
use function datefmt_format;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Backs the `|user_datetime`, `|user_date` and `|user_time` filters: an instant (stored in UTC) shown
 * in the signed-in user's timezone, in their locale, on their 12 or 24 hour clock.
 *
 * Strings without an offset and integers (Unix timestamps) are read as UTC, which is how the
 * platform stores dates. Every filter returns an empty string for `null`.
 */
final readonly class UserFormatRuntime implements RuntimeExtensionInterface
{
    /**
     * Date skeletons by style; ICU turns each into the pattern the locale uses.
     */
    private const array DATE_SKELETONS = [
        'short' => 'yMd',
        'medium' => 'yMMMd',
        'long' => 'yMMMMd',
        'full' => 'yMMMMEEEEd',
    ];

    public function __construct(
        private UserClock $clock,
        private UserPreferences $preferences,
        private TokenStorageInterface $tokenStorage,
        private RequestStack $requestStack,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale = 'en',
    ) {
    }

    /**
     * @param string $dateStyle `short`, `medium`, `long` or `full`
     * @param bool $seconds Include seconds in the time
     * @param bool $zone Append the timezone abbreviation, which tells the two 1:30 AMs of a clocks-back night apart
     */
    public function datetime(DateTimeInterface | string | int | null $value, string $dateStyle = 'medium', bool $seconds = false, bool $zone = false, ?string $timezone = null, ?string $locale = null, ?string $timeFormat = null): string
    {
        return $this->format($value, self::dateSkeleton($dateStyle) . $this->timeSkeleton($seconds, $timeFormat) . ($zone ? 'z' : ''), $timezone, $locale);
    }

    public function date(DateTimeInterface | string | int | null $value, string $dateStyle = 'medium', ?string $timezone = null, ?string $locale = null): string
    {
        return $this->format($value, self::dateSkeleton($dateStyle), $timezone, $locale);
    }

    public function time(DateTimeInterface | string | int | null $value, bool $seconds = false, bool $zone = false, ?string $timezone = null, ?string $locale = null, ?string $timeFormat = null): string
    {
        return $this->format($value, $this->timeSkeleton($seconds, $timeFormat) . ($zone ? 'z' : ''), $timezone, $locale);
    }

    private function format(DateTimeInterface | string | int | null $value, string $skeleton, ?string $timezone, ?string $locale): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $locale ??= $this->requestStack->getMainRequest()?->getLocale() ?? $this->defaultLocale;
        $zone = $timezone !== null ? new DateTimeZone($timezone) : $this->clock->timezone();

        $pattern = new IntlDatePatternGenerator($locale)->getBestPattern($skeleton);
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, calendar: null, pattern: $pattern === false ? null : $pattern);
        $formatted = datefmt_format($formatter, self::toInstant($value)->getTimestamp());

        return $formatted === false ? '' : $formatted;
    }

    private static function toInstant(DateTimeInterface | string | int $value): DateTimeInterface
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        if (is_int($value)) {
            return new DateTimeImmutable('@' . $value);
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    private static function dateSkeleton(string $style): string
    {
        return self::DATE_SKELETONS[$style] ?? throw new InvalidArgumentException(sprintf('Unknown date style "%s"; use short, medium, long or full.', $style));
    }

    private function timeSkeleton(bool $seconds, ?string $override): string
    {
        $format = $override !== null ? TimeFormat::tryFrom($override) : $this->userTimeFormat();

        // "h" is the 12-hour and "H" the 24-hour symbol; ICU adds the AM/PM marker itself.
        return ($format === TimeFormat::Hours12 ? 'h' : 'H') . 'm' . ($seconds ? 's' : '');
    }

    private function userTimeFormat(): TimeFormat
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        $value = $user instanceof UserPreferencesAwareInterface ? $this->preferences->get($user, PlatformPreferences::TIME_FORMAT) : null;

        return TimeFormat::tryFrom(is_string($value) ? $value : '') ?? TimeFormat::Hours24;
    }
}
