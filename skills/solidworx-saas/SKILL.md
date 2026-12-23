---
name: solidworx-saas
description: Adds and fixes paid plans in a Symfony app on SolidWorx Platform - the SaaS bundle, the saas section of platform.yaml, plans (free, paid, default, trial length), subscriptions for a user or a workspace, LemonSqueezy checkout, the webhook at /webhook/lemon_squeezy, upgrades, downgrades, cancelling, the customer portal, free trials and expiring them, and plan limits and feature flags (FeatureGate, FEATURE_* voter, feature_enabled / feature_can_use in Twig). Use it whenever someone says subscription, billing, pricing page, plans, paywall, upgrade, trial, LemonSqueezy, Lemon Squeezy, checkout, webhook not arriving, "users on the free plan can still...", plan limits, max users or projects per plan, feature flags per plan, or saas:sync-plan. Do not use it to install the platform (solidworx-install), for workspaces themselves (solidworx-multi-tenancy) or for one-off add-on purchases through the licensing bundle.
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM. LemonSqueezy is the only payment provider.
---

# Plans and subscriptions on SolidWorx Platform

The SaaS bundle (`SolidWorxPlatformSaasBundle`) ships the billing model and the LemonSqueezy
plumbing. An app configures it, decides who pays, and builds its own pricing page. Here is what is
already done for you:

| The platform does | The app does |
|---|---|
| `Plan`, `Subscription`, `PlanFeature`, `Trial` entities and their tables | Pick the subscriber class and mark it with two interfaces |
| `SubscriptionManager`: create, activate, trial, checkout URL, upgrade, scheduled downgrade, portal URL | A pricing page and a checkout controller |
| Verifies LemonSqueezy webhooks and updates status, end date and plan from them | Import the `/webhook` route and register the URL in LemonSqueezy |
| `saas:sync-plan` (plans from LemonSqueezy), `saas:trial:downgrade-expired` | Create the free plan; schedule the trial command |
| Plan limits and flags: `FeatureGate`, `FEATURE_*` voter, Twig `feature_*` | Call them where a limit applies |
| Feature values follow the subscription status (see section 9) | Block pages outright only if the product needs a hard paywall |

Do not write your own webhook controller, signature check, subscription status column, or
"current plan" lookup. They duplicate the platform and drift from it.

## 1. Inspect first

- `composer show solidworx/platform`. No platform, or `src/Kernel.php` does not extend
  `SolidWorx\Platform\PlatformBundle\Kernel`: install it first (the `solidworx-install` skill).
- `config/bundles.php`: is `SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle` there?
- `platform.yaml` (or `.yml` / `.php`) at the project root: is there a **root-level** `saas:` key? It
  is a sibling of `platform:`. Nested under `platform:` the kernel refuses to boot.
- Is `platform.multi_tenancy.enabled` true? That decides who pays (section 2).
- Does `src/` already hold billing code: a `Subscription`/`Plan` entity of its own, a Stripe or
  LemonSqueezy client, a webhook controller, an `is_pro` / `plan` column on the user? Plan to replace
  it, and move its data onto the platform tables rather than keeping two sources of truth.
- `.env` / `.env.local` for `LEMON_SQUEEZY_*` variables. Never write real keys into a file you
  commit; ask the user to put them in `.env.local` or the secrets vault.
- `config/routes/` for a `webhook.yaml` importing `@FrameworkBundle/Resources/config/routing/webhook.php`.

## 2. Decide who pays

The **subscriber** is the entity a subscription belongs to. It implements
`SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface`, a marker with no methods.

- No multi-tenancy, or each person pays for themselves: the `User`.
- Multi-tenancy where the workspace pays and every member shares its plan: the `Tenant`. The app
  needs its own tenant class to add the interface (see "Extra columns on the tenant" in the
  `solidworx-multi-tenancy` skill: `class Tenant extends \SolidWorx\Platform\PlatformBundle\Model\Tenant`
  plus `platform.multi_tenancy.models.tenant`).

