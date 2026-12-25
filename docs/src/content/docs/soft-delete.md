---
title: "Soft delete and trash"
description: "Make deleting safe: soft-deletable entities leave normal queries but can be restored, with a trash screen and a purge command."
---

A soft-deletable entity is not removed from the database when it is deleted. It is marked with the
time and the user, hidden from every normal query, and can be restored until the purge command
deletes it for good. Entities that do not opt in behave exactly as before.

## Make an entity soft-deletable

```php
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableTrait;

#[ORM\Entity(repositoryClass: ClientRepository::class)]
class Client implements SoftDeletableInterface
{
    use SoftDeletableTrait;
}
```

Soft delete is built on [Gedmo's SoftDeleteable and Blameable extensions](https://github.com/doctrine-extensions/DoctrineExtensions),
which the platform registers for every entity that implements `SoftDeletableInterface`. You do not
add the `#[Gedmo\SoftDeleteable]` attribute yourself, and you do not configure Gedmo. `deleted_by` is
the signed-in user, or empty when nobody is signed in (a command or a worker).

The trait adds two nullable columns, `deleted_at` (a UTC immutable date) and `deleted_by` (the
user). They work on PostgreSQL, MySQL/MariaDB and SQLite. Generate a migration for them as usual.

## What changes

- `$entityManager->remove($client)` and the repository's `remove()` soft-delete: the row is kept and
  `deleted_at` and `deleted_by` are set. Removing an entity that is already in the trash deletes it
  for real.
- A Doctrine filter hides trashed rows from `find()`, repositories and the query builder. It is on
  by default, and it works together with the tenant filter: both apply, so a trashed row of another
  tenant is never visible, not even with `withTrashed()`.
- Extend `SolidWorx\Platform\PlatformBundle\Repository\EntityRepository` to get the helpers:

```php
$repository->withTrashed();   // live and trashed rows, as a query builder
$repository->onlyTrashed();   // trashed rows only
$repository->restore($client);
$repository->forceRemove($client); // deletes the row for real
```

Do not put `cascade: ['remove']` on a relation to a soft-deletable entity: cascaded removals are
real deletes.

## Events

| Event                    | When                                              |
|--------------------------|---------------------------------------------------|
| `EntitySoftDeletedEvent` | An entity was moved to the trash                  |
| `EntityRestoredEvent`    | An entity was restored                            |
| `EntityPurgedEvent`      | An entity was deleted for good                    |

They are dispatched after the flush succeeded, never for a flush that was rolled back, so an
application can use them for an audit log.

## The trash

Mark the entities the trash lists with the `#[Trashable]` attribute. The entity must implement
`SoftDeletableInterface`, or the platform throws an exception when it reads the types. An entity
without the attribute is still soft-deleted, but the trash does not list it and the purge command
does not delete it.

```php
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;

#[ORM\Entity]
#[Trashable(label: 'client.plural', icon: 'tabler:users', retentionDays: 90)]
class Client implements SoftDeletableInterface
{
    use SoftDeletableTrait;
}
```

`label` is required and is translated by the application. `icon` (`tabler:trash`),
`displayProperty` (`name`), `restoreAttribute`, `purgeAttribute` and `retentionDays` are optional.
Without `retentionDays` a type uses the default in `platform.yaml`:

```yaml
platform:
    soft_delete:
        retention_days: 30
```

The platform reads the attribute from Doctrine's mapped classes the first time the trash or the
purge command needs it.

Put the component on any page:

```twig
<twig:Platform:Trash />
<twig:Platform:Trash type="app_entity_client" />
```

It lists the trashed items of the tenant in scope by type, with the date and who deleted them.
**Restore** and **Delete permanently** are shown only when the voter allows them for that item.
`restoreAttribute` and `purgeAttribute` name the voter attributes (`TRASH_RESTORE` and
`TRASH_PURGE` by default). The built-in voter allows the manager role of the tenant (`admin` by
default) and above, or `ROLE_ADMIN` without multi-tenancy. Both actions check a CSRF token and the
tenant of the item.

## Purging

```bash
php bin/console platform:trash:purge --dry-run
php bin/console platform:trash:purge --type=app_entity_client
```

The command deletes items that have been in the trash longer than their retention. Tenant-aware
types are purged tenant by tenant. `--dry-run` shows what would be deleted. Schedule it daily.
