# Feature: Copy description from previous list

**Branch:** `copy-previous-description`

## Goal
When an admin opens the list builder for a new release/type, the description
textarea should be pre-populated with the description of the most recent
existing list of the same type. The admin can still edit before saving.

## Context
`SubmissionsController::build()` already fetches `$listing` — the previous
listing of the same type, or (when no prior list of that type exists) the
historical fallback. The `Listing` entity has a `description` field
(`src/Model/Entity/Listing.php`).

Today, `templates/Submissions/build.php:48` renders an empty textarea with
just a placeholder. The previous description is never surfaced.

## Steps
- [ ] In `src/Controller/SubmissionsController.php::build()`, after both
      branches that populate `$listing` (normal at line ~1405 and historical
      fallback at line ~1430), capture
      `$previous_description = $listing->description ?? '';`
- [ ] `$this->set('previous_description', $previous_description);` before
      the view renders.
- [ ] In `templates/Submissions/build.php:48`, add
      `'value' => $previous_description` to the existing
      `$this->Form->control('description', [...])` call. Keep `required`.
- [ ] Verify in browser:
    - [ ] Open builder for a release+type that has a prior listing →
          textarea pre-filled with that prior description.
    - [ ] Open builder where no prior of this type exists (novel/historical
          fallback) → textarea pre-filled with the historical description.
    - [ ] Edit and save → modified text persists in the new listing.

## Out of scope
- Other features in sibling branches.
- Tests / DB queries against `io500_db` (shadow only, ask first).

## Review
_To be filled after implementation._
