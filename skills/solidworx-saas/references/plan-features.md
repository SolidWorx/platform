# Plan features: limits and flags

Read this when the user wants a per-plan limit ("max 3 projects on Free"), an on/off feature
("API access on Pro"), or an upgrade prompt.

## Define

```yaml
# platform.yaml (root-level saas key)
saas:
    features:
        max_projects:  { type: integer, default: 3,       description: 'Projects per account' }
        api_access:    { type: boolean, default: false,   description: 'REST API' }
        support_level: { type: string,  default: 'email', description: 'Support channel' }
        integrations:  { type: array,   default: [],      description: 'Allowed integrations' }
```

`type` is `boolean`, `integer`, `string` or `array`. For integers `-1` means unlimited. The default
is what a subscriber without a granting subscription gets, so make it the free tier. Per-plan values
go in the database with `PlanFeatureManager::setFeature($plan, $key, $value)`; see SKILL.md section 4.

A key used in code but missing from `saas.features` throws
`SolidWorx\Platform\SaasBundle\Exception\UndefinedFeatureException` from `FeatureGate` and the Twig
functions; the `FEATURE_*` voter denies it instead. Add the key to `saas.features` before using it
anywhere, and keep the names in one place, such as class constants.

## Who is checked: the subscriber resolver

Every check takes an optional subscriber (`SubscribableInterface`). Without one the gate asks
`SolidWorx\Platform\PlatformBundle\Feature\SubscriberResolver`, whose default returns `null`, which
means **the defaults for everyone**. Either always pass the subscriber, or register a resolver once.

User pays:

```php
namespace App\Billing;

use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Feature\SubscriberResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(SubscriberResolver::class)]
final readonly class CurrentUserSubscriberResolver implements SubscriberResolver
{
    public function __construct(private Security $security) {}

    public function resolve(): ?SubscribableInterface
    {
        $user = $this->security->getUser();

        return $user instanceof SubscribableInterface ? $user : null;
    }
}
```

Workspace pays (multi-tenancy, the app's `Tenant` implements `SubscribableInterface`):

```php
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;

#[AsAlias(SubscriberResolver::class)]
final readonly class CurrentTenantSubscriberResolver implements SubscriberResolver
{
    public function __construct(private TenantContext $context, private EntityManagerInterface $entityManager) {}

    public function resolve(): ?SubscribableInterface
    {
        $id = $this->context->getTenantId();

        return $id === null ? null : $this->entityManager->find(Tenant::class, $id);
    }
}
```

In commands and workers there is no signed-in user or tenant in scope: pass the subscriber
explicitly there.

## Check in PHP

Depend on `SolidWorx\Platform\PlatformBundle\Feature\FeatureGate`:

| Method | Returns |
|---|---|
| `resolve(string $key, ?SubscribableInterface $for = null)` | `FeatureValue` (`->value`, `->asInt()`, `->asBool()`, `->asString()`, `->asArray()`, `->isUnlimited()`) |
| `isEnabled($key, $for = null)` | `bool`: true, non-zero, non-empty |
| `canUse($key, int $currentUsage = 0, $for = null)` | `bool`: `currentUsage` is below the limit (or unlimited) |
| `remaining($key, int $currentUsage = 0, $for = null)` | `?int`, `null` when unlimited |
| `upgradeOptions($key)` | `UpgradeOptions`: `->plans` (each has `id`, `name`), `->isEmpty()` |

`canUse()` answers "may I add one more?": with a limit of 3 and 3 existing, it is false. Pass the
count **before** creating the new thing.

```php
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;

public function __construct(private FeatureGate $features) {}

if (! $this->features->canUse('max_projects', $this->projects->countFor($user), $user)) {
    $plans = $this->features->upgradeOptions('max_projects')->plans;
    // tell the user, link to the billing page
}
```

## Check with the voter

Any attribute starting with `FEATURE_` is voted on; the rest, lowercased, is the key.

```php
#[IsGranted('FEATURE_API_ACCESS', subject: 'user')]
public function api(#[CurrentUser] User $user): Response

$this->isGranted('FEATURE_MAX_PROJECTS', ['subscriber' => $user, 'usage' => $count]);
```

The voter abstains without a subject, so always give one.

## Check in Twig

| Function | Returns |
|---|---|
| `feature_enabled(key, for = null)` | bool |
| `feature_can_use(key, usage = 0, for = null)` | bool |
| `feature_remaining(key, usage = 0, for = null)` | int or null |
| `feature_unlimited(key, for = null)` | bool |
| `feature_upgrade(key)` | `UpgradeOptions` |

```twig
{% if feature_can_use('max_projects', projects|length, app.user) %}
    <a class="btn btn-primary" href="{{ path('app_project_new') }}">New project</a>
{% else %}
    {% set upgrade = feature_upgrade('max_projects') %}
    <a class="btn btn-outline-primary" href="{{ path('app_billing') }}">
        Upgrade{% if not upgrade.empty %} to {{ upgrade.plans|first.name }}{% endif %}
    </a>
{% endif %}
```

There is no Twig function for the raw value; resolve it in the controller and pass it in.

## Which plan counts

The subscriber's plan applies while the subscription is `ACTIVE`, `TRIAL`, `CANCELLED` (until its
end date) or `PAST_DUE` (`Subscription::grantsPlanFeatures()`). A trial also stops at its end date. Otherwise, and with no
subscription, the defaults apply. Values are cached per plan in `cache.app`; after editing
`saas_plan_feature` rows by hand run `bin/console cache:pool:clear cache.app`.

## Plan-level checks

For admin screens or a pricing table, `SolidWorx\Platform\SaasBundle\Feature\PlanFeatureManager`
works on a `Plan`: `getFeature($plan, $key)`, `hasFeature()`, `canUse($plan, $key, $usage)`,
`getAllFeatures($plan)`, `getAvailableFeatures()` (the config), `findPlansWithFeature($key)`.
