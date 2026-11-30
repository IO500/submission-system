# Per-release checklist

## Goal
Admins maintain a checklist on each release. Items are pending or done. Each item records who last changed it and when. The item list itself varies per release.

## Storage
Single `checklist` JSON column on `releases` (no new tables). Two releases/year, display-only — joins/indexes not worth it.

JSON shape:
```json
[
  {
    "key": "verify-bof-slides",
    "label": "Verify BoF slides uploaded",
    "status": "pending",
    "changed_by_id": 42,
    "changed_at": "2026-05-13T14:22:00+00:00"
  }
]
```

- `key`: stable slug — rename `label` without losing state.
- `status`: `"pending"` | `"done"`.
- `changed_by_id`: `users.id` (resolve to display name at render time).
- `changed_at`: ISO 8601 string.

## Permissions
Admins only — both toggling and editing the item list. Gate via the existing `AuthLink` helper (CakeDC permission rules) the same way `ReleasesController::edit` is gated today.

## Steps
- [ ] Migration: `AddChecklistToReleases` — `addColumn('checklist', 'json', ['null' => true, 'default' => null])`.
- [ ] Entity: add `checklist` to `$_accessible` on `src/Model/Entity/Release.php`. Cake auto-casts `json` columns to PHP arrays — no custom mutators.
- [ ] Controller — three actions on `ReleasesController`:
  - `checklist($id)` — GET, renders the checklist page. Eager-load distinct user ids referenced by `changed_by_id` so the view can map id → display name in one query.
  - `toggleChecklistItem($id)` — POST. Body: `item_key`, `status`. Finds the item by `key`, sets `status`, `changed_by_id` = session `Auth.User.id`, `changed_at` = `FrozenTime::now()->toIso8601String()`. Saves the release. Redirects back.
  - `editChecklistItems($id)` — GET/POST. Admin page to add/remove/rename items (label + key). Preserves existing `status`/`changed_*` for items whose `key` is unchanged.
- [ ] Templates:
  - `templates/Releases/checklist.php` — one row per item: label, checkbox/toggle (postLink to `toggleChecklistItem`), "Last updated by {user} on {date}" or "Never" when null.
  - `templates/Releases/edit_checklist_items.php` — add/remove/rename rows; submit replaces the JSON.
- [ ] Nav:
  - `templates/Releases/index.php` — AuthLink "Checklist" icon per row next to view/edit.
  - No top-nav entry — per-row icon on the Releases index is enough.
- [ ] Verify:
  - `bin/cake migrations migrate` runs cleanly.
  - Toggle item as admin → `changed_by_id`/`changed_at` populate.
  - Rename a label → state preserved (matched by `key`).
  - Non-admin → AuthLink hides the link and the action denies the request.

## Review

**Implemented:**
- Migration `20260513120000_AddChecklistToReleases` — nullable JSON `checklist` column on `releases`. Applied to `io500_db_shadow`.
- `Release` entity — `checklist` added to `$_accessible` + property docblock. Cake auto-casts the JSON column to/from PHP arrays.
- `ReleasesController` — added `checklist($id)`, `toggleChecklistItem($id)` (POST-only, flips pending↔done), `editChecklistItems($id)` (preserves state across rename by matching on `key`).
- Templates — `templates/Releases/checklist.php` (one row per item with toggle + "Last updated by X on Y") and `templates/Releases/edit_checklist_items.php` (existing items + 5 blank rows for new ones; rename preserves state).
- Index — `fa-list-check` icon added to per-row action cell on `templates/Releases/index.php`. Uses `AuthLink` so it's hidden from non-admins.

**Verified:**
- PHP `-l` clean on all touched files.
- Migration applied successfully (`bin/cake migrations migrate`).
- JSON round-trip smoke test via a one-off PHP script: array saved → re-fetched as PHP array. Restored to NULL.

**Not verified (needs in-browser check):**
- Admin-only gating depends on existing CakeDC permission rules. Confirm a non-admin user sees the icon hidden and the actions deny.
- The toggle button UX (checkbox icon click) in real browsers.
- `tests/Fixture/ReleasesFixture.php` was not updated with the new column — only matters if tests reference Releases.
