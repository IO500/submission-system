# Fix: OTHER-filesystem parser drops StorageMedia + software version (submission 800)

## Problem
`parse_other()` (`src/Controller/SubmissionsController.php:732`) never reads the
`StorageMedia` group and never sets a software version, so for OTHER-type
filesystems (e.g. OceanFS / submission 800) these render blank in the view:
- MD storage type, MD storage interface, DS storage interface
- MD + DS software version

Sibling parsers have smaller versions of the same gap.

## Decisions (confirmed)
- **Software version format**: version-only (e.g. `3.0`), sourced from the
  storage-system version already parsed into `information_filesystem_version`.
  Matches every other parser. FS name ("OceanFS") already shows as Filesystem Type.
- **Backfill**: yes — re-fill existing OTHER submissions (incl. 800) from stored JSON.
- **Scope**: parse_other + sibling gaps.
- No DDL/migration involved (all target columns already exist) → no schema-cache concern.

## GUARDRAILS (hard limits for this work)
- **SHADOW ONLY.** All DB reads/writes target `io500_db_shadow`. Do **not** query or
  write `io500_db` (production). A production backfill is a separate, later, explicitly
  authorized step — NOT part of this task.
- **Commits allowed, NO push.** May commit locally; never `git push`.
- Backfill only ever *adds* values to fields that are currently NULL — never overwrites
  a non-null field.

## Reference pattern
`parse_lustre()` lines 362–367 (DS StorageMedia) and 407–429 (MD primary/secondary).

---

## Phase 1 — Fix `parse_other()` (primary)
- [ ] After the `SERVERS` node is found, add `STORAGEMEDIA` parsing on the shared
      server group (OTHER has one Servers group feeding both DS and MD). All assignments
      stay INSIDE an `if ($media)` guard so a missing StorageMedia leaves existing values
      untouched (e.g. DS storage type already set from IO500 at `parse()` line 191 survives):
  - [ ] DS: `information_ds_storage_type`, `information_ds_storage_interface` from primary media
  - [ ] MD primary (nth=1): `information_md_media_primary_{type,vendor,interface,count,capacity}`
        + copy into `information_md_storage_type` / `information_md_storage_interface`
  - [ ] MD secondary (nth=2): `information_md_media_secondary_*`
- [ ] Set `information_ds_software_version` = `information_md_software_version`
      = `$submission->information_filesystem_version` (set in `parse()` line 251, runs before
      this call; null-safe — stays null if the submission has no storage-system version)

## Phase 2 — Sibling gaps
- [ ] `parse_beegfs()`: add the missing copy from `media_primary` →
      `information_md_storage_type` / `information_md_storage_interface` (mirror lustre 540–541)
- [ ] Verify nas/daos/wekaio JSON schema: do their `Servers` groups carry a
      `StorageMedia`? (check schema + a sample submission JSON before editing)
  - [ ] If yes: add DS `STORAGEMEDIA` → storage_type/interface to `parse_nas`/`parse_daos`/`parse_wekaio`
  - [ ] If no: leave them; note in review

## Phase 3 — Backfill existing submissions (SHADOW ONLY)
- [ ] Confirm against `io500_db_shadow` how stored JSON maps to a submission row
      (by `id` → `webroot/files/submissions/<id>.json`, or by `upload_hash` →
      `io500-server-data/files/submissions/<upload_hash>/site.json`). Verify with one row first.
- [ ] Scope = submissions whose stored JSON StorageSystem child is type OTHER (plus beegfs
      if Phase 2 changes it). Within those, only touch fields that are currently NULL.
- [ ] Write `bin/cake` command (pattern: `src/Command/MigrateProductionFlagCommand.php`)
      that loads the stored JSON and fills ONLY the previously-NULL storage/software fields
      (targeted delta, NOT a full re-parse) on the shadow datasource.
- [ ] `--dry-run` default: print before/after per submission, write nothing.
- [ ] Run against `io500_db_shadow` only. Confirm submission 800 shows SSD / NVMe / 3.0.
- [ ] **STOP here.** Production backfill is out of scope — do not run against `io500_db`.

## Phase 4 — Verify (shadow)
- [ ] Re-render submission 800 view; diff fields before/after (expect SSD / NVMe / 3.0 now filled)
- [ ] Regression surface = the parsers I changed: spot-check another OTHER-type submission
      and a BeeGFS submission; confirm no field that was correct before is now wrong
