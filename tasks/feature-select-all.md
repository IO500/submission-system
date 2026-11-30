# Feature: Select-all button in list builder

**Branch:** `select-all-builder`

## Goal
Add a single button in the list builder UI that toggles every row's
checkbox — checks all if any are unchecked, unchecks all if all are checked.
Includes duplicate-highlighted rows (user confirmed 2026-05-26).

## Context
`templates/Submissions/build.php` already loads jQuery and uses it for
row-click toggling (lines 167–175). Each row has
`<input name="selected[]" type="checkbox">` rendered at line 85.

## Steps
- [ ] In `templates/Submissions/build.php`, add a button (e.g.
      `<button type="button" id="toggle-all">Select all</button>`) just
      before the `<div class="table-responsive ...">` at line 56, sitting
      next to the existing fieldset summary.
- [ ] Extend the bottom `<script>` block (line 167) with a click handler:
    - Read all `input[name="selected[]"]` checkboxes.
    - If any are unchecked → check them all, label becomes "Deselect all".
    - If all are checked → uncheck them all, label becomes "Select all".
- [ ] Guard the existing `$("td").click(...)` handler so clicking the new
      button doesn't also trigger a row toggle (the button is outside
      `<td>` so already safe — but verify).
- [ ] Verify in browser:
    - [ ] Default load → some rows pre-checked (existing behavior).
    - [ ] Click "Select all" → every checkbox checked; label flips.
    - [ ] Click again → every checkbox unchecked; label flips back.
    - [ ] Toggle a single row manually, then click button → state still
          flips correctly based on majority/any-unchecked logic.
    - [ ] Form submit after select-all → `selected[]` contains every
          submission id.

## Out of scope
- Persisting selection across page reloads.
- Other features in sibling branches.

## Review
_To be filled after implementation._
