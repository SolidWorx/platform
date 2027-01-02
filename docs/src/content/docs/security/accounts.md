---
title: "Sign-up, Google and Account Changes"
description: "Let people create an account, sign in with Google, confirm who they are before sensitive changes, move to another email address and sign out everywhere."
---

Everything around an account that is not the login form itself. Sign-up and signing in with a provider
are off until you turn them on. The rest is always there.

> Read [Authentication & Security](./index.md) first. All of this builds on the default firewall, and
> emailed links need a sender and a trusted host, see [Password Reset](./reset-password.md#enabling-it).

---

## Sign-up

```yaml
# platform.yaml
platform:
  security:
    registration:
      enabled: true
```

This adds `/register`, a link to it on the login page and the public access rule. The form asks for a
name, an email address and a password that follows your [password rules](./profile.md#password-rules).

**The page never says that an address has an account.** It answers the same for every address, and does
the same work: it hashes the password and dispatches a `RegisterUser` message. The handler creates the
user, who gets the verification link, or tells the owner of a taken address by email. Route the message
to a transport, so that the answer does not take longer for one than for the other:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        routing:
            SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUser: async
            SolidWorx\Platform\PlatformBundle\Security\ResetPassword\SendResetLink: async
            Symfony\Component\Mailer\Messenger\SendEmailMessage: async
```

A worker has no request to take the host from, so set `platform.security.base_url` or
`framework.router.default_uri` when you do this.

The new user can sign in at once but is not verified. Use `EmailVerificationGateInterface` for what
should wait until they are. Ten sign-ups an hour are allowed per IP address; change the
`solidworx_platform_registration` rate limiter for another limit.

### Your own form

Name a form type that fills in a `Registration`. One field for the whole name, for example:

```php
$builder->add('name', TextType::class, [
    'getter' => static fn (Registration $registration): string => $registration->firstName,
    'setter' => static function (Registration $registration, ?string $name): void {
        [$registration->firstName, $registration->lastName] = explode(' ', $name . ' ', 2);
    },
]);
```

```yaml
platform:
  security:
    registration:
      form_type: App\Form\SignUpType
      templates:
        register: 'security/register.html.twig'
        check_email: 'security/check_email.html.twig'
```

`timezone` is a hidden field that stays empty until your page fills it in with
`Intl.DateTimeFormat().resolvedOptions().timeZone`.

To set more on a new user, alias `InvitedUserFactory` to a class of your own. Invitations use the same one.

---

## Sign in with Google

1. Create an OAuth client in the Google Cloud console, with
   `https://<your app>/social-login/google/callback` as its redirect address.
2. Turn it on:

   ```yaml
   # platform.yaml
   platform:
     security:
       social_login:
         enabled: true
         google:
           client_id: '%env(GOOGLE_CLIENT_ID)%'
           client_secret: '%env(GOOGLE_CLIENT_SECRET)%'
   ```

3. Create a migration: the `google_id` column is unique now.

The button appears on the login page, the sign-up page and the profile.
The security headers allow Google's address by themselves.

### Who gets which account

| Google says | This application has | Result |
|-------------|----------------------|--------|
| anything | a user connected to that Google account | Signed in. The address does not matter. |
| address not confirmed, or not hosted by Google | anything else | Refused: sign in or sign up with a password, then connect on the profile. |
| address confirmed | no user with the address | A new, verified user without a password. Refused while sign-up is off. |
| address confirmed | a **verified** user | Connected and signed in, and the user gets an email about it. |
| address confirmed | an **unverified** user | Refused: sign in with the password first, confirm the address, then connect on the profile. |

The last row stops someone who signed up with the address of somebody else from sharing the account with
its real owner. For the same reason the profile only connects a provider once the address is confirmed.

Google hosts Gmail addresses and those of Google Workspace domains. It confirmed any other address only when the
Google account was made, and the address may have a new owner since, so it does not count as confirmed.

Two-factor authentication still applies after Google, and a disabled user stays out. A user without a
password can choose one with **Forgot your password?**, and has to before disconnecting Google.

### Another provider

The platform signs in through [KnpUOAuth2ClientBundle](https://github.com/knpuniversity/oauth2-client-bundle),
which knows more than fifty providers. GitHub, for example:

1. Install its package: `composer require league/oauth2-github`.
2. Add a client. The platform registers the bundle while `social_login` is on.

   ```yaml
   # config/packages/knpu_oauth2_client.yaml
   knpu_oauth2_client:
     clients:
       github:
         type: github
         client_id: '%env(GITHUB_CLIENT_ID)%'
         client_secret: '%env(GITHUB_CLIENT_SECRET)%'
         redirect_route: _solidworx_platform_social_login_callback
         redirect_params: { provider: github }
   ```

3. Give the user a property with a unique column for the id.
4. Implement `IdentityProvider`. The service is found by itself, and `getName()` is the key of the client.

   ```php
   final readonly class GithubProvider implements IdentityProvider
   {
       public function getName(): string
       {
           return 'github';
       }

       public function getIdentity(ResourceOwnerInterface $owner): Identity
       {
           // The id, the address, and whether the provider confirmed that address.
       }

       // getLabel(), getUserProperty(), getUserId(), setUserId()
   }
   ```

   Only say that an address is confirmed when the provider says so. It signs people in to the account with that
   address.
5. Allow its domain with `SolidWorxPlatformExtension::allowExternalRedirects($container, ['github.com'])`.

The platform uses PKCE with every provider and waits ten seconds for an answer. Change that with
`knpu_oauth2_client.http_client_options`, or `http_client` for a client of your own.

---

## Confirm who you are

Symfony can ask for a recent sign-in. Use it on a page or action that should not work for somebody who finds an
unlocked computer:

```php
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
#[Route('/settings/export')]
public function export(): Response
```

When the user signed in more than five minutes ago, they go to the login page, with their address filled in and
only the providers they connected, and then back to the page. Two-factor authentication applies as it does to any sign-in. What a form sent is
not repeated: put the attribute on the page that shows the form as well.

The platform uses it for changing the email address, for everything on the two-factor page and for
connecting and disconnecting a provider. `IS_AUTHENTICATED_RECENTLY` is the same with two hours. Change either
time, in seconds, in `config/packages/security.php`:

```php
return App::config(LoginExtension::defaultFormLoginConfig([
    'very_recent_authentication_lifetime' => 900,
]));
```

A login template of your own gets `re_authentication`, which is not null when the user has to sign in again.
Without `LoginExtension`, set `re_authentication_entry_point` on the firewall to `ReAuthenticationEntryPoint` to also
return to the right page after a button.

Signing in again with a provider proves that this browser is signed in there, as that account. The provider may
not ask for a password again.

---

## Email verification and a new address

The link in the email opens a page with a button. Only the button confirms the address, so a mail scanner
that opens every link changes nothing. It never signs anybody in.

`/profile/email` moves the account to another address:

1. The new address is kept apart, in `pending_email`. The user keeps signing in with the old one.
2. The old address gets a notice, the new one a link.
3. The link makes the change. Changing or resetting the password cancels it.

With email verification off, the address changes at once and becomes unverified.

Set `platform.security.email_verification.confirm_template` and `platform.profile.templates.change_email`
to use your own pages.

---

## Sign out everywhere

The profile has a button that ends every other session and remember-me cookie and forgets the trusted
devices. Do the same from your own code with `User::endSessions()` and a flush. It also signs out the
session that runs it, unless you renew that one.

---

## Notices

The platform emails a user about a change to the account that they may not have made: a new address, two-factor
authentication turned on or off, a provider connected or removed. All use
`platform.security.notice_email.template`, which is rendered with `notice`, the name of the texts under
`account_notice`, and `parameters`.
