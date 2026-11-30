# Submission System — CakePHP 5 upgrade + restyle plan (review-hardened v2)

Status (2026-11-25): **Phases 1-5 done, uncommitted, branch `cakephp5-compat-check`.**
Cake 5.3.7 + cakedc/users 16.0.4 installed in `vendor/`; `bin/cake version` and command
discovery boot clean; `php tests/smoke-cake5-auth.php` passes; PHPUnit 11 runs against a
throwaway local MySQL (`bin/test-db.sh`) and **register/login round-trip with the PII
encryption intact** (`tests/TestCase/Auth/EncryptedEmailAuthTest.php`), as does the
release-time runtime DDL (`tests/TestCase/Database/RuntimeTableDdlTest.php`).
**The shared database was only ever read**: one `mysqldump --no-data` for
`tests/schema.sql` plus a `phinxlog` dump. No migration, no DDL, no writes.
Phases 6-8 status per the phase list below.
This v2 folds in two adversarial reviews (framework-migration lens + data-safety lens).

## Objective
Upgrade `submission-system/` (submission.io500.org — the authenticated admin/submission
tool) from CakePHP 4.5.4 to **5.3.6** (the exact version the public website runs),
drop bugsnag, migrate the auth stack, then restyle to the website's design system.

## HARD CONSTRAINTS
- **No database changes. No migrations run.** Anything that would change schema or run a
  migration STOPS for explicit approval.
- **There is NO CI** (`.github/` has only templates — no workflows). Do not rely on
  "pausing CI." The real write-vector is a **human/deploy running `bin/cake migrations
  migrate` or `composer install` against the prod checkout**. Guard against that, below.
- The dangerous connection is **`default`**, and it is **DB-name-dependent, not
  host-dependent**: in this checkout `default` = `io500_db_test` **on the production host
  `mysql.io500.org`**; on prod it will be `io500_db`. Every DDL/migrate/schema command
  hits whatever `default` resolves to.
- **Mechanical guard (add before any write-capable step):** refuse to run any
  `migrations`/`bake`/DDL command unless `ConnectionManager::get('default')`'s database
  name is on a shadow allow-list AND host ≠ `mysql.io500.org`. Prose is not enough.
- Shadow/test only; treat the shared DB as production (this app WRITES what the public
  site READS). No commit, no push. Manual cutover.
- Keep bugsnag out (no Cake 5 release).

## Pre-flight GATES (must clear before any install/migrate/test that can write)
1. **Verified prod backup + tested restore** of `io500_db` (schema+data), plus a
   snapshot/rollback of `vendor/` + `composer.lock` to the working 4.5.4 set, and a
   written revert of `config/app_local.php` / `webroot/`.
2. **Read-only migration audit:** `SELECT version FROM phinxlog` vs `config/Migrations/*`.
   Known divergence: `20260513120000_AddChecklistToReleases` (adds `releases.checklist`)
   is **absent from `schema-dump-default.lock`** → `migrations migrate` WOULD `ALTER
   TABLE releases`. So migrate is **not** a no-op. Every pending migration is
   approval-gated. Also resolve the untracked `20260514045655_CheckSchema` (empty
   up/down) + the 155 KB `schema-dump-default.lock` (aborted migrations-5 setup;
   `phinxlog` is not in the dump, so the lock alone cannot prove sync). HARD BLOCKER.
3. **Test/shadow DB physically off the prod host:** put the `test` connection on a
   separate/local, disposable DB whose name ends `_test`/`_shadow` and host ≠
   `mysql.io500.org`, with a runtime assertion. PHPUnit fixtures **truncate/recreate**
   tables every run — pointing `test` at `io500_db_test` on `mysql.io500.org` (as the
   old plan said) risks wiping a prod-adjacent DB, and one typo truncates prod.
4. **cakedc/users v9→v16 schema delta, assessed statically (no migrations run):** after a
   **shadow-only** `composer install` of v16, read-only diff
   `vendor/cakedc/users/config/Migrations/*`, its schema/`UsersTable::initialize()`
   defaults, and `config/users.php` fields — against `schema-dump-default.lock` and the
   v9 vendor migrations. Prod `users` has the v9 custom columns and **no
   social_accounts / no webauthn-credentials table**; v16 (passkey era) likely expects
   new tables/columns. **Any added table/column/rename = STOP for approval.** Never run
   cakedc's own migrations against `default`.
5. Keep `DEBUG=false` on prod so DebugKit never creates its tables on `default`. Confirm
   `composer post-install-cmd` (`Installer::postInstall`) stays migrate-free.
6. Secrets hygiene: `config/app_local.php` holds live prod MySQL + SMTP credentials in
   cleartext — never copy into shadow artifacts, logs, screenshots, or commits.

## Resolved dependency set (dry-run, cakephp pinned 5.3.6 → exit 0)
7 installs, 94 updates, 7 removals.

| Package | 4.x now | 5.x target | Notes |
|---|---|---|---|
| cakephp/cakephp | 4.5.4 | **5.3.6** | pinned to match website |
| **cakedc/users** | 9.3.1 | **16.0.4** | v9→v16 — the dominant surface |
| cakephp/authentication | 2.10.2 | 3.3.7 | v2→v3 |
| cakephp/authorization | 2.4.0 | 3.5.3 | v2→v3 |
| dereuromark/cakephp-tinyauth | 3.2.0 | 5.3.2 | **transitive only — NOT used for auth here** |
| dereuromark/cakephp-tools | 2.6.1 | 3.13.0 | + cakephp-shim |
| josegonzalez/cakephp-upload | 6.0.0 | 8.1.1 | flysystem 2→3 |
| cakephp/migrations | 3.9.0 | 5.2.6 | phinx removed (builder API retained) |
| friendsofcake/cakephp-csvview | 4.1.0 | 5.1.0 | |
| bugsnag (both pkgs) | — | **REMOVED** | no Cake 5 release |
| bake / debug_kit / codesniffer / phpunit (dev) | 4.x / 9 | 3.7.1 / 5.2.4 / 5.3.2 / 11.5 | bake held at 3.7 (3.8 needs 5.4) |

## AUTH STACK — corrected & concretized (was the plan's biggest error)
**Permissions are CakeDC/Auth SimpleRbac, NOT tinyauth.** No `acl.ini`/`AuthUser` exists.
Authorization lives in `config/permissions.php` under `CakeDC/Auth.permissions`, with
live rule objects (`\CakeDC\Auth\Rbac\Rules\Owner`) and an inline `allowed($user,$role,$request)`
closure. The app implements **no** auth service/middleware itself — it relies on CakeDC's
loaders (`MiddlewareQueueLoader`, `AuthenticationServiceLoader`, `AuthorizationServiceLoader`)
wired via `config/users.php`. Migration work items:

