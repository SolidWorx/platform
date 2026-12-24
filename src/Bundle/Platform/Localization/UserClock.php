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

namespace SolidWorx\Platform\PlatformBundle\Localization;

use DateTimeImmutable;
use DateTimeZone;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\TimezoneAwareInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use SolidWorx\Platform\PlatformBundle\Model\WeekStartAwareInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PlatformPreferences;
use SolidWorx\Platform\PlatformBundle\Preferences\TimeFormat;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Ulid;
use Throwable;
use function in_array;
use function is_string;
use function timezone_identifiers_list;

/**
 * The timezone the person at the keyboard lives in, and "now" in it.
 *
 * Store instants in UTC; use this to work out where a day or week starts and how a time is shown.
 * The timezone is the first of these that is set and valid:
 *
 * 1. the user's own (`User::getTimezone()`),
 * 2. the timezone of the tenant in scope (`Tenant::getTimezone()`),
 * 3. the application default, `platform.preferences.default_timezone`.
 *
 *     $start = $clock->now()->setTime(0, 0);          // midnight for this user, as an instant
 *     $zone = $clock->timezone($invoice->getOwner());  // for someone other than the signed-in user
 *
 * The first day of the week ({@see weekStart()}) follows the same order: the user's `week_start`
 * preference, the tenant's, then `platform.preferences.default_week_start`.
 */
final readonly class UserClock
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private ClockInterface $clock,
        #[Autowire(param: 'solidworx_platform.preferences.default_timezone')]
        private string $defaultTimezone = 'UTC',
        // Only registered when multi-tenancy is enabled.
        private ?TenantContext $tenantContext = null,
        private ?TenantRepository $tenants = null,
        #[Autowire(param: 'solidworx_platform.preferences.default_week_start')]
        private string $defaultWeekStart = 'monday',
        #[Autowire(param: 'solidworx_platform.preferences.default_time_format')]
        private string $defaultTimeFormat = '24',
    ) {
    }

    /**
     * The timezone of $user, or of the signed-in user when null (a console command or message
     * handler has none, and gets the tenant or application default).
     */
    public function timezone(?UserInterface $user = null): DateTimeZone
    {
        return new DateTimeZone($this->timezoneName($user));
    }

    public function timezoneName(?UserInterface $user = null): string
    {
        $user ??= $this->tokenStorage->getToken()?->getUser();

        foreach ([$user, $this->tenant()] as $source) {
            if ($source instanceof TimezoneAwareInterface && self::isValid($source->getTimezone())) {
                return (string) $source->getTimezone();
            }
        }

        return self::isValid($this->defaultTimezone) ? $this->defaultTimezone : 'UTC';
    }

    /**
     * The day the week starts on for $user, or for the signed-in user when null (a console command
     * or message handler has none, and gets the tenant or application default).
     */
    public function weekStart(?UserInterface $user = null): WeekStart
    {
        $user ??= $this->tokenStorage->getToken()?->getUser();

        if ($user instanceof UserPreferencesAwareInterface) {
            $stored = $user->getPreferences()[PlatformPreferences::WEEK_START] ?? null;

            if (is_string($stored) && ($weekStart = WeekStart::tryFrom($stored)) instanceof WeekStart) {
                return $weekStart;
            }
        }

        $tenant = $this->tenant();

        if ($tenant instanceof WeekStartAwareInterface && ($weekStart = $tenant->getWeekStart()) instanceof WeekStart) {
            return $weekStart;
        }

        return WeekStart::tryFrom($this->defaultWeekStart) ?? WeekStart::Monday;
    }

    /**
     * Whether $user, or the signed-in user when null, reads clock times on a 12 or 24 hour clock:
     * their `time_format` preference, then `platform.preferences.default_time_format`.
     */
    public function timeFormat(?UserInterface $user = null): TimeFormat
    {
        $user ??= $this->tokenStorage->getToken()?->getUser();

        if ($user instanceof UserPreferencesAwareInterface) {
            $stored = $user->getPreferences()[PlatformPreferences::TIME_FORMAT] ?? null;

            if (is_string($stored) && ($timeFormat = TimeFormat::tryFrom($stored)) instanceof TimeFormat) {
                return $timeFormat;
            }
        }

        return TimeFormat::tryFrom($this->defaultTimeFormat) ?? TimeFormat::Hours24;
    }

    /**
     * The current instant, expressed in the user's timezone.
     */
    public function now(?UserInterface $user = null): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->timezone($user));
    }

    /**
     * Whether $timezone is a timezone identifier PHP knows, such as `Africa/Johannesburg`.
     */
    public static function isValid(?string $timezone): bool
    {
        return is_string($timezone) && in_array($timezone, timezone_identifiers_list(), strict: true);
    }

    private function tenant(): ?TenantInterface
    {
        $id = $this->tenantContext?->getTenantId();

        if (! $id instanceof Ulid || ! $this->tenants instanceof TenantRepository) {
            return null;
        }

        try {
            return $this->tenants->find($id);
        } catch (Throwable) {
            // A timezone is a nicety; a broken tenant lookup must not break the page showing it.
            return null;
        }
    }
}
