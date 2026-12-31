---
title: "Security Headers"
description: "Every platform app sends a Content Security Policy, HSTS, clickjacking and other security headers through NelmioSecurityBundle, configured with strict defaults."
---

The platform registers [NelmioSecurityBundle](https://github.com/nelmio/NelmioSecurityBundle) in
every application and configures it for you. There is nothing to install or enable.

## What every response gets

| Protection | Header | Default |
| --- | --- | --- |
| Content Security Policy | `Content-Security-Policy` | Scripts, styles, fonts, connections and frames from your own origin only; see below |
| Clickjacking | `X-Frame-Options` | `DENY` on every path (CSP `frame-ancestors 'none'` too) |
| MIME sniffing | `X-Content-Type-Options` | `nosniff` |
| Referrer | `Referrer-Policy` | `no-referrer, strict-origin-when-cross-origin` |
| Browser features | `Permissions-Policy` | Camera, microphone, geolocation, payment, USB, serial, MIDI, sensors and ad tracking denied |
| Window isolation | `Cross-Origin-Opener-Policy` | `same-origin-allow-popups` |
| HTTPS | `Strict-Transport-Security` | http redirected to https (301), HSTS for one year |
| Open redirects | – | Redirects to another host are refused and logged |

The policy:

```text
default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline';
img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self';
object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'
```

## Production versus everything else

In the `prod` environment the policy is **enforced** and http is **redirected to https**.

In every other environment (`dev`, `test`, ...) the policy is sent as
`Content-Security-Policy-Report-Only` and https is not forced. Violations show in the browser console
without breaking the Encore dev server, the web profiler or plain-http functional tests. Check the
console before you deploy: what it reports there is what production blocks.

## Behind a proxy or load balancer

When TLS ends at a proxy, Symfony only knows the request was https if it trusts that proxy.
Configure [`framework.trusted_proxies`](https://symfony.com/doc/current/deployment/proxies.html)
or every request redirects to itself. A health check that calls the app over http needs its path
allowed:

```yaml
# config/packages/nelmio_security.yaml
when@prod:
    nelmio_security:
        forced_ssl:
            allow_list: ['^/health$']
```

## Keeping signed-in pages out of the cache

Browsers may keep a page and show it again with the back button, also after the user signed out. To
send `Cache-Control: no-store` with every response to a signed-in user, error pages included:

```yaml
# platform.yaml
platform:
    security:
        no_store: true
```

A response you mark as public yourself (`#[Cache(public: true)]`) keeps its own caching, so mark only
responses that are the same for everyone. Signed-out pages and files the web server serves are not changed.

## Changing the defaults

Configure `nelmio_security` as usual. Your config is merged on top of the platform's: a value you set
replaces the platform's, and a list you set is **added** to the platform's list.

Load a script from a CDN and embed videos:

```yaml
# config/packages/nelmio_security.yaml
when@prod:
    nelmio_security:
        csp:
            enforce:
                script-src: ['https://cdn.example.com']
                frame-src: ['https://www.youtube-nocookie.com']
```

Add the same sources under `report` for the other environments so the console stays quiet.

For an inline `<script>`, give it a nonce instead of allowing `'unsafe-inline'`:

```twig
<script nonce="{{ csp_nonce('script') }}">…</script>
```

Turn a protection off, or let the app be framed by one site:

```yaml
nelmio_security:
    forced_ssl:
        enabled: false
    clickjacking:
        paths:
            '^/embed': 'ALLOW'
```

Allow a feature the policy denies, e.g. the camera on your own pages:

```yaml
nelmio_security:
    permissions_policy:
        policies:
            camera: ['self']
```

See the [NelmioSecurityBundle documentation](https://github.com/nelmio/NelmioSecurityBundle) for
every option.

## Redirecting to another site

A redirect to another host is turned into a 403 unless that host is allowed. Allow it in one of two
ways.

**For one response.** Use this when your code builds the redirect itself. Return Nelmio's
`ExternalRedirectResponse` and name the host you mean to send the user to:

```php
use Nelmio\SecurityBundle\ExternalRedirect\ExternalRedirectResponse;

// $url comes from the provider's API, not from the request, so its own host is safe to allow.
return new ExternalRedirectResponse($url, [parse_url($url, PHP_URL_HOST)]);
```

The Licensing bundle does this for add-on checkout and the customer portal.

**For every response.** Use this when many places redirect to the same provider with a plain
`RedirectResponse`. The Saas bundle allows `lemonsqueezy.com` and its subdomains this way, so
`$this->redirect($subscriptionManager->getCheckoutUrl(...))` keeps working.

```yaml
nelmio_security:
    external_redirects:
        allow_list: ['example-payments.com']
```

A bundle does the same from its `prepend()` with
`SolidWorxPlatformExtension::allowExternalRedirects($container, ['example-payments.com'])`.

### Forms that end up on another site

If a form posts to another site, or posts to your app and is then redirected off-site, the browser
also checks the target against CSP `form-action`. That check uses the policy of **the page holding
the form**, so the redirect response cannot fix it. List the hosts:

```yaml
when@prod:
    nelmio_security:
        csp:
            enforce:
                form-action: ['https://*.example-payments.com']
```

From a bundle: `SolidWorxPlatformExtension::allowFormPosts($container, ['example-payments.com'])`.
`allowExternalRedirects()` already does this for its domains.

## Payment gateways

Taking payments touches up to four of these protections. Check each one for every gateway you
enable.

| What the gateway does | What to allow |
| --- | --- |
| Redirects the user to a hosted checkout (Stripe Checkout, PayPal) | The redirect: `ExternalRedirectResponse` or `external_redirects.allow_list` |
| Gets there from a form post, or by auto-submitting a form | Its hosts in `csp.enforce.form-action`; an auto-submit `<script>` needs `nonce="{{ csp_nonce('script') }}"` |
| Embeds fields or buttons in your page (Stripe Elements, PayPal buttons) | Its hosts in `script-src`, `frame-src` and `connect-src` |
| Offers Apple Pay, Google Pay or other browser wallets | The `payment` feature, which the platform denies by default |

Example for Stripe and PayPal:

```yaml
# config/packages/nelmio_security.yaml
nelmio_security:
    external_redirects:
        allow_list: ['stripe.com', 'paypal.com']
    permissions_policy:
        policies:
            payment: ['self', 'https://js.stripe.com', 'https://www.paypal.com']

when@prod:
    nelmio_security:
        csp:
            enforce:
                form-action: ['https://checkout.stripe.com', 'https://*.paypal.com']
                script-src: ['https://js.stripe.com', 'https://*.paypal.com']
                frame-src: ['https://js.stripe.com', 'https://hooks.stripe.com', 'https://*.paypal.com']
                connect-src: ['https://api.stripe.com', 'https://*.paypal.com']
```

Each gateway lists its hosts in its own CSP documentation, so check there.

If the enabled gateways are only known at runtime, decorate the policy builder and add their hosts.
Clone the set first: the inner builder returns the same object on every request, so changing it in
place would add hosts to every later response in a long-running worker.

```php
use Nelmio\SecurityBundle\ContentSecurityPolicy\DirectiveSet;
use Nelmio\SecurityBundle\ContentSecurityPolicy\DirectiveSetBuilderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator('nelmio_security.directive_set_builder.enforce')]
final readonly class GatewayFormAction implements DirectiveSetBuilderInterface
{
    public function __construct(
        #[AutowireDecorated] private DirectiveSetBuilderInterface $inner,
        private GatewayRegistry $gateways, // your own service
    ) {
    }

    public function buildDirectiveSet(): DirectiveSet
    {
        $set = clone $this->inner->buildDirectiveSet();
        $hosts = $this->gateways->enabledCheckoutHosts(); // e.g. ['https://checkout.stripe.com']
        $set->setDirective('form-action', trim($set->getDirective('form-action') . ' ' . implode(' ', $hosts)));

        return $set;
    }
}
```

Decorate `nelmio_security.directive_set_builder.report` the same way for `dev`. Then run a test
payment in `dev` with the browser console open: every report-only violation there is something
production blocks.
