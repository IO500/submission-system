# Feature: 10-node lists show only 10-node results (and production lists show only production)

**Branch:** `ten-node-filter`

## Goal
When building a 10-node list (`ten` or `ten-production`), only show
submissions where `information_10_node_challenge = true`.
Symmetrically, when building a production list (`production` or
`ten-production`), only show submissions where `information_production = true`.

For `ten-production` both filters apply.

## Context
Types in DB (verified via shadow on 2026-05-26):
- `io500` — Research (full)
- `ten` — 10 Node Research
- `production` — Production
- `ten-production` — 10 Node Production
- `full`, `historical`, `scc` — unchanged

`SubmissionsController::build()` fetches both:
1. Previous-list rows (`$submissions`, line ~1447) via
   `ListingsSubmissions` containing `Submissions`.
2. New submissions since the last release (`$new_submissions`, line ~1488)
   directly on `Submissions`.

Both must be filtered.

## Steps
- [ ] In `src/Controller/SubmissionsController.php::build()`, near the top:
    ```php
    $is_ten_node = in_array($type_url, ['ten', 'ten-production'], true);
    $is_production = in_array($type_url, ['production', 'ten-production'], true);
    ```
- [ ] **New submissions query** (line ~1488): add to the WHERE:
    ```php
    if ($is_ten_node) {
        $where['Submissions.information_10_node_challenge'] = true;
    }
    if ($is_production) {
        $where['Submissions.information_production'] = true;
    }
    ```
      Adjust the existing `->where([...])` call accordingly.
- [ ] **Previous-list rows** (line ~1447): the flag is on the contained
      `Submissions`, not on `ListingsSubmissions`. Filter in PHP after the
      eager load — inside the existing `foreach ($submissions as $submission)`
      loop, `continue` when the submission fails either filter.
      Adjust `$total_new` and `$records` accordingly.
- [ ] Verify in browser (no DB queries — exercise via UI):
    - [ ] Build `ten` list → only `information_10_node_challenge=true` rows.
    - [ ] Build `ten-production` list → rows must be both 10-node AND
          production.
    - [ ] Build `production` list → only `information_production=true`.
    - [ ] Build `io500` (Research) list → unchanged behavior (no extra
          filter).
    - [ ] Build `full` / `historical` / `scc` → unchanged behavior.

## Out of scope
- Hiding production rows from the Research (`io500`/`ten`) lists — user
  only asked for the four cases above.
- Touching tests or hitting `io500_db` (shadow only, ask first).

## Review
_To be filled after implementation._