Concrete breakages to fix (all confirmed in code):
- `src/Model/Table/UsersTable.php` type-hints `Cake\ORM\Query` in `beforeFind()` — split
  in Cake 5; must be `Cake\ORM\Query\SelectQuery`. Fatal on every user lookup (login/register).
- `config/users.php` sets `passwordHasher => \Cake\Auth\DefaultPasswordHasher` — the entire
  `Cake\Auth\*` namespace is removed in Cake 5 → `Authentication\PasswordHasher\DefaultPasswordHasher`
  (verify the key CakeDC v16 expects).
- `src/Authentication/Resolver/EncryptedEmailOrmResolver.php` overrides `find(array,$type)`
  — verify authentication v3's `ResolverInterface::find()` signature; this is the ONLY
  thing translating login `email` → `email_hash`. If it silently stops matching, every
  login fails.
- Custom `UsersTable` reads/writes CakeDC internal `$this->isValidateEmail` and uses the
  `cake_d_c/users` translation domain — verify both still exist in v16 (else duplicate
  accounts / false "email exists").
- `config/users.php` Auth tree (Authenticators/Identifiers/resolver) + the
  `Application::bootstrap()` mutation of `Auth.Identifiers`/`Auth.Authenticators` are v2/v9
  shaped — do a **key-by-key diff** against v16's default `config/users.php` +
  authentication/authorization v3, not a "reconcile" bullet. Verify the loader classes
  still exist / are still the recommended path (v16 may push app-provided
  `getAuthenticationService()` + explicit middleware). CSRF middleware is commented out
  (`Application.php:146-148`) — re-confirm CakeDC forms still post without it.
- CakeDC template overrides `templates/plugin/CakeDC/Users/Users/{login,profile,
  change_password,resend_token_validation}.php` + email templates must be **re-synced to
  v16 markup in Phase 3 (functional)**, not Phase 7 (restyle) — stale overrides can drop
  2FA/reCAPTCHA fields. `AppView` loads `CakeDC/Users.AuthLink` — verify it exists in v16.
- Port `config/permissions.php`: RBAC array format, `Rules\Owner` constructor/namespace,
  and the `allowed` callable's `$user` contract (changed with authorization v3 identities).

### PII / email encryption (was entirely missing — data-corruption risk)
`UsersTable` AES-256-encrypts `email/first_name/last_name` and derives `email_hash`
(HMAC-SHA256) for lookups, keyed by env `EMAIL_ENCRYPTION_KEY`. It works ONLY because
`Application::pluginBootstrap()` **re-applies** the App `UsersTable` after CakeDC's
bootstrap overwrites it — a hook that depends on cakedc v9 internals. Under v16:
- If v16 registers Users differently, the override silently stops → **plaintext PII /
  wrong `email_hash` written to the shared DB**, and/or **all logins break**. Expect to
  rework `pluginBootstrap`.
- The `beforeFind` rewrite (`email = ?` → `email_hash = hmac(?)`) must still fire for
  v16's identifier queries.
- A shadow DB cloned from prod is unreadable/unloginable without the **same
  `EMAIL_ENCRYPTION_KEY`**; a missing key makes writes corrupt data.
- **Gate:** after register on shadow, assert the `email` column is ciphertext (not
  plaintext) and login round-trips.

## Runtime DDL — the app itself writes schema (must be Cake-5-verified, shadow-only)
`ListingsController::create_table()/delete_table()` run `$db->execute($schema->createSql/
dropSql)` on the **`default`** connection to create/drop `list_*` tables at release time.
**API verified against 5.3.7** (2026-11-25): `TableSchema::addColumn/addConstraint/createSql/
dropSql`, `Connection::execute(string, array, array)`, `Connection::config()` and
`StatementInterface::fetch('assoc')` (used in `ListingsController:138`) all still exist with
compatible signatures. Still **only ever exercise this on the shadow DB** — it is live DDL.

## Uploads (v6→v8 / flysystem 3) vs already-persisted rows
`SubmissionsTable` has 4 upload fields with `nameCallback` + `{field-value:upload_hash}`
path templates; files live under `webroot/files/submissions/{hash}/` with `*_dir` columns
persisted, and the **public site's Config/DCL viewer fetches them**. v8's flysystem-3
adapter may resolve paths differently → existing submissions could stop resolving. Verify
`nameCallback` arg list, path placeholders, and `DefaultValidation::isSuccessfulWrite`
against real existing rows in the shadow copy. **No data backfill without approval.**

## Boot-chain checklist (reuse website playbook; expanded per review)
- `env()` bare calls: `config/bootstrap.php:151,155`, app.php, app_local.php → `use function
  Cake\Core\env;` or fully-qualify.
- `Cake\Error\ExceptionRenderer` (`config/app.php`) → `WebExceptionRenderer`.
- `_cake_core_` cache key → `_cake_translations_`.
- Remove `RequestHandler` in **both** `AppController.php:44` **and** `ErrorController.php:35`.
- `$this->addPlugin('Bugsnag')` in **both** `bootstrap()` and `bootstrapCli()`.
- `Cake\I18n\FrozenTime`/`FrozenDate` → `DateTime`/`Date` (runtime call in
  `ReleasesController:202`, plus entity docblocks).
- `->order(` → `->orderBy(` across ReleasesController, ListingsController (×3),
  SubmissionsController (×5+) — dozens of sites; easy to miss one (fails only when that
  action runs).
- `->get($id, [ ...contain... ])` array-options form removed → named args, across nearly
  every controller (Roles, Reproducibility, Listings, Questionnaires, Records, Sqls,
  Types, Status, Releases, Submissions).
- Typed `protected array $_accessible` on all 9 app entities + verify `User` (extends
  CakeDC) property types vs v16.
- FileLog `scopes` null; drop RequestHandler component; typed test `$fixtures`.

## Findings from the Phase 1-3 run (2026-11-25)
- **robthree/twofactorauth was the boot blocker.** cakedc/users 16 instantiates
  `EndroidQrCodeProvider` in its own `config/users.php`, so v1.8.2 + no `endroid/qr-code`
  = fatal on every request. Bumped to `^3.0` + added `endroid/qr-code:^6.0`
  (3 installs, 1 upgrade). v3 also made `qrcodeprovider` a **required non-null**
  `IQRCodeProvider` and `algorithm` an **enum** — the old `null` / `'sha1'` both break it.
  Side effect: QR codes now render locally instead of via v1.8's implicit
  `QRServerProvider`, so TOTP secrets stop leaving the host.
- **`EncryptedEmailOrmResolver::find()` was fatal** (predicted): authentication v3 declares
  `find(array, string): ArrayAccess|array|null`. Fixed; login lookups route through
  `email_hash` again.
- **`Users.passwordHasher` is a non-issue.** v16's own default is still the removed
  `\Cake\Auth\DefaultPasswordHasher` string and `User::getPasswordHasher()` falls back on
  `class_exists()`. Set explicitly to `\Authentication\PasswordHasher\DefaultPasswordHasher`;
  same bcrypt, existing hashes keep verifying.
