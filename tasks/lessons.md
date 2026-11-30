# Lessons

## CakePHP: clear the schema cache after migrations

**Symptom:** After running `bin/cake migrations migrate` to add a new column, writes to that column from the web server silently succeed (no exception, `save()` returns truthy, `isDirty()` reports yes) but the column stays at its default value in the DB.

**Cause:** CakePHP caches the table schema in `tmp/cache/models/`. The web server uses the cached schema, which doesn't include the new column, so the column is silently dropped from the generated INSERT/UPDATE SQL.

**Fix:** Always run `bin/cake cache clear_all` (or at minimum clear the `_cake_model_` cache) after a migration that changes columns. In this project the cache files are owned by `www-data`, so the CLI may show "Permission denied" warnings when reading — but `clear_all` still deletes them.

**Why it bit us:** When debugging "save isn't persisting", the obvious suspects are validation, accessibility, dirty tracking, middleware, form helper output. None of those are wrong here — the bug is invisible until you compare `Releases->save()` returning success against the actual row in the DB.

**How to apply:** When a CakePHP write seems to succeed but the column isn't updated, check the schema cache before going deep on validation/ORM debugging. Same applies after `migrations rollback`, `migrations migrate -t`, or any DDL change made outside Phinx.

## CakeDC Users: ids are UUID strings, never cast to int

**Symptom:** Lookups against `users.id` silently fail. A foreign key reference that should resolve to a name resolves to nothing / falls through to a "Unknown user" default.

**Cause:** The CakeDC Users plugin uses UUID strings (e.g. `ca8f9fcf-4f6d-4c0e-bd7c-94482a5e5a2c`) for `users.id`. Casting one to int with `(int)$id` truncates the leading hex digit and yields `0` (or whatever leading numeric portion exists). Querying `WHERE id IN (0)` returns no rows.

**Fix:** Treat `users.id` as a string throughout. Cast with `(string)` when used as an array key. Never `(int)` it.

**How to apply:** Any time you reference `users.id` (FK columns, array keys, lookup maps), use string handling. Same applies to other CakeDC-managed entities that default to UUID primary keys.

## CakePHP Authentication: current user via request attribute, not session

**Symptom:** `$this->getRequest()->getSession()->read('Auth.User.id')` returns `null` for a logged-in user.

**Cause:** This project uses the CakePHP `Authentication` plugin (wired via CakeDC Users config). That plugin attaches the identity to the request as an attribute, not to the legacy `Auth.User.*` session keys.

**Fix:** Get the identifier via `$this->request->getAttribute('identity')->getIdentifier()` (with a null-check on the attribute).

**How to apply:** Anywhere you need the current user id in a controller. The legacy session paths still exist for some derived data (e.g. `Auth.role` is used in header.php for display), but `Auth.User.id` is unreliable — use the identity attribute.

## Major-version plugin upgrade: audit the plugin's own config file before the app's

**Symptom:** Every request fataled with `Class "Endroid\QrCode\ErrorCorrectionLevel" not found` after installing cakedc/users 16, even though the app's `config/users.php` sets `'qrcodeprovider' => null`.

**Cause:** `vendor/cakedc/users/config/users.php` is evaluated during plugin bootstrap, *before* the app config merges over it, and v16 instantiates `new EndroidQrCodeProvider()` behind a `class_exists()` guard. robthree/twofactorauth 1.8 ships that class but needs `endroid/qr-code`, which was not installed — so the guard passed and the constructor died. A plugin's `suggest`ed packages become hard requirements once its own config touches them.

**Fix:** Read the new plugin's `config/*.php` and `composer.json` (`require`/`require-dev`/`suggest`) before trusting the app's overrides. Here: bump `robthree/twofactorauth` to `^3.0` and add `endroid/qr-code:^6.0` to match what v16 expects.

**How to apply:** On any major plugin bump, diff the vendor config file against the app's override file, and check every version constraint the plugin's own composer.json names — not just the plugin's.

