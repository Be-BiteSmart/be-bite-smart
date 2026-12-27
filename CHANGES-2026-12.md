# Changes — December 2026

## 2026-12-26 — Check staging for other admins' edits before replacing its database

**What it does and why:** another WordPress admin edits posts directly on staging, and pushing the local database replaced staging's after a plain `y`. A push now first lists what was edited on staging since the last pull or push (when, by whom, which post) and what is open in the editor right now. It then needs `replace staging` typed out, and the server refuses it if anything was edited after the list was shown. Staging can also be pulled down to local.

- `server-scripts/templates/read-staging-db-template.sh` (new): read-only `status` and `export`, behind its own restricted SSH key.
- `import-local-db-to-staging-template.sh`: requires the latest-edit time the developer saw, and stops before the backup and import if it changed.
- `local-only-scripts/` (moved into this repo later the same day, see below): new `staging-db-common.sh` (now `common.sh`), `staging-db-status.sh` and `pull-staging-db.sh`; updated `push-local-db-to-staging.sh`.
- `playwright.yml`: removed the disabled "Sync production to staging" step. `deploy-staging` stays disabled.
- `server-scripts/README.md`, `README.md`, `testing.md`: corrected the claims that CI refreshes staging on every PR.

**Decisions:**
- No activity-tracking plugin, which was the original idea. WordPress already stores edit times, revisions and edit locks, so nothing needs installing and existing edits show up too.
- Guides and guide chapters keep no revisions here, so the editor's name falls back to the edit lock, then to "unknown".
- The last-sync time is stored in the local database (`bbs_last_staging_sync` option), not in a file as planned. A file would go stale after restoring a backup or running `pull-live-db.sh`, and would then hide edits.

**Wordfence exclusion fixed in `push-local-db-to-staging.sh`:** its table list used the prefix `wp_` instead of `bbs_wp_`, so every push copied local's 24 leftover Wordfence tables to staging. It now looks the tables up by the real prefix. Wordfence stays deliberately off on staging because it interferes with the tests; this keeps its old block lists and settings out too.

**Same exclusion fixed in `sync-staging-db-template.sh` (production to staging):** it passed `--exclude_tables` once per table and WP-CLI only keeps the last, so nearly all of production's Wordfence tables were copied. It now uses the same lookup, so the table list no longer needs maintaining.

**Local scripts moved into the repo:** `local-only-scripts/` used to sit outside git, so it had no history and another developer couldn't get it. Personal values (server login, key locations, Local's file paths) now live in `config.sh`, which is gitignored because the repo is public; `config.example.sh` is the committed template. The site folder is worked out from the scripts' own location. `pull-live-db.sh` now shares the same settings and `wp` wrapper, with the same steps as before. Setup and daily use are in `local-only-scripts/README.md`.

**Not live yet:** the updated `sync-staging-db.sh` and both of the scripts above need uploading to DreamHost and the read key needs creating (README Step 7). Tested with stubbed SSH and WP-CLI against a copy of the database, not on the real server.
