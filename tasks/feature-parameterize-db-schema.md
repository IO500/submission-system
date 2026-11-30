# Feature: Parameterize `TABLE_SCHEMA` (replace hardcoded `'io500_db'`)

**Branch:** `parameterize-db-schema`

## Goal
Remove hardcoded `TABLE_SCHEMA = 'io500_db'` from controllers and instead
read the active database name from the CakePHP connection configuration
(`config/app_local.php`). Today these controllers will silently lie when
pointed at any other database (e.g. `io500_db_shadow`, which is what
`app_local.php` actually points at by default).

## Affected sites
1. `src/Controller/ListingsController.php:145` — inside `add()`, checks
   whether the previous release's table exists.
2. `src/Controller/ReleasesController.php:323` — inside `synchronize()`,
   checks whether the `listings_submissions` view exists.
3. `src/Controller/ReleasesController.php:341` — inside `synchronize()`,
   lists all `list_*` tables to build the union view.
4. `src/Controller/ReleasesController.php:392` — inside
   `synchronize_broken()`. Dead-ish code but fix for consistency so it
   doesn't bite if re-enabled.

## Approach
At each site:
```php
$database = $connection->config()['database'];

$found = $connection->execute(
    "SELECT COUNT(TABLE_NAME) AS total
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = :schema
       AND TABLE_NAME  = :table",
    ['schema' => $database, 'table' => $previous_table]
)->fetch('assoc')['total'];
```
Use named bind params; same shape for the `LIKE 'list\_%'` variant
(`TABLE_NAME LIKE :prefix` with `'list\_%'` bound).

## Steps
- [ ] `ListingsController.php:145` — get `$database` from
      `$connection->config()['database']`; convert the query to bound
      params for both `TABLE_SCHEMA` and `TABLE_NAME`.
- [ ] `ReleasesController.php:323` — same treatment; the table name
      `'listings_submissions'` can also be bound for consistency.
- [ ] `ReleasesController.php:341` — same; bind `TABLE_SCHEMA` and the
      `LIKE 'list\_%'` prefix.
- [ ] `ReleasesController.php:392` — same as :323.
- [ ] Sanity-check that no other file under `src/` or `templates/` still
      contains the literal `'io500_db'`.
- [ ] Verify (no DB queries — exercise via UI, on shadow DB only):
    - [ ] `Releases → synchronize` runs cleanly and the
          `listings_submissions` view is (re)created.
    - [ ] Building a new list (which exercises the `add()` path) still
          falls back to historical when the previous table is missing.

## Out of scope
- Fixing the unrelated SQL-injection risk at
  `ListingsController.php:146` where `$previous_table` is concatenated
  into the query. This branch will incidentally remove that interpolation
  for the new bind-param version of that query, but I won't audit other
  call sites for similar issues unless asked.
- Touching tests or running DB queries against `io500_db` (shadow only,
  ask first).

## Review
_To be filled after implementation._