- **PII override survives v16.** `Users` and `CakeDC/Users.Users` both resolve to
  `App\Model\Table\UsersTable` after `pluginBootstrap()`; `isValidateEmail` still exists
  (now `public bool`), `cake_d_c/users` domain still live, `AuthLinkHelper` still ships.
  `pluginBootstrap()` needed no rework.
- **Gate 4 answered — v16 wants 4 columns and 1 table this DB does not have.**
  `schema-dump-default.lock` `users` = id, username, email, email_hash, password, role_id,
  first_name, last_name, token, token_expires, api_token, activation_date, secret,
  secret_verified, tos_date, active, is_superuser, role, created, modified, additional_data.
  Missing vs v16: `last_login`, `lockout_time`, `login_token`, `login_token_date`, and the
  `failed_password_attempts` table (`social_accounts` also absent, but Social login is off).
  Rather than DDL, the features were turned off:
  - `Users.Login.updateLastLogin => false` — v16 defaults this **true** and runs
    `updateAll(['last_login' => now])` on every successful login → would have been
    "Unknown column 'last_login'" for every user.
  - `Configure::delete('Auth.Authenticators.OneTimeToken')` in `pluginBootstrap()` — v16
    adds a magic-link authenticator that fires on any `?token=` at `/login` and queries
    `login_token`. `OneTimeLogin.enabled` is decorative (nothing reads it).
  - Lockout needs `PasswordLockoutIdentifier`, which this app does not use — no action.
  **If the columns are ever added, revisit all three.**
- **Checked and found compatible, no change needed:** upload v8 (`nameCallback` arg list,
  `{field-value:...}`/`{DS}` placeholders and `isSuccessfulWrite` all unchanged → existing
  `webroot/files/submissions/{hash}/` rows still resolve); csvview 5 (`CsvView.Csv` still
  resolves); the 4 app migrations already extend `Migrations\AbstractMigration`;
  `CakeDC/Auth.permissions` array format and `Rules\Owner`; the CakeDC template overrides
  (login/verify/register/... carry no dropped v16 field — `verify.php` still only needs
  `$secretDataUri` + `code`); global `env()`/`h()` via the `functions.php` autoload entry.
- **`config/permissions.php` closure was latently wrong:** `RbacPolicy` passes
  `Identity::getOriginalData()` — the User **entity**, not an array — so the
  `array $user` type hint on the `resetOneTimePasswordAuthenticator` rule would TypeError.
  Widened to `array|\ArrayAccess`.
- **phpcs needed the website's fix:** phpcs 4 + the composer-installer no longer resolve
  the Slevomat sniffs from `installed_paths`, so every sniff reference errored. Added
  `--standard=vendor/cakephp/cakephp-codesniffer/CakePHP` to the `cs-check`/`cs-fix`
  scripts, as `io-500-webpage` does. It now runs: **243 errors / 135 warnings, 222
  auto-fixable** — deliberately NOT run yet, so the cosmetic diff does not drown the
  migration diff.
- `FileLog`'s `'scopes' => false` → `null` (deprecation on every boot).
- `test` connection in `config/app_local.php` is stale (`localhost`/`test_myapp`, a user
  that does not exist). The suite no longer reads it at all — see Gate 3 below.

## Findings from the Phase 5 run, on a real database (2026-11-25)
- **Gate 2 is resolved, and it was a false blocker.** `phinxlog` on the server holds
  exactly the 3 app migrations, `AddChecklistToReleases` included, and `releases.checklist`
  exists live. `migrations migrate` would therefore be a **no-op**. The 155 KB
  `config/Migrations/schema-dump-default.lock` is simply **stale**: it predates
  `releases.checklist` and contains a phantom `listings_submissions`. It and the empty
  untracked `20260514045655_CheckSchema` are leftovers of the aborted migrations-5 setup
  and can be deleted; they are not evidence of schema drift.
- **Gate 4 confirmed against the live schema**, not just the lock: `users` has exactly the
  21 columns listed above; `last_login`, `lockout_time`, `login_token`,
  `login_token_date`, `failed_password_attempts` and `social_accounts` are all absent.
- **The login-breaking bug of the whole upgrade** - found only by actually logging in:
  cakedc/users 16 gives the **Form authenticator its own embedded identifier**
  (`Auth.Authenticators.Form.identifier`), resolving users with `Authentication.Orm`
  against plaintext `username`/`email`. It silently bypasses `Auth.Identifiers.Password`
  and therefore the app's `EncryptedEmailOrmResolver`, so with ciphertext in `email`
  **every login failed with "Username or password is incorrect"** while the global
  identifier tested fine in isolation. Overridden in `Application::pluginBootstrap()`
  (Configure::write, so the subtree is replaced rather than merged into the default field
  list), and asserted in both `tests/smoke-cake5-auth.php` and the auth test.
  The `Token` authenticator has an embedded identifier too, but it resolves by `api_token`,
  so the plain ORM resolver is correct there.
- **`App\Database\Type\EncryptedType` still used `Cake\Database\DriverInterface`**
  (removed in Cake 5) on `toPHP`/`toDatabase`/`toStatement`. Fatal as soon as the type was
  exercised - i.e. on every encrypted read/write. Ported to `Cake\Database\Driver` +
  `mixed`. Phase 2 missed it because nothing boot-time touches the class.
- **Test harness rebuilt for PHPUnit 11.** `phpunit.xml.dist` still used
  `<listeners>`+`FixtureInjector` and `<filter><whitelist>`, both removed; it now uses
  `Cake\TestSuite\Fixture\Extension\PHPUnitExtension`, which is also what aliases
  `default` -> `test`. Without that extension the suite would query the shared server.
- **Gate 3 is now mechanical, not prose.** `tests/bootstrap.php` ignores
  `config/app_local.php` entirely and builds `test` from `DATABASE_TEST_URL`, refusing any
  host that is not local or any database not named `io500_sub_test_local`, before a single
  table is touched; it then loads `tests/schema.sql`. `bin/test-db.sh up` starts a
  throwaway MySQL 8 on 127.0.0.1:33307. Both refusals were verified by trying them.
  The app's 3 migrations only ALTER existing tables, so there is no baseline to migrate
  from - hence a structure-only dump instead of `Migrations\TestSuite\Migrator`.
- `tests/schema.sql` adds two tables the structure dump did not contain. **`roles` really
  does not exist on the server** (see the dead-code note below). **`listings_submissions`
  does exist - as a view**; see the 2026-11-27 correction below. Both are plain tables in
  the test schema so fixtures can write to them. **`RolesController`/`RolesTable`/`Role`/`RolesFixture` are isolated dead
  code** - nothing else references them and the table was never created - so the Roles
  admin screens cannot have worked. Candidate for deletion, left alone here.
