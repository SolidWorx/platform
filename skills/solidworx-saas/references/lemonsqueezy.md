# LemonSqueezy setup and webhook testing

Read this when setting up the store, when webhooks do not arrive, or to test the flow without a real
payment.

## Store setup

1. Create one product per plan with a **subscription** variant per price (monthly, yearly). Each
   variant becomes one `Plan`; its id is the `planId`. Give a variant trial days for a provider trial.
2. Settings, API: create an API key. Note the store id (Settings, Stores). Put both in
   `.env.local` as `LEMON_SQUEEZY_API_KEY` and `LEMON_SQUEEZY_STORE_ID`. Test mode and live mode use
   different keys.
3. Settings, Webhooks: add `https://<public host>/webhook/lemon_squeezy`, a signing secret (any
   random string, also stored as `LEMON_SQUEEZY_WEBHOOK_SECRET`), and tick every `subscription_*`
   event. `order_*` and `license_key_*` events are not used; leave them off.
4. `bin/console saas:sync-plan`, then set trial length, default and active on the plans.

In production, set the three variables in the real environment or Symfony secrets
(`bin/console secrets:set LEMON_SQUEEZY_API_KEY`), never in a committed `.env`.

## Receiving webhooks locally

LemonSqueezy must reach the app over HTTPS. Use a tunnel (`cloudflared tunnel --url http://localhost:8000`,
`ngrok http 8000`, or the Symfony CLI's proxy) and register the tunnel URL as a test-mode webhook.
Then complete a test-mode checkout with card `4242 4242 4242 4242`.

## Sending a signed webhook by hand

The platform checks `X-Signature`: the hex HMAC-SHA256 of the raw body with the webhook secret. The
body needs `meta.event_name`, `meta.custom_data.subscription_id` (the local subscription's ULID in
base58, as `$subscription->getId()->toBase58()` gives it) and a LemonSqueezy subscription object in
`data`. Copy a real payload from the LemonSqueezy webhook log (Settings, Webhooks, the hook, a
delivery), change `custom_data.subscription_id` and `variant_id`, then:

```bash
SIG=$(php -r 'echo hash_hmac("sha256", file_get_contents("payload.json"), getenv("LEMON_SQUEEZY_WEBHOOK_SECRET"));')
curl -i -X POST http://localhost:8000/webhook/lemon_squeezy \
  -H 'Content-Type: application/json' \
  -H 'X-Event-Name: subscription_updated' \
  -H "X-Signature: $SIG" \
  --data-binary @payload.json
```

Export `LEMON_SQUEEZY_WEBHOOK_SECRET` in the shell first. `202` means accepted. Check the result
with `bin/console saas:subscription:list` and the `webhook_event_log` table.

| Response | Meaning |
|---|---|
| 202 | Accepted and handled |
| 400 | Missing `data`/`meta`, or no `custom_data.subscription_id` |
| 401 | Signature does not match the secret |
| 404 | `/webhook` route not imported |
| 406 | Payload did not parse as a subscription event, or an unsupported event |
| 500 | Handler failed, often an unknown local subscription id (`InvalidSubscriptionException`) |

## In tests

Do not call LemonSqueezy from the test suite. Point the integration at a fake in the test
environment:

```php
// tests/Fake/FakePaymentIntegration.php: implements
// SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface,
// returns a fixed checkout URL and fixed dates.
```

```yaml
# config/services_test.yaml (or the when@test block of services.yaml)
services:
    App\Tests\Fake\FakePaymentIntegration: ~
    SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface: '@App\Tests\Fake\FakePaymentIntegration'
```

To test webhook handling, post a signed payload to `/webhook/lemon_squeezy` with the test client, using
the secret from the test environment's `LEMON_SQUEEZY_WEBHOOK_SECRET`.

## Commands

| Command | Does |
|---|---|
| `saas:sync-plan` | Pull products and variants from the store into `saas_plan` |
| `saas:subscription:list [--status=active] [--latest] [--ending-soon]` | List subscriptions |
| `saas:trial:downgrade-expired [--dry-run]` | Move lapsed in-app trials to the free plan |