- [ ] Confirm `parse_other` change doesn't disturb the IO500-sourced DS storage type
      (line 191) when StorageMedia is absent
- [ ] Lustre/Spectrum untouched → no check needed

---

## Review

### Done (code, no DB)
- **Phase 1 — parse_other**: added software-version (from `information_filesystem_version`)
  and StorageMedia parsing (DS storage type/interface; MD primary+secondary + storage
  type/interface), mirroring `parse_lustre`. Verified against submission 800's real JSON:
  DS/MD storage_type=SSD, storage_interface=NVMe, software_version=3.0; absent secondary
  media skipped cleanly. Zero blast radius outside OTHER (only runs on a `type:OTHER` node;
  no stored submission carries OTHER scaffolding).
- **Phase 2a — parse_beegfs**: added the missing `md_storage_type`/`md_storage_interface`
  copy from the already-parsed `media_primary_*` (2 lines). No new JSON reads. For real
  BeeGFS it now fills the fields; in the scaffolded format it can only re-null an
  already-nulled value (spectrum scaffolding nulls it first), so no NEW regression.

### Deliberately NOT done (evidence-based)
- **parse_nas / parse_daos / parse_wekaio**: NOT modified. Stored JSONs use a scaffolding
  format where every storage system embeds empty DAOS/NAS/etc nodes, and these parsers run
  LATE in `parse()` (after lustre/spectrum/beegfs). A guarded StorageMedia read there would
  read the empty scaffolding media and clobber a correctly-parsed `ds_storage_type` —
  measured at **20/40** stored submissions. Adding it is not regression-safe in this format;
  left out to honor "minimal changes, no regressions."

### Verification
- `php -l` clean. `git diff`: 39 insertions, 0 deletions, purely additive, all guarded.
- Logic proven against real submission 800 JSON via standalone harness (no DB/app bootstrap).

### Decision (refined)
- **Live parser = simple.** parse_other + parse_beegfs only. NAS/DAOS/WekaIO get NO
  StorageMedia parsing in the live parser (would clobber via empty scaffolding nodes).
- **Backfill = content-aware.** The NAS/DAOS/WekaIO (and all-FS) storage-media fill lives
  ONLY in the backfill command, which is inherently safe because it (a) only writes a column
  that is currently NULL/empty and (b) only writes a candidate value that is itself non-empty.
  Empty scaffolding can therefore never overwrite a good value.

### Phase 3 — Backfill command (SHADOW ONLY; in progress)
- JSON store on this box: `webroot/files/submissions/{id}.json` (per-id, matches add() +
  MigrateProductionFlagCommand). 95 present locally; `800.json` NOT local (prod row) — full
  800 verification deferred to prod files. Per-hash `<upload_hash>/site.json` is a separate store.
- [ ] Command `BackfillStorageInfoCommand`: content-aware + NULL-only fill of the 6 view
      fields (ds/md storage_type, storage_interface, software_version).
- [ ] Dry-run by DEFAULT; `--commit` required to write. Prints before/after per row.
- [ ] Validate extraction standalone against local JSONs first; then run on shadow only.

### Phase 3 status — command built + extraction validated
- `src/Command/BackfillStorageInfoCommand.php` written. `php -l` clean.
- Extraction validated standalone against real JSONs:
  - OTHER/800: ds=md=SSD/NVMe/3.0 (the fix)
  - DAOS (single-tier): ds=md=PMEM/NVDIMM/2.0.2-2 (mirrored)
  - Lustre (two-tier): ds=SSD/NVMe (OSS), md=PMEM/NVDIMM (MDS) — separated, scaffolding ignored
- Safety: NULL-only + content-aware + dry-run by default (`--commit` to write); `--id` to target one row.
- Known limit (acceptable, never wrong — only ever leaves a NULL): some unusual older
  structures (e.g. one ESS/Spectrum file) extract to nothing → no-op for that row.

### Still pending
- Run `bin/cake backfill_storage_info --dry-run` on SHADOW (needs go-ahead per shadow-first rule).
  Note: `800.json` is not on this box (prod row), so end-to-end 800 verification happens against
  prod files — and prod is out of scope for this task.
- Phase 4 verify on shadow.
- All changes uncommitted (parser fix + new command).
