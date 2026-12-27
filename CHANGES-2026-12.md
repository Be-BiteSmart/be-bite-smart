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

**Scripts never fall back to a password login:** without a working key, SSH offered a password prompt, and logging in that way skips the restricted server script. A push could then have reported success without copying anything. A missing key now stops with `Permission denied`.

**Missing images are copied too:** pulling and pushing staging now also add media files the other side lacks, through the new `local-only-scripts/copy-staging-media.sh`, which can be run alone to retry. File lists are compared first, so matching files aren't sent again.
- Only adds; never overwrites or deletes. Files with the same name but a different size are listed for a person to decide. Alt text needed nothing, because it's in the database.
- Uses `tar` over the existing SSH keys, because `rsync` isn't available on the Windows machine.
- The server accepts only known media types in dated folders, checked outside the website first, so the push key can't be used to upload code.
- The list-and-compare code is in `copy-staging-media.sh`, not `common.sh` as planned: running it as its own script keeps a media failure from being reported as a failed database copy.
- Staging and local only. Doing the same for production is wanted later, and needs its own server script and key.

**Old local backups are deleted automatically:** `db-backups/` had reached 450 MB. After a successful pull or push, the scripts keep the newest 5 of each kind. This counts files rather than using their age, because after a quiet few months an age limit would leave only the newest one. Renamed backups are never deleted.

**Warning when staging and local run different versions:** the first real pull showed two headers at once, because staging had Better Block Editor 2.0.0 and WordPress 7.2 while local had 1.8.1 and 7.1.3. Status, pull and push now list differences in WordPress, the parent theme and active plugins; push also lists plugins it would turn on or off for staging. It warns and doesn't block, so an unreadable list can't stop a copy. Needs the new `versions` command in `read-staging-db.sh`.

**No header on phones (fixed on local and staging):** Better Block Editor's 2.0.0 update converted the "phones only" setting on the `mobile-header` group so that it was hidden on phones as well, in both the Header and Learning Hub Header template parts. Both now have `"@mobile":{"visibility":"visible"}` in both databases, and Janet confirmed the header shows on staging on mobile. Checked on the Team and Learning pages from 390px to 1244px wide. Production's phone header is fine as of 2026-12-26, so check it before updating that plugin there.

**Found, not fixed: two headers at exactly 681px wide.** The phone header stops at 681px and the desktop one starts at 681px, because their breakpoints are 681px and 680px. Setting both to 680px would fix it.

**Kept the old sync key and GitHub secret:** the automatic production to staging sync is wanted again eventually, so `staging-sync-deploy` and `DREAMHOST_STAGING_SYNC_SSH_KEY` stay. It will need a check for staging edits first.

**Live on DreamHost since 2026-12-26:** all four server scripts were uploaded (including `sync-to-staging-post.sh`, whose live copy was still the June version without the page cache purge) and the read key was added. Status, pulling, and pushing (database plus 12 missing media files) have all been run for real. Only the production to staging sync has not; it was tested with stand-ins.
