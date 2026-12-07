# Moving existing users onto the platform's User model

Read this when the app already has a `user` table with rows in it and its `id` is not a ULID
(usually an auto-increment integer from `make:user`). The platform's `User` model has a ULID id that
the app cannot change, so every existing user needs a new id.

Get the user's go-ahead first, and say plainly what it costs:

- The change cannot be undone by Doctrine. Restoring a backup is the only way back.
- Every user is signed out once: sessions and remember-me cookies hold the old ids.
- Anything outside the database that stores numeric user ids (another service, an export, URLs with
  `/users/42`) breaks. If something does, keep the old id in a `legacy_id` column.

## Write the migration by hand

`doctrine:migrations:diff` cannot do this: it would try to change the column type in place, which
fails on the existing integers and on the new required columns. Write one migration that:

1. Creates the new table with the platform's columns (generate the DDL from the mapping with
   `doctrine:schema:update --dump-sql` and copy it, so it matches what Doctrine expects).
2. Reads every old row and inserts it with a new ULID. Bind the id through Doctrine's `ulid` type
   so it is stored in the format Doctrine reads back:

   ```php
   use Symfony\Bridge\Doctrine\Types\UlidType;
   use Symfony\Component\Uid\Ulid;

   $this->connection->insert('users_new', [
       'id' => new Ulid(),
       'email' => $row['email'],
       'password' => $row['password'],
       'roles' => $row['roles'],
       'enabled' => true,
       'verified' => true,
       // ...the app's own columns: company_id, api_token, ...
   ], ['id' => UlidType::NAME, 'enabled' => 'boolean', 'verified' => 'boolean']);
   ```

   An id written as raw bytes or a plain string in the wrong format lets the user sign in and then
   drops the session on the next request ("Username could not be found").
3. Sets `enabled` and `verified` to true for existing users. The platform refuses a disabled user on
   every firewall, the API included, so leaving them false locks everyone out.
4. Copies `password` unchanged. The platform hashes with `auto`, which still verifies bcrypt and
   argon hashes.
5. Repoints every foreign key that references the old user id. Keep a map of old id to new ULID
   while copying, and update each referencing table from it.
6. Drops the old table and renames the new one, keeping the table name the entity maps to.
7. Throws `IrreversibleMigration` in `down()`.

Table rebuilds and renames differ between SQLite, MySQL and PostgreSQL. Write the migration for the
platform the app runs in production (check `DATABASE_URL` in `.env.local` and the deploy config), and
make it abort on any other with `$this->abortIf()`.

## Test it on a copy

Run the migration against a copy of the database, never the live one, until it works:

- copy the SQLite file, or restore a dump into a scratch database, and point `DATABASE_URL` at it;
- run `doctrine:migrations:migrate`, then `doctrine:schema:validate`;
- sign in as one migrated user and load a second page, to prove the session survives;
- if the app has an API firewall, call it with an existing token.

Then hand the migration to the user to run on the real database after they take a backup.