Ask the user if it is not obvious. Changing it later means moving every subscription row.

Trials are tracked per **user** whoever pays, so one person cannot start a new trial with every
workspace. The user class also implements `SolidWorx\Platform\SaasBundle\Trial\TrialUserInterface`
(`getId(): ?Ulid`; the platform `User` already has it, so it is only the `implements`).

## 3. Turn it on

```php
// config/bundles.php
SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle::class => ['all' => true],
```

```php
// src/Entity/User.php
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Model\User as PlatformUser;
use SolidWorx\Platform\SaasBundle\Trial\TrialUserInterface;

class User extends PlatformUser implements SubscribableInterface, TrialUserInterface
```

```yaml
# platform.yaml
platform:
    # ... unchanged

saas:
    doctrine:
        subscriptions:
            entity: App\Entity\User          # the subscriber (section 2), not a subscription class
        trial:
            user_entity: App\Entity\User     # required
    payment:
        return_route: app_billing_return     # where LemonSqueezy sends the buyer back; must exist
    integration:
        lemon_squeezy:
            enabled: true                    # false: no checkout, everything else works
    features:
        max_projects: { type: integer, default: 3, description: 'Projects per account' }
        api_access:   { type: boolean, default: false, description: 'REST API' }
```

Rules that trip agents up:

- `subscriptions.entity` is the **subscriber**. Pointing it at a `Subscription` class fails config
  validation ("must implement SubscribableInterface").
- `return_route` must name a route that exists, or generating a checkout URL throws. Create it in
  section 6.
- Leave `api_key`, `webhook_secret` and `store_id` out. They default to
  `%env(LEMON_SQUEEZY_API_KEY)%`, `%env(LEMON_SQUEEZY_WEBHOOK_SECRET)%` and
  `%env(LEMON_SQUEEZY_STORE_ID)%`, which the kernel resolves at runtime so they never reach the cache.
  Add empty placeholders to `.env` and tell the user to fill `.env.local`:

  ```dotenv
  LEMON_SQUEEZY_API_KEY=
  LEMON_SQUEEZY_WEBHOOK_SECRET=
  LEMON_SQUEEZY_STORE_ID=
  ```
- `features` defaults are what a subscriber gets **without a paying plan**. Make them the free tier.
  Paid plans override them (section 4). The full feature API is in
  [references/plan-features.md](references/plan-features.md).

The webhook endpoint is Symfony's webhook controller. Import its route once:

```yaml
# config/routes/webhook.yaml
webhook:
    resource: '@FrameworkBundle/Resources/config/routing/webhook.php'
    prefix: /webhook
```

That serves `POST /webhook/lemon_squeezy`. `LoginExtension::defaultFormLoginConfig()` makes that path
public; the request is authenticated by its signature, not a session. With another prefix, an older
platform version or a `security` config built without the helper, webhooks get a 302 to the login
page. Make the path public before the catch-all:

```php
// config/packages/security.php, in the array passed to LoginExtension::defaultFormLoginConfig()
['path' => '^/webhook', 'roles' => ['PUBLIC_ACCESS']],
```

Then the tables:

```bash
bin/console cache:clear
bin/console doctrine:migrations:diff     # saas_plan, saas_subscription, saas_subscription_log,
bin/console doctrine:migrations:migrate -n   # saas_plan_feature, saas_trial, webhook_event_log
bin/console doctrine:schema:validate
```

## 4. Plans

A `Plan` has `name`, `planId` (unique), `price` (integer, minor units: 900 is 9.00), `description`,
`trialDuration` (`?DateInterval`), `default` and `active`.

**Paid plans come from LemonSqueezy.** The `planId` is the LemonSqueezy **variant id**; checkout and
webhooks match on it. With the env vars set:

```bash
bin/console saas:sync-plan    # creates or updates one Plan per variant in the store
```