## New framework/plugin defaults can require columns the database does not have

**Symptom:** None at boot. Would have been `Unknown column 'last_login' in 'field list'` on the first successful login after cutover.

**Cause:** cakedc/users 16 defaults `Users.Login.updateLastLogin` to **true** and runs `updateAll(['last_login' => now])` after login; it also registers a magic-link authenticator that queries `login_token`. Four columns and one table it expects were added upstream after v9 and do not exist in this schema.

**Fix:** Diff the plugin's own migration files (`vendor/<plugin>/config/Migrations/*`) against the real schema (`config/Migrations/schema-dump-default.lock`, read with `unserialize()` after loading the autoloader), then turn the new features **off** in config rather than issuing DDL on a shared production database. Features that are opt-in via an identifier/behavior the app does not use need no action.

**How to apply:** On any major plugin bump, enumerate the new columns from its migrations and confirm each one exists before assuming defaults are safe. A feature flag that nothing reads (`OneTimeLogin.enabled` here) is not a guard — remove the authenticator/behavior instead.

## phpcs 4 + cakephp-codesniffer 5: pass --standard explicitly

**Symptom:** `composer cs-check` fails with `Referenced sniff "SlevomatCodingStandard.*" does not exist`, although `phpcs --config-show` lists the right `installed_paths` and the sniff files are on disk.

**Cause:** php_codesniffer 4 no longer resolves standards registered the phpcs-3 way by the composer installer plugin.

**Fix:** Add `--standard=vendor/cakephp/cakephp-codesniffer/CakePHP` to the `cs-check`/`cs-fix` scripts in composer.json, as `io-500-webpage` already does.

## A plugin upgrade can hand an authenticator its own identifier, bypassing yours

