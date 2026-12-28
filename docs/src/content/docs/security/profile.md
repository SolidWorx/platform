---
title: "User Profile"
description: "Every signed-in user gets a profile section: a set of pages for maintaining their own account, with a navigation column listing them, and a Profile entry in…"
---

Every signed-in user gets a **profile section**: a set of pages for maintaining their own account,
with a navigation column listing them, and a **Profile** entry in the user dropdown that leads in.

| Page | Route | Path |
|------|-------|------|
| Profile details | `solidworx_platform_profile_show` | `/profile` |
| Edit profile | `solidworx_platform_profile_edit` | `/profile/edit` |
| Change password | `solidworx_platform_profile_change_password` | `/profile/password` |
| [Preferences](#preferences-timezone-locale-and-formatting) | `solidworx_platform_profile_preferences` | `/profile/preferences` |
| [Two-factor authentication](./two-factor.md) | `solidworx_platform_security_two_factor_configure` | `/profile/two-factor` |

The two-factor page is only there when `platform.security.two_factor.enabled` is on, and the
preferences page when `platform.preferences.enabled` is; the other three are always.

Nothing else has to be switched on: importing the platform routes is enough.

---

## Adding a page to the profile section

The navigation is a KnpMenu named `profile_menu`, so a page joins the section by registering an
entry — no template is edited, and nothing has to know the page exists:

```php
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\Options;
use SolidWorx\Platform\PlatformBundle\Menu\ProfileMenu;

final class AccountMenu
{
    #[MenuBuilder(name: ProfileMenu::NAME)]
    public function build(ItemInterface $menu): void
    {
        $menu->addChild('Notifications', Options::create()->route('app_notifications')->icon('bell')->build());
        $menu->addChild('API keys', Options::create()->route('app_api_keys')->icon('key')->build());
    }
}
```

The page itself extends `profile_layout` — the Twig global, not a path — and fills one block. It
gets the navigation, the page header and the section's spacing for free:

```twig
{% extends profile_layout %}

{% block page_title %}{{ 'Notifications'|trans }}{% endblock %}

{% block profile_content %}
    <twig:Ui:Card icon="tabler:bell" title="{{ 'Email'|trans }}" subtitle="{{ 'What we send you'|trans }}">
        …
    </twig:Ui:Card>
{% endblock %}
```

Builders run from the highest priority to the lowest and each one appends, so priority decides
where entries land. The platform registers its own above the default of `0`:

| Constant | Value | Entries |
|----------|-------|---------|
| `ProfileMenu::PRIORITY_ACCOUNT` | `200` | Profile, Change password |
| `ProfileMenu::PRIORITY_SECURITY` | `100` | Two-factor authentication |

Leave the priority alone and your entries land underneath them all; register above `200` to lead
the navigation.

The entry matching the current route is highlighted automatically, by the same KnpMenu matcher the
sidebar and navbar use.

### Replacing the section's chrome

Point `platform.profile.templates.layout` at a template of your own and every page in the section
follows — the platform's and yours, since both extend the `profile_layout` global rather than a
path. Extend the shipped layout to keep the navigation and change only what differs:

```twig
{# templates/profile/layout.html.twig #}
{% extends '@SolidWorxPlatform/Profile/layout.html.twig' %}

{% block profile_nav %}
    {{ parent() }}
    <div class="mt-3">…a support link under the navigation…</div>
{% endblock %}
```

| Block | Purpose |
|-------|---------|
| `profile_nav` | The navigation column. Override with an empty block to drop it — the content then takes the full width. |
| `profile_content` | The page. This is the block a profile page fills. |

---

## What a user can change

`ProfileType` covers the fields every platform user has:

- first name,
- last name,
- email address (which is also the sign-in identifier, so changing it asks for the current password),
- mobile number.

The password is deliberately not part of that form. It has its own page, which asks for the
current password first.

---

## Security model

The profile routes take **no user identifier**. There is no `{id}` in the path, no `user` in the
query string and no hidden field in the form — every page acts on `getUser()`, resolved from the
session token. "Can user A edit user B's profile" is therefore not a question the code can be
asked, rather than a check that could be forgotten.

On top of that:

| Concern | How it is handled |
|---------|-------------------|
| Half-authenticated visitors | Every page requires `IS_AUTHENTICATED_FULLY`, so a remember-me cookie alone does not open them |
| Mass assignment | The form type is the boundary: `roles`, `enabled`, `verified` and `password` are not fields, so a crafted request body cannot set them |
| Cross-site request forgery | Both forms are Symfony forms, so they carry (and check) a CSRF token |
| Password changes from a stolen session | The current password is required, checked with `UserPassword` against the authenticated user |
| Email changes from a stolen session | `ProfileType` requires the current password when the email address changes, checked the same way |
| A leaked session cookie | The session id is rotated after a successful password change, which invalidates the old one |
| Plain-text passwords | The change-password form is unmapped; the controller hashes the new password and only the hash reaches the entity |
| Taking somebody else's email | `ProfileType` carries a `UniqueEntity` constraint on `email`, so a taken address is a validation error on the field rather than a unique-index violation at flush |

Two things the platform deliberately leaves to the application, because they are policy rather
than mechanism:

- **Confirming a new email address before it is used.** Changing the address changes the sign-in
  identifier immediately. The account becomes unverified, whether or not email verification is on, and
  open password reset links stop working. Add a confirmation flow if your application needs one.
- **Signing other devices out.** The session that made the change is rotated; other sessions and
  remember-me cookies are untouched.

---

## Password rules

The rules live in one place and are used twice: to validate the submission, and to render the
bullet list of requirements on the page. They cannot drift apart. The
[password reset](./reset-password.md) page uses the same rules, so a reset cannot be used to
get around them.

While password reset is enabled, the change-password page shows **Forgot password?** in the
current-password label, for a user who is signed in but no longer knows their password.

```yaml
# platform.yaml
platform:
  profile:
    password:
      # Minimum number of characters.
      min_length: 12
      # none | weak | medium | strong | very_strong — an entropy estimate, not a
      # character-class checklist, so a long passphrase scores well on its own.
      strength: medium
      # Reject passwords that appear in a known breach (haveibeenpwned range API).
      # Skipped when the API cannot be reached, so an outage never blocks a rotation.
      check_compromised: true
  preferences:
    enabled: false
    default_timezone: UTC
    default_time_format: '24'
    default_week_start: monday
    templates:
      edit: '@SolidWorxPlatform/Profile/preferences.html.twig'
```

For a rule the configuration does not cover, decorate the policy:

```php
use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicyInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

#[AsDecorator(PasswordPolicyInterface::class)]
final readonly class CompanyPasswordPolicy implements PasswordPolicyInterface
{
    public function __construct(
        #[AutowireDecorated]
        private PasswordPolicyInterface $inner,
    ) {
    }

    public function constraints(): array
    {
        return [...$this->inner->constraints(), new NotEqualTo(value: 'password')];
    }

    public function requirements(): array
    {
        return [...$this->inner->requirements(), 'Not literally "password"'];
    }
}
```

---

## Customising the form

Applications almost always configure their own user class under `platform.models.user`, so the
profile form has two extension points — pick the smaller one that fits.

### Adding fields to the platform form

A form type extension keeps the platform fields, their labels and the unique-email constraint,
and appends yours:

```php
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class ProfileTypeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [ProfileType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('jobTitle', TextType::class, ['required' => false]);
    }
}
```

Nothing else is needed — the extension is autoconfigured.

### Replacing the form outright

When the shape of the form itself is different, name your own type:

```yaml
# platform.yaml
platform:
  profile:
    form_type: App\Form\ProfileType
```

The type is built with the signed-in user as its data, so it only has to set `data_class` to your
user class. Carry the `UniqueEntity` constraint over from `ProfileType` — it is what stops one
user from taking another's email address — along with a current-password field checked with
`UserPassword`, so a session alone cannot change the address. Keep roles, the enabled flag and the password out
of it.

---

## Customising the pages

### Overriding blocks

The shipped templates are built out of blocks so that the common case — showing one more field —
does not mean owning the whole page. Extend the template and point the configuration at yours:

```yaml
# platform.yaml
platform:
  profile:
    templates:
      show: '@App/profile/show.html.twig'
```

```twig
{# templates/profile/show.html.twig #}
{% extends '@SolidWorxPlatform/Profile/show.html.twig' %}
{% import '@SolidWorxPlatform/Profile/show.html.twig' as profile %}

{% block profile_detail_rows %}
    {{ parent() }}
    {{ profile.detail('Job title'|trans, user.jobTitle) }}
{% endblock %}
```

The blocks each page exposes:

| Template | Blocks |
|----------|--------|
| `layout.html.twig` | `profile_nav`, `profile_content` |
| `show.html.twig` | `profile_initials`, `profile_name`, `profile_identity`, `profile_detail_rows`, `profile_details`, `profile_security_items`, `profile_security`, `profile_sections_extra`, plus the layout's `page_pretitle` and `page_title` |
| `edit.html.twig` | `profile_form_fields`, `profile_form_actions` |
| `change_password.html.twig` | `password_requirements`, `password_form_actions` |

`show.html.twig` also exports a `detail(label, value)` macro, so added rows keep matching the
platform's markup. Security rows are `<twig:Ui:SettingRow>` — the same component the two-factor
page uses, so a setting reads identically wherever it appears:

```twig
{% block profile_security_items %}
    {{ parent() }}

    <twig:Ui:SettingRow
        icon="tabler:key"
        title="{{ 'API keys'|trans }}"
        description="{{ 'Tokens that act on your behalf'|trans }}"
    >
        <a href="{{ path('app_api_keys') }}" class="btn">{{ 'Manage'|trans }}</a>
    </twig:Ui:SettingRow>
{% endblock %}
```

> **One caveat when overriding a block.** A `<twig:…>` component slot compiles to a Twig `embed`,
> so `block('…')`, `parent()` and `this` *inside* a slot resolve against the component, not your
> page. Read them into a variable first and print that inside the slot — which is what the shipped
> templates do. See [the full list](../frontend/components/index.md#a-caveat-about-what-a-slot-can-see).

### Replacing a page

The same configuration keys take an unrelated template. Each page is rendered with:

| Template | Variables |
|----------|-----------|
| `show` | `user`, `two_factor_enabled` |
| `edit` | `form`, `user` |
| `change_password` | `form`, `user`, `password_requirements` |

A replacement page still extends `profile_layout` if you want the navigation; extend anything else
and it becomes a standalone page.

---

## Customising the menu entries

Two menus are involved, and they do different jobs:

- **`user_menu`** — the dropdown behind the avatar. It carries a single **Profile** entry at
  `UserMenu::PRIORITY_PROFILE`, which leads into the section. It is deliberately not a copy of the
  section's navigation. See [the user menu](../frontend/layouts.md#the-user-menu).
- **`profile_menu`** — the navigation inside the section, covered in
  [Adding a page to the profile section](#adding-a-page-to-the-profile-section) above.

Both are ordinary KnpMenus, so both take entries through `#[MenuBuilder]`.

---

## Preferences: timezone, locale and formatting

Store every time in UTC, and show it, and cut days and weeks, in the timezone of whoever is looking.
The platform keeps that choice on the user and gives you the pieces to use it.

Turn the page on in `platform.yaml`:

```yaml
platform:
  preferences:
    enabled: true
    default_timezone: Europe/Amsterdam   # default UTC
    default_time_format: '24'            # '12' or '24', default '24'
    default_week_start: monday           # monday, sunday or saturday, default monday
```

`enabled` adds the **Preferences** page (`/profile/preferences`) and its navigation entry, and
makes each request use the signed-in user's locale. The clock and the Twig filters below work
whether or not it is on.

Add the columns to the database with a migration (`doctrine:migrations:diff`). They are nullable,
so existing users and tenants keep working and fall back to the defaults:

| Column | Table | Holds |
|--------|-------|-------|
| `timezone` | user and tenant | IANA identifier such as `Africa/Johannesburg`, or empty |
| `locale` | user | ICU locale such as `pt_BR`, or empty |
| `week_start` | tenant | `monday`, `sunday` or `saturday`, or empty |
| `preferences` | user | JSON of the user's `week_start` and `time_format`, and app-registered preferences |

A user class that extends the platform `User` has them already. A class that only implements
`UserInterface` opts in by implementing `UserPreferencesAwareInterface` and mapping the same columns.

### Which timezone applies

`UserClock::timezone()` returns the first of these that is set and valid:

1. the user's own timezone,
2. the timezone of the tenant in scope (`Tenant::setTimezone()`),
3. `platform.preferences.default_timezone`.

```php
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;

final readonly class WeekReport
{
    public function __construct(private UserClock $clock)
    {
    }

    public function start(): DateTimeImmutable
    {
        // Monday 00:00 for this user, as an instant you can compare with UTC values.
        return $this->clock->now()->modify('monday this week')->setTime(0, 0);
    }
}
```

Pass a user to `timezone($user)`, `timezoneName($user)` or `now($user)` when the person is not the
one signed in, such as in a console command or a message handler.

### Which week start applies

The Preferences page also lets the user pick the day their week starts on: Monday, Sunday or
Saturday. `UserClock::weekStart()` returns a `WeekStart` enum from the first of these that is set:

1. the user's own choice (the `week_start` preference),
2. the tenant's default (`Tenant::setWeekStart()`),
3. `platform.preferences.default_week_start`, which is Monday unless you change it.

Never read the raw preference; always go through the clock.

```php
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;

$weekStart = $clock->weekStart();           // the signed-in user's; pass a user for anyone else
$weekStart->isoDay();                       // 1 (Monday), 7 (Sunday) or 6 (Saturday)
$weekStart->carbonDay();                    // CarbonInterface::MONDAY, SUNDAY or SATURDAY

$start = $clock->now()->startOfWeek($weekStart->carbonDay());   // with a Carbon clock
```

The tenant's `week_start` column is new: generate a migration after upgrading. It is nullable, so
existing tenants follow the application default.

### Which clock applies

`UserClock::timeFormat()` returns a `TimeFormat` enum (`Hours12` or `Hours24`): the user's
`time_format` preference, then `platform.preferences.default_time_format`. Pass a user for anyone
other than the one signed in.

The [date, time and range pickers](../form-types/date-pickers.md) read the timezone, the week start
and the clock from `UserClock`, so their calendars, presets and time lists follow these settings
without any options.

### Locale

With the page enabled, the signed-in user's locale becomes the request locale (and the translator's)
right after the firewall. A `_locale` route parameter still wins, so `/fr/pricing` stays French. A
stored locale that is not valid, or not in `framework.enabled_locales`, is ignored.

### Twig filters

```twig
{{ entry.startedAt|user_datetime }}              {# Jun 2, 2024, 07:30 #}
{{ entry.startedAt|user_date('long') }}          {# June 2, 2024 #}
{{ entry.startedAt|user_time }}                  {# 07:30, or 7:30 AM on the 12-hour clock #}
{{ entry.startedAt|user_time(seconds: true, zone: true) }}   {# 07:30:15 JST #}
```

They read the value as UTC (strings without an offset and Unix timestamps included), show it in the
user's timezone and locale, and use the user's 12 or 24 hour choice. Options:

| Option | Filters | Meaning |
|--------|---------|---------|
| `dateStyle` | `user_datetime`, `user_date` | `short`, `medium` (default), `long` or `full` |
| `seconds` | `user_datetime`, `user_time` | include seconds |
| `zone` | `user_datetime`, `user_time` | append the zone abbreviation, which tells the two 1:30 AMs of a clocks-back night apart |
| `timezone`, `locale`, `timeFormat` | all | override the user's values |

`null` shows an empty string.

### Adding your own preferences

Implement `PreferenceProviderInterface` in any service; it is picked up automatically and each
preference becomes a field on the Preferences page:

```php
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceProviderInterface;

final class AppPreferences implements PreferenceProviderInterface
{
    public function getPreferences(): iterable
    {
        yield PreferenceDefinition::choice('landing_page', 'Open the app on', ['Dashboard' => 'dashboard', 'Reports' => 'reports'], default: 'dashboard');
        yield PreferenceDefinition::bool('weekly_digest', 'Email me a weekly digest', default: true);
    }
}
```

Types are `string`, `bool`, `int` and `choice`. Keys are lowercase letters, digits and underscores.
Pass `formType` and `formOptions` to the constructor for a different field, and `priority` to order
the fields (higher first). Read and write through `UserPreferences`:

```php
$landing = $preferences->get($user, 'landing_page');   // 'dashboard' until the user picks
$preferences->set($user, 'landing_page', 'reports');    // then flush the entity manager
$preferences->set($user, 'landing_page', null);         // back to the default
```

A stored value that no longer fits its definition (a removed choice, say) reads as the default.

The page does not validate the rest of the user, so an account without a name can still save its
preferences. Constraints passed in `formOptions` apply as usual. Put a constraint of your user class
in the `preferences` group (`PreferencesType::VALIDATION_GROUP`) to check it on this page.

### Pickers in your own forms

Symfony's `TimezoneType` and `LocaleType` are [searchable dropdowns](../form-types/index.md#searchable-dropdowns),
like every other choice field.

---

## Reference

```yaml
# platform.yaml — every profile key, with its default
platform:
  profile:
    form_type: SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType
    templates:
      layout: '@SolidWorxPlatform/Profile/layout.html.twig'
      show: '@SolidWorxPlatform/Profile/show.html.twig'
      edit: '@SolidWorxPlatform/Profile/edit.html.twig'
      change_password: '@SolidWorxPlatform/Profile/change_password.html.twig'
    password:
      min_length: 12
      strength: medium
      check_compromised: true
```