It sets name, description, price and planId. Set `trialDuration`, `default` and `active` yourself
afterwards (a migration, fixture or admin page); a re-sync does not touch them.

**The free plan is created by the app.** The platform recognises it by shape: price `0` **and**
planId `'0'` (`Plan::isFree()`, `PlanRepositoryInterface::findFree()`). Expired trials and
downgrades land on it, and they throw `NoFreePlanConfiguredException` without it. Create it in a
migration or a one-off command:

```php
$free = (new Plan())->setName('Free')->setPlanId('0')->setPrice(0)->setDefault(true);
$entityManager->persist($free);
$entityManager->flush();
```

Mark one plan `default` (`findDefault()` falls back to the cheapest active plan). Hide a plan from
new buyers with `setActive(false)`; existing subscribers keep it.

**Per-plan feature values** override the `saas.features` defaults:

```php
use SolidWorx\Platform\SaasBundle\Feature\PlanFeatureManager;

$features->setFeature($pro, 'max_projects', 50);
$features->setFeature($business, 'max_projects', -1);   // -1 = unlimited
$features->setFeature($pro, 'api_access', true);
```

Values are type-checked against the feature's `type` and cached; `setFeature()` / `removeFeature()`
clear the cache for you. Put these in a migration or a seeding command so every environment gets
them.

## 5. Subscriptions

One subscriber has one `Subscription`; read it with
`SubscriptionManager::getSubscriptionFor($subscriber)` (`null` when there is none). Statuses
(`SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus`): `PENDING` (created, not paid yet),
`TRIAL`, `ACTIVE`, `CANCELLED` (paid until the end date), `PAST_DUE`, `UNPAID`, `PAUSED`, `EXPIRED`,
`INACTIVE`.

A subscriber with **no** subscription simply gets the feature defaults, so you do not need to create
one at signup for a free tier. Create it when it starts to matter, through the manager:

```php
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;

$subscription = $subscriptions->getSubscriptionFor($user)
    ?? $subscriptions->createSubscription($user, $plan);   // PENDING, saved
```

`createSubscription()` accepts a `Plan`, its ULID or its `planId` string, and throws
`InvalidPlanException` for an unknown one. Then, depending on the plan:

| Plan | Call | Result |
|---|---|---|
| Free | `$subscriptions->activate($subscription)` | `ACTIVE`, ends in 100 years |
| Has a trial, no card needed | `startTrial()` + `TrialManager::createTrial()` (section 8) | `TRIAL` until the trial ends |
| Paid | Checkout (section 6) | Stays `PENDING` until the webhook says otherwise |

With a tenant subscriber, create it when the workspace is created:

```php
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\TenantCreatedEvent;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class StartWorkspaceOnFreePlan
{
    public function __construct(private SubscriptionManager $subscriptions, private PlanRepositoryInterface $plans) {}

    public function __invoke(TenantCreatedEvent $event): void
    {
        $tenant = $event->getTenant();
        $free = $this->plans->findFree();

        if (! $tenant instanceof SubscribableInterface || $free === null) {
            return;
        }

        $this->subscriptions->activate($this->subscriptions->createSubscription($tenant, $free));
    }
}
```

Never set the status or the end date by hand on a paid subscription. The webhook owns them.

## 6. Checkout

The buyer clicks a plan, the app asks LemonSqueezy for a checkout URL and redirects. The URL carries
the subscription's ULID as custom data; that is how the webhook finds the subscription later.
**Always** create checkouts through `SubscriptionManager::getCheckoutUrl()`: a checkout link copied
from the LemonSqueezy dashboard has no subscription id, and its webhooks are rejected.

`getCheckoutUrl()` reads the variant from `$subscription->getPlan()`. Set the wanted plan **in
memory only** and put the old one back, so the local plan changes only when the payment is
confirmed by the webhook:

```php
namespace App\Controller;

use App\Entity\User;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Integration\Options;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use SolidWorx\Platform\SaasBundle\Trial\TrialManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

#[IsGranted('IS_AUTHENTICATED')]
final class BillingController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionManager $subscriptions,
        private readonly PlanRepositoryInterface $plans,
        private readonly TrialManagerInterface $trials,
    ) {}

    #[Route('/billing', name: 'app_billing')]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('billing/index.html.twig', [
            'plans' => $this->plans->findAllOrdered(),
            'subscription' => $this->subscriptions->getSubscriptionFor($user),
        ]);
    }

    #[Route('/billing/checkout/{planId}', name: 'app_billing_checkout', methods: ['POST'])]
    public function checkout(string $planId, Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('checkout', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $plan = $this->plans->find($planId);   // a string is looked up by planId
        if (! $plan instanceof Plan || ! $plan->isActive() || $plan->isFree()) {
            throw $this->createNotFoundException();
        }

        $subscription = $this->subscriptions->getSubscriptionFor($user)
            ?? $this->subscriptions->createSubscription($user, $plan);

        if ($subscription->isExternallyBilled() && $subscription->getStatus() === SubscriptionStatus::ACTIVE) {
            try {   // already paying: switch the provider subscription, no second checkout (section 7)
                $this->subscriptions->changeActivePlan($subscription, $plan);
                $this->addFlash('success', sprintf('You are now on %s.', $plan->getName()));
            } catch (PaymentIntegrationException | HttpClientException) {
                $this->addFlash('error', 'The plan could not be changed. Please try again.');
            }

            return $this->redirectToRoute('app_billing');
        }

        $current = $subscription->getPlan();
        $subscription->setPlan($plan);

        try {
            $url = $this->subscriptions->getCheckoutUrl($subscription, Options::new()
                ->withEmail($user->getEmail())
                // never a second trial: not after a paid subscription, not after an in-app trial
                ->withSkipTrial($subscription->isExternallyBilled() || $this->trials->userHasTrial($user)));
        } catch (PaymentIntegrationException | HttpClientException) {
            $this->addFlash('error', 'Checkout is not available right now. Please try again.');

            return $this->redirectToRoute('app_billing');
        } finally {
            $subscription->setPlan($current);
        }

        return $this->redirect($url);
    }

    #[Route('/billing/return', name: 'app_billing_return')]
    public function return(): RedirectResponse
    {
        $this->addFlash('success', 'Thanks! Your plan updates as soon as the payment is confirmed.');

        return $this->redirectToRoute('app_billing');
    }
}
```

- The return page must **not** activate anything. LemonSqueezy redirects before the webhook may have
  arrived, and the redirect can be faked. The webhook is the only thing that marks a subscription
  paid.
- `withSkipTrial(false)` lets a variant's own LemonSqueezy trial apply (card taken, first charge
  after the trial). Pass `true` when the user already had a trial or is changing plans.
- A buyer who arrived with `?aff_ref=...` is credited to that LemonSqueezy affiliate automatically;
  the platform sets a cookie and appends it to the checkout URL.
- Show the current plan on the billing page from `subscription.plan.name` and
  `subscription.status.value`, and mark `subscription.pendingPlan` when a downgrade is scheduled.

## 7. Webhooks, plan changes and the portal

In the LemonSqueezy dashboard (Settings, Webhooks): URL `https://<host>/webhook/lemon_squeezy`, a
signing secret equal to `LEMON_SQUEEZY_WEBHOOK_SECRET`, and every `subscription_*` event. The
platform verifies the `X-Signature`, then on its own:

- `subscription_created` stores LemonSqueezy's subscription id on the local subscription;
- `subscription_created` / `subscription_updated` set the status and end date, and switch the plan
  to the one whose `planId` equals the webhook's variant;
- `subscription_expired` applies a scheduled downgrade or marks it `EXPIRED`;
- every request is logged in `webhook_event_log` with credentials redacted; a rejected one is `failed` with its HTTP status in `error_message` (an unset secret gives 500).