**Symptom:** After the cakedc/users 9 -> 16 upgrade, every login failed with "Username or password is incorrect", while the configured identifier (`Auth.Identifiers.Password`, with the app's `EncryptedEmailOrmResolver`) identified the same user correctly when called directly in a test.

**Cause:** v16's `config/users.php` gives the Form authenticator an **embedded** identifier: `Auth.Authenticators.Form.identifier` = `Authentication.Password` with `resolver.className => Authentication.Orm` and `fields.username => ['username', 'email']`. An authenticator with its own `identifier` never consults the service-level identifiers, so the app's resolver — the only thing translating a plaintext email into the `email_hash` lookup — was skipped and the query compared the address against the ciphertext column.

**Fix:** Override `Auth.Authenticators.Form.identifier` wholesale in `Application::pluginBootstrap()` with `Configure::write` (which replaces the subtree). Setting the same keys in `config/users.php` would be merged with `Hash::merge`, which **appends** to the default `['username', 'email']` list instead of replacing it.

**How to apply:** After any auth-plugin major bump, dump the merged `Auth.Authenticators` and check each entry for an `identifier` key, not just `Auth.Identifiers`. And never conclude auth works from a unit-level identifier call: POST the real login form.

## A green boot proves nothing about a custom Database\Type

**Symptom:** `bin/cake version` and every config assertion passed, but the first test that read or wrote an encrypted column died with "Could not check compatibility between App\Database\Type\EncryptedType::toStatement(...) and Cake\Database\Type\BaseType::toStatement(...), because class Cake\Database\DriverInterface is not available".

**Cause:** `Cake\Database\DriverInterface` was removed in Cake 5 (it is `Cake\Database\Driver` now, with `mixed $value`). PHP only resolves the signature when the class is actually loaded, which happens on the first query that uses the type — never at boot.

**Fix:** Port `toPHP`/`toDatabase`/`toStatement`/`marshal` to the Cake 5 signatures, and exercise the type against a real database rather than trusting a clean boot.

**How to apply:** Grep for every `implements`/`extends` of a framework interface after a major bump (`DriverInterface`, `QueryInterface`, …) and run one query per custom type. Boot-time checks cannot see lazily loaded classes.

## Cake 5 fixtures take their schema from the database, not from $fields

**Symptom:** After moving to PHPUnit 11 / Cake 5, fixtures failed with "Unable to insert rows for table `submissions` ... Field 'ior_easy_read_random' doesn't have a default value", and tables like `roles` reported "The table does not exist".

**Cause:** Cake 5 removed `TestFixture::$fields`. Fixtures no longer create their own tables; the test database must already have the real schema, and every NOT NULL column without a default must appear in the records. Baked fixtures that had drifted from the server for years were silently self-consistent before.

**Fix:** Load a structure-only dump (`SchemaLoader::loadSqlFiles(TESTS . 'schema.sql', 'test')`) and bring the records up to date. For tables the models name but the server does not have, add them to `schema.sql` with a comment saying so.

**How to apply:** When a suite has no baseline migration — only ALTERs — do not use `Migrations\TestSuite\Migrator`; dump the schema. Diff "NOT NULL without default" columns against each fixture's record keys to find the gaps in one pass.

## Cake 5 drops unknown paginator settings with only a warning

**Symptom:** After the upgrade, list pages rendered with blank cells wherever a column came from an association, and `Attempt to read property "name" on null` appeared in the log. Everything else about the page worked.

**Cause:** `contain` (like `fields`, `conditions`, `join`) is no longer a paginator setting. `$this->paginate = ['contain' => [...], 'order' => [...]]` keeps the `order` and **silently discards the `contain`**, so associations are never loaded. The only trace is one `triggerWarning`: "Passing query options as paginator settings is no longer supported ... Extra keys found are: `contain`". `sortWhitelist` goes the same way — renamed `sortableFields` in 4.3, removed in 5.

**Fix:** Put containments (and conditions) on a query and pass that query to `paginate()`; keep only page, limit, maxLimit, allowedParameters, sortableFields, finder, scope and order in the settings array.

**How to apply:** After a major upgrade, grep for every `$this->paginate = [` and `paginate($x, $settings)` and check each key against `NumericPaginator::$_defaultConfig`. More generally: read the app's own warning log after the first real browse — framework changes that degrade instead of crashing never reach a test that only asserts status codes.

## An almost-empty dev database looks exactly like a broken migration

**Symptom:** "Some things are empty" in the browser after a framework upgrade.

**Cause:** Partly real bugs, but `io500_db_test` — what `default` points at — has no rows at all in `releases`, `submissions`, `listings` or `types`.

**Fix:** Separate the two before debugging. `mysqldump --no-data` prints `AUTO_INCREMENT=N` only for tables that have held rows, so one structure dump tells you which tables were ever populated without reading any data.

**How to apply:** When a page is empty after a migration, confirm the table has rows before reading code. And treat a template that assumes "at least one row exists" as a bug in its own right: `$next_release->release_date` was fatal, not empty, on a release-less database.

## Cake 5 kept TableRegistry but removed almost all of its static methods

**Symptom:** `Call to undefined method Cake\ORM\TableRegistry::remove()` - a fatal on the release-publishing action and on the CSV endpoint the public website reads. Everything else about the app worked, and no test reached either path.

**Cause:** `Cake\ORM\TableRegistry` still exists in Cake 5, so a grep for the class name finds nothing suspicious, but only `getTableLocator()` and `setTableLocator()` remain on it. `remove()`, `get()`, `exists()` and friends moved to the locator instance.

**Fix:** `TableRegistry::getTableLocator()->remove($alias)`.

**How to apply:** After a major upgrade, grep for `TableRegistry::` and keep only the calls that appear in `vendor/cakephp/cakephp/src/ORM/TableRegistry.php`'s `public static function` list. A class that survived an upgrade is not the same as its API surviving - and a fatal on a rarely-exercised admin action is exactly what a status-code test suite never sees.

## mysqldump writes views twice, and --no-data hides them

**Symptom:** A structure-only dump showed no `listings_submissions`, which led to the wrong conclusion that the join table the models name does not exist on the server.

**Cause:** `mysqldump` emits a throwaway `CREATE TABLE` / `SELECT 1 AS ...` stub where the view sits alphabetically, then the real `CREATE VIEW` at the **end** of the file, wrapped in `/*!50001 ... */` and carrying a `DEFINER` clause. In production `listings_submissions` is a `UNION ALL` view over all 83 `list_*` tables.

**Fix:** Take the **last** occurrence of the definition, and strip `DEFINER=` before loading it anywhere else - restoring it needs SUPER, which a normal account does not have, and `mysql` aborts at that statement.

**How to apply:** Check `information_schema.tables.table_type`, not the presence of a `CREATE TABLE`, before concluding a relation is missing. See `bin/shadow-db.sh`.

## Restyling an app from a sibling's design system (2026-11-28)

- **A static class audit misses runtime-generated classes.** A grep for `class="error-message"`
  across `templates/` says it is dead; Cake emits it for every form validation error. Same
  trap for `status-<id>` built by string concat and for anything a JS library injects
  (iziToast). Before deleting a rule, ask *who writes this class* — the template, the
  framework, or a script — not just whether the literal appears in the repo.
- **Catch-all descendant selectors are landmines for new markup.** `.submissions span { ... }`
  had exactly one intended consumer (a dead backup template) but matched every span on every
  submissions page, so new `.result-label` / `.date` chips silently came out as gray boxes.
  When a restyle makes new markup look wrong, suspect an inherited broad selector before
  suspecting the new rule.
- **Screenshot the result; HTTP 200 proves nothing about rendering.** The whole page walk
  returned 200 with the hero markup present and the hero still looked broken. Headless Chrome
  on the real HTML is what caught it. Trick that avoids needing a browser-automation
  dependency: `curl` the authenticated page, inject `<base href="http://localhost/">` so
  root-relative assets still resolve, then `google-chrome --headless --screenshot` the saved
  file. It renders the real markup against the live stylesheet.
- **Match the capture window to the thing you are capturing.** The first toast screenshot was
  blank because `--virtual-time-budget=8000` outran iziToast's `timeout: 7000` — the toast had
  opened and dismissed. Not a CSS bug; a measurement bug.
- **Restyling walks every page, so it finds the bugs a migration's spot-checks missed.**
  This phase surfaced a fatal `SelectQuery::isEmpty()` on the new-submission page, 162 calls
  to PHP's `_()` gettext alias instead of Cake's `__()`, a nav link to a controller that does
  not exist, wizard step icons that were invisible (white-on-white in a font the icon kit
  never shipped), a stylesheet referencing a `cake.css` that was never in the repo, and status
  chips that only covered four of six status rows. Treat "make it look right" as a full-app
  audit and budget for the bugs it turns up.
- **Port value-for-value, retune the rest.** Selectors that exist in both codebases get the
  sibling's exact values, so the two apps cannot drift. Components that exist in only one get
  mapped onto the shared palette instead of keeping their own colours — but say so in a
  comment, including where a derived value came from, or the next person reads it as drift.
- **Do not re-add dead code just to honour a "delete it in a separate commit" plan step.**
  If the file is being rewritten anyway, the separation buys nothing and costs a round trip.

## Running a second-opinion review (2026-11-28)

- **Verify a reviewer's claims before acting on them, especially the alarming ones.** All
  four security findings I acted on were re-tested by hand first: the SQLi with a timing
  probe (43.4 s vs 0.02 s), the upload RCE by serving a real `.php` through the directory,
  the authorization hole with a second logged-in session, the public JSON with no cookie at
  all. That took minutes and meant the writeup says "confirmed" rather than "reported".
  It also caught the reviewer's own caveat being the most important line in its report.
- **Check what your test account actually is.** `shadow_committee` had been given
  `is_superuser=1` during the shadow setup, so every "as committee" page walk in this
  project — mine included, for days — was really a superuser walk and proved nothing about
  the committee role. A privileged test account silently converts an authorization test
  into a smoke test.
- **Mitigation and cure are different things; say which one you shipped.** The `.htaccess`
  stops PHP executing under `webroot/files` on *this* Apache with `AllowOverride` on. It
  does nothing on nginx and nothing if the production vhost overrides it. The cure is
  moving uploads out of the document root. Shipping the mitigation is right; calling it the
  fix is not.
- **Separate "fixed" from "needs a decision" and resist the urge to merge them.** The
  contained fixes (whitelist, POST-only, escaping, a fatal template) went in immediately.
  The authorization model, CSRF and the upload relocation did not, because each can lock
  real users out or break the public site, and the person who owns that call is not me.
- **A restyle is an unusually good bug-finding exercise, but it is not a security review.**
  Walking every page for layout found broken pages; it did not find the SQLi, the open
  authorization or the executable upload directory. Those came from someone reading the
  controllers and permissions with fresh eyes. Budget a separate pass for that.

## A utility class named after a controller (2026-11-30)

`/status/edit/1` rendered as a small grey inline-block box. Cause: this app names its
wrappers after the controller — `<div class="status form content">` — and the restyle had
added a global `.status` utility for the status pill
(`background:#f0f0ef; display:inline-block; padding:3px 8px; text-transform:uppercase`).
The div matched it.

Found by injecting a `getComputedStyle` probe into the saved page and reading it back out of
`--dump-dom`, rather than by reading the stylesheet: the computed background named the
colour, and the colour named the rule. Worth remembering — a screenshot shows *that*
something is wrong, the computed style shows *which rule* did it.

Two lessons:
1. In an app that derives class names from controller and action, a single-word utility
   class is a landmine. `.status`, `.types`, `.form`, `.content` are all reachable as
   wrapper names. Scope element-level utilities (`span.status, strong.status`) or prefix
   them.
2. Scoping a base rule raises its specificity, so every modifier built on it has to be
   scoped in the same pass. `span.status` (0,1,1) would otherwise beat `.status-3` (0,1,0)
   and all the pills would go grey. I scoped the nine `.status-*` selectors in the same
   edit and checked the pills still rendered before calling it done.

## An error page that needs auth is not an error page (2026-11-30)

**What happened.** Phase 7 deleted `templates/layout/error.php` (it loaded a
`cake.css` that does not exist) and pointed `Error/error400.php` and
`error500.php` at `layout/default`. That layout renders
`element/header.php`, which calls `AuthLink->link()`. `AuthLink` asks the
authorization service whether the identity may reach each URL and throws
`RuntimeException: Could not find the authorization service in the request`
when the request has no `authorization` attribute.

Most exceptions are raised inside the controller, long after
`AuthorizationMiddleware` has set that attribute, so every page I walked
rendered fine. But an exception raised *earlier in the middleware queue*
leaves it unset — `BodyParserMiddleware` rejecting a malformed JSON body, for
instance. Rendering the 400 page then threw a second time and CakePHP fell
back to a bare 33-byte "An Internal Server Error Occurred". A caller sending
bad JSON got a 500 and no diagnosis.

**Rule.** An error template runs in a degraded request. Before putting one
inside the normal layout, check every element that layout renders for a
dependency on middleware state — auth identity, authorization service, CSRF
token, flash, session. Guard each on the attribute actually being present
(`$this->getRequest()->getAttribute('authorization') !== null`) rather than
assuming the middleware ran.

**Verification that would have caught it.** Walking real URLs only exercises
exceptions thrown from controllers. Trip one *before* the controller:

    curl -X POST -H 'Content-Type: application/json' --data-binary '{bad' <url>

A correct error page answers 400 with the full page body; a broken one answers
500 with 33 bytes.

**Related.** Do not "clean up" `ErrorController::initialize()` into nothing-ness
or remove the empty override — it exists precisely to keep the error path from
loading components it cannot satisfy.
