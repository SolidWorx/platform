# Customising the security pages

Read this when the user wants the login, two-factor, password reset or email verification pages or
emails to look or read differently. In every case: extend the platform template, redefine only the
blocks that differ, and point the setting at your template. Do not copy a whole template; it stops
receiving fixes.

## Login page

The platform renders it with `last_username`, `error` and `options` (the firewall's `form_login`
options). The setting lives in the `ui:` section at the root of `platform.yaml`, next to `platform:`:

```yaml
ui:
  templates:
    login: 'security/login.html.twig'
```

```twig
{# templates/security/login.html.twig #}
{% extends '@Ui/Security/login.html.twig' %}

{% block social_login %}
    <a href="{{ path('app_oauth_google') }}" class="btn w-100">Sign in with Google</a>
{% endblock %}
```

Blocks: `social_login` (empty by default, rendered with the form), `content` (the whole card). Never
add a login route or controller.

## Two-factor challenge pages

`platform.security.two_factor.base_template` is the layout the TOTP and email challenge pages extend.
It must define a `content` block; the platform's default is its clean layout. To change the pages
themselves, override `@SolidWorxPlatform/Security/TwoFactor/totp.html.twig` and `email.html.twig`
with Symfony's bundle template overriding
(`templates/bundles/SolidWorxPlatformBundle/Security/TwoFactor/totp.html.twig`). Keep the form's
field names and the CSRF token; scheb reads them.

The settings page at `/profile/two-factor` is the `Platform:Security:TwoFactor` live component inside
the profile layout. Restyle the profile section through `platform.profile.templates.layout`, not the
component.

## Password reset pages and email

```yaml
platform:
  security:
    reset_password:
      templates:
        request: 'security/reset_password/request.html.twig'
        check_email: 'security/reset_password/check_email.html.twig'
        reset: 'security/reset_password/reset.html.twig'
      email:
        template: 'emails/reset_password.html.twig'
        subject: 'Reset your Acme password'
```

| Template | Extend | Context | Blocks |
|----------|--------|---------|--------|
| `request` | `@SolidWorxPlatform/ResetPassword/request.html.twig` | `form`, `login_route` | `reset_request_description`, `reset_request_aside` |
| `check_email` | `@SolidWorxPlatform/ResetPassword/check_email.html.twig` | `reset_token`, `login_route` | `check_email_message`, `check_email_actions`, `check_email_aside` |
| `reset` | `@SolidWorxPlatform/ResetPassword/reset.html.twig` | `form`, `password_requirements`, `login_route` | `reset_aside` |
| `email` | none; replace it | `user`, `resetUrl`, `expiresAtMessageKey`, `expiresAtMessageData` | none |

Keep the `check_email` page identical for every outcome; it must not reveal which addresses have an
account. Render the expiry in a replacement email like the default does:

```twig
{{ 'This link will expire in %count%.'|trans({'%count%': expiresAtMessageKey|trans(expiresAtMessageData, 'ResetPasswordBundle')}) }}
```

The **Forgot password?** link is `<twig:Ui:ForgotPasswordLink />`; it renders nothing while reset is
off, so it is safe in any password label. Templates can also test the
`platform_reset_password_enabled` global and link to `_solidworx_platform_reset_password_request`.

## Email verification banner and email

```yaml
platform:
  security:
    email_verification:
      banner_template: 'security/verify_banner.html.twig'
      email:
        template: 'emails/verify_email.html.twig'
        subject: 'Confirm your Acme email address'
```

```twig
{# templates/security/verify_banner.html.twig #}
{% extends '@SolidWorxPlatform/EmailVerification/banner.html.twig' %}

{% block message %}{{ 'Invoices cannot be sent until you verify your email address.'|trans }}{% endblock %}
```

Banner blocks: `title`, `message`, `actions`. Keep `actions` (the resend button): it is the one place
a user who never got the email can ask for another. The banner is injected after
`<div class="page-wrapper">` on full-page `GET` responses, so it appears on every app layout page
without template changes.

The verification email gets `user`, `signedUrl`, `expiresAtMessageKey` and `expiresAtMessageData`.