For side effects (welcome email, receipts, analytics), listen to the platform's events instead of
parsing webhooks: `SubscriptionCreatedEvent`, `SubscriptionUpdatedEvent`, `SubscriptionCancelledEvent`,
`SubscriptionResumedEvent`, `SubscriptionExpiredEvent`, `SubscriptionPausedEvent`,
`SubscriptionUnpausedEvent`, `SubscriptionPaymentPaidEvent`, `SubscriptionPaymentFailedEvent`,
`SubscriptionPaymentRecoveredEvent`, `SubscriptionPaymentRefundedEvent` (all in
`SolidWorx\Platform\SaasBundle\Event`). Each has `$subscriptionId` (the local ULID), `$externalId`
and the LemonSqueezy payload object. Webhooks are not ordered; make listeners idempotent.

Testing webhooks, local tunnels and signing a payload by hand are in
[references/lemonsqueezy.md](references/lemonsqueezy.md).

Changing plans for a subscriber who already pays (`isExternallyBilled()` and `ACTIVE`):

| Change | Call | Effect |
|---|---|---|
| Upgrade or any paid to paid | `changeActivePlan($subscription, $plan)` | Switched now, prorated, invoiced now |
| Downgrade to free at period end | `scheduleDowngrade($subscription, $free)` | Cancelled at LemonSqueezy; stays on the paid plan until the period ends, then the free plan applies. Towards a cheaper paid plan the subscription ends `pending` on it, so the subscriber checks out again |
| Undo that | `cancelScheduledDowngrade($subscription)` | Resumed at LemonSqueezy |
| Update card, invoices, cancel | `getCustomerPortalUrl($subscription)` and redirect | LemonSqueezy's hosted portal |

`changePlan()` is only for subscriptions nobody bills yet (pending, free, local trial); on a billed
active one it throws `ActiveSubscriptionPlanChangeException`. Use `scheduleDowngrade()` only towards
the free plan; for a cheaper paid plan use `changeActivePlan()`. All of these call LemonSqueezy and
throw `PaymentIntegrationException` (or an HTTP client exception) when it refuses: catch them in the
controller and show a message. Put them behind POST routes with a CSRF token.

## 8. Trials

Two kinds, pick one per product:

- **Provider trial** (card up front): give the LemonSqueezy variant trial days, check out with
  `withSkipTrial(false)`. The webhook sets `TRIAL`, then `ACTIVE` when the first charge succeeds.
  Nothing to schedule.
- **In-app trial** (no card): set `trialDuration` on the plan and start it yourself. A user gets one
  trial ever; `TrialManager` enforces that across all their subscriptions.

```php
use SolidWorx\Platform\SaasBundle\Exception\TrialAlreadyExistsException;
use SolidWorx\Platform\SaasBundle\Trial\TrialManagerInterface;

if ($plan->getTrialDuration() !== null && ! $trials->userHasTrial($user)) {
    $subscription = $subscriptions->getSubscriptionFor($subscriber)
        ?? $subscriptions->createSubscription($subscriber, $plan);

    $entityManager->wrapInTransaction(function () use ($subscriptions, $trials, $subscription, $user): void {
        $subscriptions->startTrial($subscription);        // TRIAL, ends now + trialDuration
        $trials->createTrial($user, $subscription);       // throws TrialAlreadyExistsException on a race
    });
}
```

`startTrial($subscription, $endDate)` takes an explicit end date instead, and throws
`TrialConfigurationException` when neither is set. An in-app trial does not end by itself; schedule
the platform command that moves lapsed ones onto the free plan:

```bash
bin/console saas:trial:downgrade-expired --dry-run   # what would change
bin/console saas:trial:downgrade-expired             # exit 1 if any failed (no free plan, ...)
```