- **Suite status: 227 tests, 149 errors, 5 failures, 1 deprecation, 62 incomplete - none of it caused by
  the migration.** All 149 errors are `Could not find fixture app.List*`: 27 of the 38
  fixtures the baked tests reference **never existed in git history**, so they failed the
  same way on Cake 4. All 5 failures are `PagesControllerTest`, the stock CakePHP skeleton
  test (`/pages/home` expecting "CakePHP"), which this app's RBAC redirects to `/login`.
  62 are bake stubs calling `markTestIncomplete`. Stale fixtures did need fixing to load
  at all: Cake 5 builds fixture tables from the real schema rather than `$fields`, so 32
  required `submissions` columns, plus `users.username/role_id`, `types.position` and
  `questionnaires.reproducibility_score_id`, had to be added to the records.
- **Three bugs the suite's own output exposed, all pre-existing:**
  - `templates/element/footer.php` loaded its four social SVGs with
    `file_get_contents('img/x.svg')` - a path relative to the **current working
    directory**. That happens to be `webroot/` under php-fpm, so it works in the browser
    and fails everywhere else (tests, and any console command that renders a view). Now
    `WWW_ROOT . 'img/x.svg'`.
  - `templates/element/header.php:4` called `strtoupper()` on `Auth.role`, which is null
    for a guest - a PHP 8.1+ deprecation, fatal in PHP 9. Cast to string.
  - `tests/bootstrap.php` was missing the website's `restore_error_handler()`, so the app's
    `ErrorTrap` printed every warning as a full stack trace and buried the test results.
- **One deprecation left, from the vendor:** cakedc/users' `UserHelper::addReCaptchaV2()`
  warns that reCaptcha v2 is deprecated ("removed in 15.0.0", though 16.0.4 still ships
  it). The register template calls `addReCaptcha()`, which routes there. Moving to v3
  needs new site keys, so it is a decision, not a migration step.
