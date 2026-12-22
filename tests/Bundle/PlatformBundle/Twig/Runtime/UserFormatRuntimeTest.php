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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Twig\Runtime;

use DateTimeImmutable;
use InvalidArgumentException;
use Locale;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Preferences\PlatformPreferences;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferencesRegistry;
use SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences;
use SolidWorx\Platform\PlatformBundle\Twig\Extension\UserFormatExtension;
use SolidWorx\Platform\PlatformBundle\Twig\Runtime\UserFormatRuntime;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\TwigFilter;
use function array_map;
use function str_replace;

#[CoversClass(UserFormatRuntime::class)]
#[CoversClass(UserFormatExtension::class)]
final class UserFormatRuntimeTest extends TestCase
{
    private string $defaultLocale;

    #[Override]
    protected function setUp(): void
    {
        $this->defaultLocale = Locale::getDefault();
    }

    /**
     * Request::setLocale() also sets PHP's default locale, which would leak into other tests.
     */
    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->defaultLocale);
    }

    /**
     * New York changed its clocks on 2024-03-10 (02:00 EST became 03:00 EDT) and again on
     * 2024-11-03 (02:00 EDT became 01:00 EST).
     */
    #[DataProvider('dstTimes')]
    public function testTimesAcrossDaylightSavingChanges(string $utc, string $expected24, string $expected12): void
    {
        $runtime = $this->runtime('America/New_York', '24');

        self::assertSame($expected24, $runtime->time($utc, zone: true));
        self::assertSame($expected12, self::plain($runtime->time($utc, zone: true, timeFormat: '12')));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dstTimes(): iterable
    {
        yield 'the last minute before the clocks go forward' => ['2024-03-10 06:59:00', '01:59 EST', '1:59 AM EST'];
        yield 'the first minute after the clocks go forward' => ['2024-03-10 07:00:00', '03:00 EDT', '3:00 AM EDT'];
        yield 'the first 1:30 of the night the clocks go back' => ['2024-11-03 05:30:00', '01:30 EDT', '1:30 AM EDT'];
        yield 'the second 1:30 of the night the clocks go back' => ['2024-11-03 06:30:00', '01:30 EST', '1:30 AM EST'];
    }

    public function testTheDateRollsOverAtTheUsersMidnightNotUtcs(): void
    {
        $runtime = $this->runtime('America/New_York', '24');

        // 04:59 UTC is still the evening of the 9th in New York; 05:00 UTC is the 10th.
        self::assertSame('Mar 9, 2024', $runtime->date('2024-03-10 04:59:00'));
        self::assertSame('Mar 10, 2024', $runtime->date('2024-03-10 05:00:00'));
    }

    public function testADatetimeCombinesTheDateAndTheTimeInTheUsersTimezone(): void
    {
        $runtime = $this->runtime('Asia/Tokyo', '24');

        self::assertSame('Jun 2, 2024, 07:30', $runtime->datetime('2024-06-01 22:30:00'));
        self::assertSame('Jun 2, 2024, 07:30:15', $runtime->datetime('2024-06-01 22:30:15', seconds: true));
    }

    public function testTheUsersTwelveHourPreferenceIsHonoured(): void
    {
        self::assertSame('Jun 2, 2024, 7:30 AM', self::plain($this->runtime('Asia/Tokyo', '12')->datetime('2024-06-01 22:30:00')));
        self::assertSame('7:30 PM', self::plain($this->runtime('Asia/Tokyo', '12')->time('2024-06-02 10:30:00')));
        self::assertSame('19:30', $this->runtime('Asia/Tokyo', '24')->time('2024-06-02 10:30:00'));
    }

    public function testAUserWithoutAPreferenceGetsTheAppDefault(): void
    {
        self::assertSame('19:30', $this->runtime('Asia/Tokyo', null)->time('2024-06-02 10:30:00'));
        self::assertSame('7:30 PM', self::plain($this->runtime('Asia/Tokyo', null, defaultFormat: '12')->time('2024-06-02 10:30:00')));
    }

    public function testTheRequestLocaleShapesTheDate(): void
    {
        $runtime = $this->runtime('UTC', '24', locale: 'de');

        self::assertSame('9. März 2024', $runtime->date('2024-03-09 12:00:00', 'long'));
    }

    public function testEveryInputKindIsReadAsAnInstant(): void
    {
        $runtime = $this->runtime('UTC', '24');
        $expected = 'Jan 1, 2024';

        self::assertSame($expected, $runtime->date(new DateTimeImmutable('2024-01-01 12:00:00 UTC')));
        self::assertSame($expected, $runtime->date('2024-01-01 12:00:00'));
        self::assertSame($expected, $runtime->date(1704110400));
    }

    public function testAnObjectCarryingAnOffsetKeepsItsInstant(): void
    {
        // 23:30 in New York is 04:30 UTC the next day; shown in Tokyo it is 13:30.
        $runtime = $this->runtime('Asia/Tokyo', '24');

        self::assertSame('13:30', $runtime->time(new DateTimeImmutable('2024-01-01 23:30:00 America/New_York')));
    }

    public function testNothingIsShownForNull(): void
    {
        $runtime = $this->runtime('UTC', '24');

        self::assertSame('', $runtime->date(null));
        self::assertSame('', $runtime->time(''));
        self::assertSame('', $runtime->datetime(null));
    }

    public function testATimezoneCanBeGivenExplicitly(): void
    {
        self::assertSame('12:30', $this->runtime('Asia/Tokyo', '24')->time('2024-06-02 10:30:00', timezone: 'Europe/Amsterdam'));
    }

    public function testAnUnknownDateStyleIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->runtime('UTC', '24')->date('2024-01-01', 'huge');
    }

    public function testTheFiltersAreRegistered(): void
    {
        $names = array_map(static fn (TwigFilter $filter): string => $filter->getName(), new UserFormatExtension()->getFilters());

        self::assertSame(['user_datetime', 'user_date', 'user_time'], $names);
    }

    private function runtime(string $timezone, ?string $timeFormat, string $locale = 'en', string $defaultFormat = '24'): UserFormatRuntime
    {
        $user = new ClockTestUser()->setTimezone($timezone);

        if ($timeFormat !== null) {
            $user->setPreferences([
                PlatformPreferences::TIME_FORMAT => $timeFormat,
            ]);
        }

        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $requests = new RequestStack();
        $request = Request::create('/');
        $request->setLocale($locale);
        $requests->push($request);

        return new UserFormatRuntime(
            new UserClock($tokens, new MockClock('2024-06-01 10:00:00 UTC'), 'UTC'),
            new UserPreferences(new PreferencesRegistry([new PlatformPreferences($defaultFormat)])),
            $tokens,
            $requests,
        );
    }

    /**
     * Recent ICU versions put a narrow no-break space before AM/PM.
     */
    private static function plain(string $value): string
    {
        return str_replace(["\u{202F}", "\u{00A0}"], ' ', $value);
    }
}