Run it hourly from cron, or from Symfony Scheduler with
`RecurringMessage::every('1 hour', new RunCommandMessage('saas:trial:downgrade-expired'))`. It skips
trials LemonSqueezy runs. To email the user, listen to
`SolidWorx\Platform\SaasBundle\Event\TrialDowngradedEvent` (`$event->subscription`). To convert a
trial before it ends, send the user through checkout (section 6).

## 9. Limits, feature flags and paywalls

Check limits through `SolidWorx\Platform\PlatformBundle\Feature\FeatureGate`, the `FEATURE_*`
voter or the Twig `feature_*` functions. They resolve the subscriber's plan, fall back to the
`saas.features` defaults, and keep working if the SaaS bundle is removed.

```php
if (! $this->features->canUse('max_projects', $projects->countFor($user), $user)) {
    $this->addFlash('warning', 'Your plan allows no more projects.');
    return $this->redirectToRoute('app_billing');
}
```

```twig
{% if feature_enabled('api_access', app.user) %} ... {% endif %}
```

The subscriber argument is optional only after you register a `SubscriberResolver`; without one the
gate checks the **defaults** for everyone. The resolver for a user or a tenant subscriber, the
voter, every method and the Twig functions are in
[references/plan-features.md](references/plan-features.md). Enforce a limit where the thing is
created (controller, API processor, command), not only by hiding a button.

The plan counts only while the subscription is `ACTIVE`, `TRIAL`, `CANCELLED` (until its end date)
or `PAST_DUE`. `PENDING`, `EXPIRED`, `PAUSED`, `UNPAID` and `INACTIVE` get the defaults. So an
unpaid checkout or a lapsed subscription already loses paid limits; do not add your own status check
for that. Add one only for a **hard paywall** (the whole app is closed until they pay): a
`kernel.request` listener that redirects to `app_billing` when
`getSubscriptionFor()?->grantsPlanFeatures(new \DateTimeImmutable())` is not true, skipping the billing,
checkout, return, logout and `/webhook` routes and the profiler.

## Caveats

- **One subscription per subscriber.** Reuse it for every later checkout; do not create a second
  row, `getSubscriptionFor()` would return either.
- **Test mode and live mode** have different stores, variants and webhook secrets. Re-run
  `saas:sync-plan` against the live store before launch and update `LEMON_SQUEEZY_*`.
- **Messenger.** If `ConsumeRemoteEventMessage` is routed to an async transport, webhooks are
  handled by the worker. That works, but the worker must be running for plans to update.
- **Tenant subscriber plus `TenantAwareInterface`.** The SaaS entities are not tenant-aware; do not
  make them so. Look subscriptions up by subscriber.

## Troubleshooting

For an error message, a webhook status code or "paid but still on Free", read the table in
[references/troubleshooting.md](references/troubleshooting.md).

## Before you say it is done

1. `SolidWorxPlatformSaasBundle` is registered; `saas:` is a root key with `subscriptions.entity`,
   `trial.user_entity` and an existing `payment.return_route`; no secrets in committed files.
2. The subscriber implements `SubscribableInterface`, the user `TrialUserInterface`;
   `bin/console doctrine:schema:validate` and `bin/console lint:container` pass.
3. `config/routes/webhook.yaml` exists and `bin/console debug:router _webhook_controller` shows
   `/webhook/{type}`, reachable without signing in.
4. A free plan (price 0, planId `'0'`) exists if the app has trials or downgrades; paid plans have
   the LemonSqueezy variant id as `planId`.
5. Checkout goes through `SubscriptionManager::getCheckoutUrl()`; only the webhook and
   `SubscriptionManager`'s plan-change calls mark a subscription active or change a paid plan.
   Every route the samples redirect to exists (`bin/console debug:router`).
6. Every limit the user asked for is checked where the thing is created, with the subscriber passed
   or a `SubscriberResolver` registered, and defaults are the free tier.
7. In-app trials: `saas:trial:downgrade-expired` is scheduled.
8. `bin/console cache:clear` passes and the app's tests still pass.