- 250 `@uses` doc-comment annotations removed: PHPUnit 11 deprecates doc-comment metadata
  (they were 250 of the run's deprecations; the run is now deprecation-free).
- **The branch is behind main.** `cakephp5-compat-check` sits on `79f6dda` (Add Gmail API
  mail transport), an unmerged commit on top of `ecd64f8`. Upstream main is `ae71fb3`,
  which added `30d5fcf Fix password reset lookup by email for encrypted emails`
  (visible in the `submission-system-current` checkout). **Reconcile before cutover** -
  that fix touches the very same encrypted-email lookup path.

## Findings from browsing the app (2026-11-27)
Browsing `http://localhost/submission-system/` against the real `default` connection
(`io500_db_test` on `mysql.io500.org`) showed empty areas. Causes, in order of impact:
- **`contain` is not a paginator setting in Cake 5 and is silently dropped.**
  `SubmissionsController::index()` and `::mine()` passed
  `$this->paginate = ['contain' => ['Releases', 'Questionnaires', 'Status'], ...]`, so the
  associations were never loaded and every column fed by them rendered blank -
  with `Attempt to read property "name" on null` in `templates/Submissions/mine.php`.
  The only hint is one `triggerWarning` in the log: "Passing query options as paginator
  settings is no longer supported ... Extra keys found are: `contain`". Containments moved
  onto the queries. Valid settings are now only page, limit, maxLimit, allowedParameters,
  sortableFields, finder, scope and order.
- **`sortWhitelist` was likewise dropped** (renamed `sortableFields` in 4.3, removed in 5)
  in `ListingsController` x2, so a requested `?sort=` was not whitelisted. Renamed.
- **`new \Cake\I18n\FrozenTime()` in `templates/Releases/checklist.php:29`** - that class
  does not exist in Cake 5, so the release checklist page was fatal. Now `DateTime`.
  The remaining `Frozen*` mentions were docblocks and commented-out bootstrap lines;
  updated for accuracy.
- **`Auth.PasswordRehash.identifiers => ['Password']`** is the pre-v16 form and no longer
  resolves, logging "identifier Password not found" on every login and rehashing nothing.
  Removed; v16's own `PasswordRehash.authenticators => ['Form' => 'Authentication.Password']`
  matches the Form identifier and works.
- **`templates/Releases/index.php:6` assumed at least one release exists**
  (`$next_release->release_date->i18nFormat()`), so the page was fatal on a database with
  no releases - which is exactly what `io500_db_test` is. Guarded. Pre-existing: Cake 4
  would have failed identically.
- **`templates/Submissions/{index,mine}.php` guarded `release` with `has()` but not
  `status`**, and `submissions.status_id` is nullable. Null-safe now.
- **Much of the emptiness is simply missing data.** In `io500_db_test` the `releases`,
  `submissions`, `listings` and `types` tables are **empty** (`releases` dumped as 0 rows;
  the others have no `AUTO_INCREMENT` offset, so they have never held a row). Only
  `status`, `questionnaires`, `records`, `reproducibility_scores` and `sqls` have data.
  No amount of code fixing will populate those pages.
- Housekeeping: `tmp/cache` belongs to `www-data`, and CLI runs as another user had left
  files it could not overwrite, warning on every request. Cleared, and both
  `tests/bootstrap.php` and `tests/smoke-cake5-auth.php` now `Cache::disable()`.

## Findings from a local copy of production (2026-11-27)
`io500_db_test` turned out to be an almost-empty shell, so production was dumped read-only
and loaded into a **local** shadow (`io500_sub_shadow` in the `bin/test-db.sh` container -
see `bin/shadow-db.sh`). 193 users, 537 submissions, 20 releases, 83 listings. Nothing was
written to `mysql.io500.org`.

- **Gate 4 re-verified against the production schema**, not the stale test copy: `users`
  has exactly the same 21 columns, and `last_login`, `lockout_time`, `login_token`,
  `login_token_date`, `roles`, `social_accounts` and `failed_password_attempts` are all
  absent there too. `releases.checklist` is present. Every config decision above stands.
- **Correction: `listings_submissions` is a VIEW in production**, not a missing table - a
  `UNION ALL` over all 83 `list_*` tables (10,306 rows). An earlier note here said it did
  not exist; `mysqldump --no-data` emits views at the end of the file, which is what that
  conclusion was based on. The `belongsToMany joinTable` therefore does resolve. The test
  schema keeps a plain table of the same shape, because fixtures cannot insert into a
  UNION view.
- **`TableRegistry::remove()` no longer exists in Cake 5** (only `getTableLocator()` and
  `setTableLocator()` remain), and `ListingsController` called it **three times**: twice in
  `add()` - the release-publishing path - and once in `download()`, which is the CSV
  endpoint **the public website consumes**. All three were a fatal
  "Call to undefined method". Now `TableRegistry::getTableLocator()->remove(...)`.
  This is the most severe regression found so far, and nothing but a real request reached it.
- **PII decryption verified on real production ciphertext**: a real user row's `email` and
  `first_name` decrypt through the ORM, and login as a shadow account works end to end.
- **Uploads for existing rows resolve.** `download()` builds paths from the stored
  `*_dir` column with plain `is_file()`, so the upload plugin's flysystem-3 move does not
  affect reads at all: 40 of 40 sampled real paths exist on disk and
  `/submissions/download/595/results` returns the 148 KB tarball with the right filename.
  That closes the last open verification item.
- `SubmissionsController::download()` had two pre-existing bugs: `$name = $result_tar`
  (an undefined variable - the entity property was meant, so every download was served with
  an empty filename) and an unrecognised `$type` fell through with `$file_path` undefined,
  a TypeError instead of a 404. Both fixed.
- `/submissions/model/...` returning 500 on a bare GET is by design - it is an AJAX
  endpoint that validates its input and sets that status itself.
- **334 of 537 real submissions have a null `status_id`**, so the status column is
  legitimately blank for most rows; before the guard added above, each of those also
  emitted two PHP warnings per row.
- **`config/app_local.php`'s `default` connection now points at the local shadow**
  (127.0.0.1:33307 / io500_sub_shadow), so the Apache-served checkout at
  `localhost/submission-system` uses the populated copy and no longer touches
  `mysql.io500.org` at all. The shared-server values sit commented immediately below each
  line; swapping back is a four-line edit. That file is untracked and gitignored, so this
  never reaches a commit. Remember to repoint it before any cutover test that must hit the
  real server.
- Pages walked against real data, all 200 and error-free: `/`, `/releases`,
  `/releases/view`, `/releases/checklist` (fatal before the FrozenTime fix), `/submissions`,
  `/submissions/view`, `/submissions/mine`, `/submissions/export/SC25` (csvview 5, text/csv),
  `/listings/view`, `/listings/download/isc20/io500` (text/csv), `/types`, `/status`,
  `/reproducibility-scores`, `/users/profile`. The remaining non-200s are intended:
  `/listings` and `/questionnaires` have no index action, and `results`/`edit` redirect to
  `mine` once a submission's release date has passed.

## Phases
0. **Prep & gates** — branch; complete Pre-flight Gates 1–6 above; snapshot flows
   (login/register/verify/2FA/submit/admin CRUD/CSV) + the DCL/JSON/schema endpoints the
   public site consumes.
1. ~~**Deps**~~ **DONE** — apply this branch's `composer.json`; `composer install` on a shadow-only env.
2. ~~**Core Cake 4→5**~~ **DONE** — the boot-chain checklist above.
3. ~~**Auth stack (hard)**~~ **DONE** (see findings) — the AUTH section above: SimpleRbac port, the concrete
   breakages, PII-encryption override rework, CakeDC template re-sync, with the
   ciphertext-after-register + login gates. Flag any v16 schema need (Gate 4) BEFORE proceeding.
4. **Uploads / migrations code / CSV** — *audited, no code change needed* — upload 8 path compat (no backfill), port migration
   files to migrations-5 format (code only, NOT run), csvview 5.
5. ~~**Tests → PHPUnit 11**~~ **DONE** (see Phase 5 findings) — on a physically-separate `_test` DB (Gate 3); spell out the
   fixture-truncation guard, don't just cite it.
6. **Codesniffer 5** — *tooling fixed, 222 auto-fixables not applied* — fix wrong `@param null` docblocks before phpcbf (website lesson).
7. **Restyle** — Inter+Lekton, neutral grays + red `#d63b1e`, buttons/`.tb`/forms, new
   logo, FontAwesome — replacing milligram+Roboto. Focus: forms + the (already
   v16-synced) CakeDC auth pages + submission form + admin tables.
8. **Verify & cut over** — *done on the shadow: register, login, wrong-password reject,
   PII ciphertext at rest + ORM decrypt, runtime create/delete_table DDL. Still to do by
   hand: 2FA verify page, CSV export, the DCL/JSON/schema endpoints the public site reads,
   and upload resolution for existing rows (needs real rows, i.e. a data dump).* — every flow + DCL/JSON/schema + runtime DDL (create/delete_table
   on shadow) + upload resolution of existing rows; verified backup in hand; then deploy.

## Open questions / decisions
- ~~cakephp exact-pin~~ **decided: `~5.3.0`**, resolved to 5.3.7 (same as the website).
- ~~cakedc/users v16 schema delta (Gate 4)~~ **answered: 4 columns + 1 table missing; the
  features that need them are switched off instead of migrating.** Needs a yes/no on
  whether that is the permanent answer or whether `last_login` etc. get added later.
- ~~Needed to finish: a local/disposable MySQL~~ **done:** `bin/test-db.sh` (Docker MySQL 8
  on 127.0.0.1:33307). Point `DATABASE_TEST_URL` at any local MySQL instead if preferred.
- **Open:** reconcile the branch with main (`30d5fcf`), decide whether to delete the stale
  `schema-dump-default.lock` + `CheckSchema` migration and the dead Roles scaffolding, and
  whether the 222 phpcs auto-fixables land as their own commit.
- **Still needs real data to verify:** upload path resolution for already-stored
  submissions (upload v8 / flysystem 3). That needs a data dump, which has not been taken -
  only the structure dump.
- Intent of untracked `CheckSchema` + `schema-dump-default.lock` (Gate 2).
- Framework-first then restyle (recommended) vs shipping restyle independently.

## Phase 7 — restyle onto the website's design system (2026-11-28)
The hub now runs the same visual system as `io-500-webpage`: Inter + Lekton, neutral grays
with red `#d63b1e`, 6px buttons with focus rings, the footer grid, Bootstrap Icons. Shared
chrome was ported value-for-value from `io-500-webpage/webroot/css/default.css`; hub-only
components (toasts, wizard, status chips, checklist, breadcrumb) were retuned onto the same
palette rather than invented.

- **Head** (`templates/layout/default.php`): Roboto -> Inter+Lekton (the CSS already asked
  for `'Roboto Mono'`, which was **never loaded**); the `kit.fontawesome.com` script ->
  `bootstrap-icons@1.13.1`; normalize from the same CDN as the website; added
  `X-UA-Compatible` + `theme-color`. **Removed the inline Bugsnag Performance ESM block** —
  bugsnag came out of `composer.json` on this branch but that script still shipped an API
  key and sent data. `fetch('script')` deliberately stayed in `<head>`: all 25 in-app
  script blocks target `scriptBottom`, so the only consumer is a vendor helper, and moving
  it is a behaviour change with no visual payoff.
- **Chrome:** header is the website `logo.png` + a `HUB` tag + the role as an `.fs-tag`
  chip. Footer is the website's grid with `bi-github`/`bi-envelope`/`bi-slack`, which
  **deletes the four `file_get_contents(WWW_ROOT . 'img/*.svg')` reads** patched in Phase 5.
- **Icons:** 61 Font Awesome class pairs -> Bootstrap Icons across 26 templates. Two were
  already broken: `fa fa-warning` in `element/flash/validation.php` is FA4 syntax the FA6
  kit never served, and the wizard's four step glyphs (`\f233 \f70c \e4e3 \f00c` against
  `font-family:'FontAwesome'`) were **white-on-white against a font the kit never shipped**,
  i.e. invisible. The wizard now numbers its steps with a CSS counter — no icon font at all.
