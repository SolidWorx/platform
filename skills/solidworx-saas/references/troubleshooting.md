# Troubleshooting SaaS billing

Section numbers refer to `SKILL.md`.

| Symptom | Cause and fix |
|---|---|
| "The subscription entity must implement ...SubscribableInterface" | `saas.doctrine.subscriptions.entity` names the subscriber; add the interface to it (section 2). |
| Config error about `trial` / `user_entity` | It is required: `saas.doctrine.trial.user_entity: App\Entity\User` and `TrialUserInterface` on that class. |
| `Route "..." does not exist` when checking out | `saas.payment.return_route` names a missing route. |
| `PaymentIntegrationException: No payment integration is enabled` | `saas.integration.lemon_squeezy.enabled` is false. |
| Webhook returns 500 "webhook secret is not configured" | `LEMON_SQUEEZY_WEBHOOK_SECRET` is empty. Set it to the signing secret of the webhook in LemonSqueezy. |
| Webhook returns 401 | Secret mismatch between LemonSqueezy and `LEMON_SQUEEZY_WEBHOOK_SECRET`, or a proxy altered the body. |
| Webhook returns 400 "does not contain required fields" | The checkout was not created by `getCheckoutUrl()`, so it has no `subscription_id` custom data. |
| Webhook 404, or 302 to the login page | Route not imported, or `access_control` blocks `^/webhook` (section 3). |
| Paid but the plan did not change | No local `Plan` with that variant as `planId` (a warning is logged): run `saas:sync-plan`. |
| Paid user still gets default limits | Status is `PENDING`: the webhook has not arrived. Check `webhook_event_log` and the LemonSqueezy webhook log. |
| Every user gets the defaults | No `SubscriberResolver` and no subscriber argument passed (section 9). |
| `NoFreePlanConfiguredException` | Create the free plan: price 0, planId `'0'`, active. |
| `ActiveSubscriptionPlanChangeException` | Use `changeActivePlan()` for a billed active subscription. |
| `saas:sync-plan` creates nothing | Wrong `LEMON_SQUEEZY_STORE_ID`, or the API key is for another store / mode. |
| Webhook returns 202 but nothing changes | The event is for a LemonSqueezy subscription that is no longer linked (an older one, or one cancelled by a downgrade to free) and is ignored on purpose. Check `subscription_id` on the local row. |
| A failed webhook | `webhook_event_log` rows with status `failed` carry the HTTP status or exception in `error_message`. |