- **Error pages** render inside the normal chrome. `templates/layout/error.php` is gone; it
  loaded a `cake.css` that **does not exist in this app** (a 404 on every error page) and
  was the only consumer of `milligram.min.css`. Both that and the dead `home.css` deleted.
- **Per-screen:** `plugin/CakeDC/Users/Users/verify.php` (2FA) was pure Bootstrap 3
  (`col-xs-*`, `well`, `btn btn-primary`, `glyphicon`) with **no Bootstrap loaded anywhere**,
  so it rendered unstyled — rewritten onto app classes. Dead grid classes stripped from
  `profile/register/edit`. Seven index screens moved from floated `<h2>` + `.submissions-action`
  to the `.submissions-header` flex row. `Submissions/view.php` leads with a `.result-hero`
  (score/bandwidth/metadata) and flows its cards through `.information-grid`.
  `templates/Pages/home.php` was a **0-byte file** that `/` routes to, so a signed-in user
  got empty chrome; it is now a short landing with an AuthLink-filtered `.button-group`.

### Bugs this phase surfaced (none of them cosmetic)
- **`SelectQuery::isEmpty()` does not exist in Cake 5** (it was on `Query` in 4.x), so
  `SubmissionsController::add()` — the whole new-submission page — was a fatal 500. Replaced
  with a `->first()` + null check, which is also one query instead of two. Same class of
  regression as the `TableRegistry::remove()` finding, and again only a real request reached it.
- **`_()` was used 162 times** in `Submissions/{view,confirmation}.php` and `Listings/view.php`.
  That is PHP's gettext alias, not Cake's translator: it is a fatal the moment the gettext
  extension is absent, and the strings were never translatable. All routed through `__()`.
- **A second "Users" nav entry pointed at `plugin => null`**, but there is no
  `src/Controller/UsersController.php` — it could only ever have thrown
  MissingControllerException. Removed.
- **`.submissions span` was a catch-all** that styled *every* span inside any `.submissions`
  page as a bordered gray box. Its only bare-`<span>` consumer is a dead backup template, and
  it was silently wrecking the new `.result-*` and `.date` chips. Deleted.
- **`.status` only covered ids 1-4** but the `status` table has six rows, so "Waiting On
  Information" and "Invalid" rendered as bare text. The neutral chip now lives on `.status`
  itself (so an unmapped id still looks like a chip) and 5/6 have their own colours.
- `#progress-bar li.active:before` read `border: 2px dashed; #d63b1e;` — a stray semicolon, so
  the colour never applied.

### Verified
Page walk through Apache against the local shadow, as a committee account: `/`, `/releases`,
`/submissions`, `/submissions/mine`, `/users/profile`, `/users/change-password`, `/types`,
`/status`, `/reproducibility-scores`, `/submissions/view/595`, `/releases/view/7`,
`/releases/checklist/{7,20}`, `/listings/view/7`, `/submissions/confirmation/595` (the wizard),
a 404, and a failed login for the error toast. All 200 (or the intended redirect) with nothing
new in `logs/error.log`. Screenshotted each one through headless Chrome to confirm the rendered
result, including the CSS-generated wizard numbers. `/submissions/add` 302s to `mine` because
the newest release date has passed — that is the intended "no open call" path, not an error.
Suite unchanged at its baseline: 227 tests / 149 errors / 5 failures / 1 deprecation / 62 incomplete.

### Folded in / deliberately not done
- The Step 8 dead-CSS sweep was folded into the rewrite rather than left for a second commit:
  the file was being rewritten anyway, so re-adding `.landing*`, `.news*`, `.gallery*`,
  `.credits`, `.code`/`.code-block`, `.note`, `.social-links*`, `#disqus_thread`,
  `.submissions-lists*`, `.unofficial*`, `@keyframes rotation` and the empty rules just to
  delete them next commit would have been waste. **`.error-message` was kept** despite the
  static audit calling it dead — Cake generates it at runtime for validation errors.
  12 images orphaned by those deletions were removed after checking every reference in
  `templates/`, `src/`, `webroot/{css,js}` and `config/`; `valid.svg`/`invalid.svg` turned out
  to have 8 references each and stayed.
- **iziToast kept.** Swapping to the website's inline `.message` divs would match it exactly
  but changes flash *behaviour*, not style. The toast palette was retuned instead; the system
  has no warning colour, so warning/maintenance/status share info blue and the one new tint
  (`#fdf3d7`/`#8a6b00`, for "Waiting On Information") is derived from the podium gold `#e6b400`.
- **`.io-information` not renamed** to the website's `.information`: pure churn across
  `Submissions/{view,confirmation}.php` for no visual difference.
- Labels are 11px/600/uppercase rather than the website's 10px lowercase rule. The website has
  almost no forms; this matches the system's own small-label idiom (`.tb th`, `.result-label`,
  `.information h4`) and keeps a form-heavy app legible.
- Still open: the 12 dead backup templates (`Submissions/{add-old,edit.old.old,edit.php.old}.php`
  and the shadow `templates/Submissions/Submissions/` directory), the dead `Roles*` scaffolding,
  and `Roles/index.php`'s bare `<table>`.

### Phase 7 follow-up — review round (2026-11-28)
Six issues raised against the first restyle, all fixed:

- **Login buttons wrapped to two rows.** Register / Resend token / Reset password were
  `.button`s competing with Log in inside a 480px card. They are navigation, not actions:
  now a single centred row of text links (`.form-alt`) under the form, with Log in the only
  button. Also reworded ("Create an account", "Forgot your password?", "Resend activation
  email") — "RESEND TOKEN" meant nothing to a submitter.
- **The landing page was a wall of buttons that duplicated the nav** (5 for committee,
  2 for a submitter — nothing on it that the section bar did not already offer). Deleted.
  `PagesController::display()` now redirects `home` by role: admin/committee to the full
  submission queue, everyone else to their own submissions. `templates/Pages/home.php` is
  gone — it had been a 0-byte file before this phase anyway.
- **The gap in the menu** was the ten-item list wrapping onto a second right-aligned line.
  The header is now two deliberate rows: the lockup with the role badge, Account and Logout
  on the first, and a bordered **section bar** on the second with hover pills and an
  `is-active` state for the current controller/action. Items are only emitted when AuthLink
  returns a link, so a role with no access leaves no empty `<li>` (which would still have
  taken its padding). Renamed for sense: "Submissions" -> "All submissions", "Types" ->
  "List types", and the user's own entries come first.
- **Page titles**: `.submissions-header` is now a baseline-aligned row with the title at
  22px/700 and a hairline under both title and actions, so every screen opens the same way.
- **Tables**: header rules (2px under `th`, 11px tracked caps), lighter row separators
  (`#ececf0`), roomier cells (11px/8px), no trailing border on the last row, and the actions
  column shrink-to-fit and right-aligned instead of a fixed 15% that left the icons adrift.
- **Flash messages.** The five `templates/element/flash/*` elements were iziToast popups
  that **interpolated `{$message}` straight into a JavaScript string literal** — any
  apostrophe in a flashed value broke out of it, and a flashed value derived from user input
  was an injection vector. They are now inline `.message` blocks honouring the standard
  `$params['escape']` contract, in the website's own info/success/error palette plus the
  derived warning tint, with a Bootstrap icon. iziToast's CSS and JS are deleted.

Also dropped as a consequence: `webroot/css/normalize.min.css` (the layout loads normalize
from the CDN) and the `.button-group` rules (the landing page was their only consumer).

Verified: both roles walked. A submitter correctly gets a redirect on every committee-only
page and 200 only on `mine`, `profile` and `change-password`. No new entries in
`logs/error.log`; suite still 227/149/5/1/62.

## Review round 2 — Fable review of the whole app (2026-11-28)
A full design / usability / functionality / alignment review was run against the shadow
copy. It surfaced several **pre-existing security defects that have nothing to do with the
restyle**. Each one below was re-verified by hand before being acted on.

### Confirmed and fixed
- **SQL injection through `?sort=`** (`ListingsController` ×2). The request's own string was
  appended to `sortableFields` and reached `ORDER BY`: `/listings/view/7?sort=SLEEP(1)` took
  **43.4 s** against 0.02 s for a normal request. Replaced with a `SORTABLE_FIELDS`
  whitelist, exactly as `io-500-webpage/src/Controller/ListingsController.php:26` already
  does. Re-tested: the same URL is now 0.018 s. This also removes the `getParam('?')`
  deprecation.
- **Uploads were executable.** `webroot/files/submissions/{hash}/` is served directly by
  Apache (`webroot/.htaccess` only rewrites paths that do *not* exist), `nameCallback` keeps
  the client's own filename, and there is no extension or MIME check — so an uploaded
  `.php` would have run. Added `webroot/files/.htaccess` turning the engine off and forcing
  `text/plain`; **probed it**: a test `.php` comes back as source with
  `Content-Type: text/plain`. This is mitigation, not the cure — see below.
- **`releases/synchronize` ran on a GET.** It drops and rebuilds the view the public site
  reads. The template used a `postLink`, but nothing enforced it, so a bare URL or an
  `<img src>` would have published a release. Now `allowMethod(['post'])`; a GET returns 405.
- **The list builder was fatal.** `/submissions/build/<rel>/<type>` 500'd on
  `Paginator->sort()` against a plain array (Cake 5 requires a pagination instance), so the
  committee could not build a list at all — every "create this list" button on
  `/releases/view` led there. Headers are plain labels now, and the first two were also
  **swapped**: `information_10_node_challenge` was headed "IO500" and `include_in_io500`
  was headed "10-NODE".
- **Reflected XSS** in `build.php`: `$release_acronym` and `$type_url` came straight from
  the URL into the page unescaped. **Stored XSS** in `results.php`: the three client-supplied
  upload filenames. Plus `$release->acronym` ×2 in `Releases/view.php`. All wrapped in `h()`.
- **`usort` comparator returned a bool** (`SubmissionsController::sort`), deprecated in
  PHP 8 and simply wrong — `false` means both "less" and "equal". Now `<=>`.
- `mine.php` rendered an empty `status status-` chip for the 334 rows with a null
  `status_id`; it now prints a dash, as `index.php` already did.
- Copy: "Please, check again soon!", "Sorry, you are not authorized to do that!",
  "Be careful will updates!", "refering" ×2, "possilibly", "SUMITTER". The public site's
  tone is plain and declarative; these were the loudest divergences.
- `build.php` chrome: "YOU ARE HERE" / "LIST BUILDER" / "README" were the last of the old
  uppercase theme.

### Confirmed, NOT fixed — these need a decision
- **A submitter can read other people's submissions.** `config/permissions.php:190` has a
  blanket `role => 'user'` rule listing `edit`, and CakeDC rules are **first-match-wins**, so
  the `Rules\Owner` rule at :195 is never evaluated. `confirmation`, `results`, `system` and
  `edit` carry no ownership check in the controller either. Verified as `shadow_user`
  (who owns neither): `GET /submissions/confirmation/595` → **200**,
  `GET /submissions/system/795` → **200**. `view` and `edit` happen to 302, but only on a
  different guard. Worse, `confirmation()` calls `patchEntity()` and
  `Submission::$_accessible` is `['*' => true]`, so a crafted POST could set `status_id`
  or rewrite `io500_score` on any submission, with no release-date guard.
  **Fix needs:** Owner rule first and widened to `edit, results, confirmation, system`, or
  `user_id` scoping on every `get()`; `fields` lists on each `patchEntity`; and
  `status_id`/`user_id`/`release_id`/`io500_*`/`upload_hash` set to `false` in `$_accessible`.
  Not done here because getting it wrong locks the committee out of its own queue, and it
  must be tested with a **non-superuser** committee account (see the caveat below).
- **Submission JSON is world-readable**: `GET /files/submissions/795.json` returns 200 with
  no session, and ids are sequential — including rejected and unreleased submissions, while
  the UI promises confidentiality until release. The real fix is moving uploads out of
  `webroot` entirely and serving them through the existing authorised `download()`; that
  touches paths the public website consumes, so it needs coordinating.
- **CSRF is disabled** (`Application::middleware()`, commented out since before this branch).
  Enabling it is one line, but needs a pass over every form and AJAX endpoint first.
- **reCaptcha keys are the literal `'***REMOVED***'`** in `config/users.php` (also in HEAD),
  so `/register` shows "Invalid site key" and self-registration cannot complete. Should come
  from `env()`/`app_local.php`.
- **The plain `committee` role may be under-permissioned**: it has no `mine`, `add`,
  `results`, `confirmation` or `metadata`, yet `edit` redirects to `results` on success.
  Unverified, because `shadow_committee` was given `is_superuser=1` during the shadow setup
  and therefore bypasses RBAC — **every "as committee" walk in this document is really a
  superuser walk.** Re-test with a non-superuser committee account before cutover.
- Dead ends that error: `/submissions/metadata/N` (no template, no permission),
  `Types/view.php` links every listing to the commented-out `Listings::edit`,
  `SqlsController` / `RecordsController` 500 on a missing table class.

### Known-good (checked, no action)
Flash elements escape correctly; Questionnaires `add`/`edit` are owner-scoped in the query;
`Listings::delete` and `toggleChecklistItem` are POST-only; 404s render in the normal chrome;
pagination and sorting on `/submissions` work.

### Still open from the review, cosmetic
Horizontal scroll at 400px on four pages (`.tb-info` cells not wrapping long kernel
version strings), wizard step labels overlapping on mobile, chip contrast below AA
(`#1f9d55` on `#e3fcec` is 3.2:1), icon-only action links with no accessible name, no `<h1>`
or `lang` attribute, mixed date formats, and `<title>` being the controller name on every
page. None block cutover.

## Submission detail page brought to parity with io500.org (2026-11-29)

`templates/Submissions/view.php` was an eight-card dump of raw columns; it is now the
public site's page.

**Ported verbatim from `io-500-webpage`** (keep the two in step if either changes):

- `SubmissionsTable::PHASES`, `listMemberships()`, `comparisonData()`, `positionHistory()` —
  copied unchanged. Both schemas are identical here (`types.ranked/position/url`,
  `listings_submissions.score`), so the SQL ports with no edits. Ranks are computed in SQL
  (counting higher scores, ties broken by entry id) rather than in PHP.
- `webroot/js/submission-view.js` — one line changed: the "view the full list" link points
  at the hub's `/listings/view/{id}` instead of the public `/list/{release}/{type}`.
- `webroot/css/submission-view.css` — the website's file plus the `.sv-head` rules from its
  `default.css`. Not ported: the questionnaire and DCL-widget tab styles (no such tabs here).

**New in the hub:** `SubmissionsController::compare($id, $listingId)` returning JSON, with
`defaultMembership()` picking the first list to compare against (`?list=`, else the latest
release's Production list, else its best-placed list). `compare` added to the committee rule
in `config/permissions.php`; deliberately **not** added to the blanket `user` rule, which is
the one with the known first-match-wins problem.

`SubmissionsTable` gained `hasMany('ListingsSubmissions')`. `SubmissionsController::build()`
line 1598 already called `$this->Submissions->ListingsSubmissions`, so that association was
missing until now.

**Kept, because the hub is the review tool:** submitter contact, the three downloads, the
full client/metadata/data-server sheets (the public site defers those to the DCL widget it
loads from this host), and the status form.

Two bugs found while porting:
- The wrapper carried `.submissions`, whose `> h2 { float: left }` shoved the Configuration
  grid out of its first column.
- The old template read `information_procs_per_node`; the column is
  `information_client_procs_per_node`, so "Client Procs Per Node" had always been blank.

Still open, pre-existing: `build()` 500s on an unknown type url (`/submissions/build/sc26/research`
— no `Types.url` of `research`) because `$type->id` is read without a null check. It should 404.

### Error pages
Already on the website's `.error-page` + `#error-404`/`#error-500` markup and CSS from the
earlier phase; only the button destination differs ("Back to my submissions" rather than
"Back to the lists"). Verified: every 404 under `/submission-system/` renders it. The bare
Apache 404 only appears for paths outside the app's base path, which does not exist in
production where the hub is at the domain root.

### Error pages: the local checkout was stale (2026-11-29)

`/submissions/download/838/results` renders the 404 page when the file is missing, which is
how the divergence surfaced. Diffing `https://io500.org/css/default.css` against
`io-500-webpage/webroot/css/default.css` showed the two files are identical **except** for
the error block: production has redesigned it and the checkout has not been updated.

The hub now carries production's version:
- `.error-page` / `.error-illustration` / `.error-actions` replace `.error-page` +
  `#error-404` / `#error-500`.
- The illustration (`img/mechanic.svg`, fetched from production) sits **above** the heading,
  360px, and is the same for 404 and 500. `img/404.svg` and `img/500.svg` are now unused and
  were deleted.
- Two buttons in a centred `.error-actions` row. Both hub destinations work for every role:
  "Back to the hub" → `/` (PagesController redirects by role) and "Browse all lists" →
  io500.org. A role-specific target such as `submissions/mine` would 403 for committee,
  which has no `mine` permission.

`io-500-webpage` itself is still on the old error page; it needs the same update.

### Submission detail page: layout matched to the website (2026-11-29)

The first port put the System sheet beside a hub-only Submission panel and gave Ranking
history its own full-width section, which added a heading block the website does not have.
Now it is the website's structure exactly: `<h3>System</h3>` and `<h3>Ranking history</h3>`
side by side in `.sp-cols` (with `.one` when there are no memberships — a rule the website's
template asks for but its CSS never defined), each table headed COMPONENT | DETAIL.

The hub-only Submission sheet moved to the "Details" row at the foot, beside Client,
Metadata server and Data server. `.subview` dropped its `margin-top: 28px`: the website pays
for the gap under its nav there, while the hub's `nav` already carries a 24px bottom margin
for every page, so keeping both stacked 52px before the title.

Measured against `http://localhost/io-500-webpage/submissions/view/109`, every gap from the
scores hero down now matches within ~3px. What remains above it is the hub's two-row header
(section bar) versus the website's single row plus its Summary/Configuration tabs.

### Tabs, and where "Details" went (2026-11-30)

The "Details" section was mine, not the website's — the public site splits a submission
across Summary / Configuration / Reproducibility tabs, and I had folded its Configuration
content into the Summary page. The hub now has the tabs.

- `templates/element/submission_header.php` — new, ported from the website's element of the
  same name. Title, lede, the download and data-centre actions, and the three tabs. The
  Reproducibility tab appears only when `$submission->questionnaire` exists, so `view()` and
  `system()` now contain `Questionnaires` (and `Status`, for the chip in the lede).
- Summary = `Submissions/view.php`, Configuration = `Submissions/system.php` (which already
  hosted the DCL widget, the same widget the website's Configuration tab loads),
  Reproducibility = `Questionnaires/view.php`.
- `templates/element/submission_details.php` — new. The submitter and hardware sheets moved
  off Summary onto the Configuration tab, under the heading "Recorded configuration". The
  public site has no equivalent: it shows configuration only through the widget. The
  committee reviews the stored columns, so they stay, just on the right tab.

`system()` no longer redirects to the index when `webroot/files/submissions/<id>.json` is
absent. That made the Configuration tab bounce for any submission without an upload. It now
sets `$hasJson`, the template renders the recorded sheets either way, and only the widget
and its nine scripts are skipped, behind a warning message.

Still to do: `Questionnaires/view.php` has not been given the header element, so the
Reproducibility tab lands on a page with the old chrome.

### Role chip
`.fs-tag` went from `1px 6px` to `4px 9px` with 0.03em tracking. The chip printed the raw
`users.role` column, so an ordinary account read "USER"; it now maps to a label —
Submitter / Committee / Admin / Superuser — and `user` takes `.fs-tag-muted` (grey on
`#f0f0ef`), leaving the red chip to mean a role that can act on other people's submissions.
