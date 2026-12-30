# Local database scripts

Run these on your own computer to copy databases between production, staging and your Local site. They never run on the server or in GitHub Actions.

| Script | What it does | What it replaces |
|---|---|---|
| `./staging-db-status.sh` | Lists recent edits on staging, what is open in the editor right now, and any version differences | Nothing |
| `./pull-staging-db.sh` | Copies staging to local | Your **whole local** database |
| `./push-local-db-to-staging.sh` | Copies local to staging | The **whole staging** database |
| `./pull-live-db.sh` | Copies production to local (database only) | Your **whole local** database |
| `./copy-staging-media.sh pull` or `push` | Adds images and PDFs that local (`pull`) or staging (`push`) is missing | Nothing; it only adds |

Nothing here can write to production.

## Everyday use

Start the site in Local, then in Git Bash:

```bash
cd app/public/wp-content/local-only-scripts
./pull-staging-db.sh
```

Another admin edits posts directly on staging, and these copies **replace, they don't merge**. So:

1. **Pull staging before you start local work.** This brings down their edits and account.
2. **Work locally.**
3. **Push.** The script first lists what was edited on staging since your last pull or push.
   - Nothing listed: type `replace staging` to continue.
   - Edits listed: cancel, copy those posts into local by hand, then push. Don't pull at this point; it would replace your local work.

Database copies leave out Wordfence's tables, which is [on purpose](../server-scripts/README.md#why-wordfence-is-production-only). A push also leaves staging's user accounts and passwords alone, so create accounts on staging and pull them down. What the edit list can't detect is covered in the [server README, Step 7](../server-scripts/README.md#7-checking-pulling-and-pushing-stagings-db-from-your-machine).

## WordPress and plugin versions

A copy moves the database and media, **not** WordPress itself or its plugins. If one side is older, pages can look wrong (for example two headers at once), or lose settings when someone saves them. The status, pull and push scripts compare both sides and list any differences.

- **After a pull:** update WordPress and the listed plugins on local to match staging, and install any that say `not installed`.
- **Before a push:** make the versions match first. The list also shows plugins the push would turn on or off for staging, because that setting is in the database.
- **"Database Update Required" in wp-admin:** don't click it straight after a pull. It usually means your local WordPress is older than the database. Update WordPress to staging's version and the message goes away.

It's a warning only, and the versions of our own theme and plugins aren't checked, since those come from git.

## Images and PDFs

Pulling and pushing staging also add any media files the other side is missing. The two file lists are compared first, so files both sides already have are not sent again.

- **Files are never overwritten or deleted.** To remove one, delete it on **both** staging and local; otherwise the next pull or push adds it back.
- **Alt text, titles and captions** are in the database, so they are copied with it, even when the image file isn't.
- **"Same name but different size"** means the file was changed on one side, for example an image replaced under the same name. It is only listed, so decide which version you want and copy that one by hand. A replacement with exactly the same size isn't noticed.
- **What's included:** jpg, png, gif, webp, avif, svg, pdf, docx, mp4 and mp3 files in the dated folders (`uploads/2026/03/`). Plugin folders in `uploads/` are left alone.
- **`pull-live-db.sh` doesn't copy media**, so images added on production since your last copy will be missing locally.

## First-time setup

The site must already be [set up in Local](../README.md#quick-start-setting-up-locally).

1. Create your private settings file:
   ```bash
   cp config.example.sh config.sh
   ```
2. Fill in every `CHANGE_ME` in `config.sh`. Comments in the file say where to find each value.
3. Get the SSH keys the scripts use. Each needs its own line in the server's `authorized_keys`; see the server README, [Step 4](../server-scripts/README.md#4-set-up-ssh-keys) and [Step 7](../server-scripts/README.md#7-checking-pulling-and-pushing-stagings-db-from-your-machine). A new developer should make their own keys, not share someone else's.
4. Test the setup with `staging-db-status.sh`. It only reads, so it can't change anything.
   1. Start the site in Local.
   2. Open a **Git Bash** terminal. In VS Code: **Terminal > New Terminal**, then choose **Git Bash** from the dropdown next to the **+**. PowerShell and Command Prompt won't work.
   3. Go to this folder. In Git Bash, `C:\Users\you` is written `/c/Users/you`:
      ```bash
      cd /c/path/to/your-site/app/public/wp-content/local-only-scripts
      ```
   4. Run the script. The `./` means "in this folder", so it only works after the `cd`:
      ```bash
      ./staging-db-status.sh
      ```

   **It worked** if you see a list of recent edits on staging. The first time, it says `No earlier pull or push recorded` and shows the latest 10.

   **If it says `Permission denied`**, the server doesn't recognise your key yet, so go back to the SSH keys step above. For other messages, see [When something goes wrong](#when-something-goes-wrong).

**`config.sh` must never be committed.** Git ignores it, and this repo is public. If you add a setting, put a placeholder in `config.example.sh` and the real value only in `config.sh`.

## Undoing a copy

- **After a pull:** your old local database is in `app/public/db-backups/local-backup-<date>.sql`. In Local, right-click the site, choose **Open Site Shell**, and run the `wp db import` command the script printed.
- **Media files** that were added stay after you restore a database. They do no harm.
- **After a push:** staging was backed up on the server first. The script prints the restore command, which you run over SSH.

## Old backups

Backups are saved in `app/public/db-backups/`. After each successful pull or push, the scripts keep the **newest 5 of each kind** and permanently delete the rest: `local-backup`, `staging-pull`, `remote-pull` (production) and `pushed-to-staging`.

- **To keep one for good, rename it.** Add anything before `.sql`, for example `local-backup-20260831-212557-before-redesign.sql`. Only files with the exact automatic name are ever deleted.
- **To keep more or fewer**, change `KEEP_BACKUPS` in `common.sh`.
- **On the server**, staging's own backups are deleted after 7 days, whenever someone pushes.

## When something goes wrong

| Message | What to do |
|---|---|
| `No config.sh yet` or `isn't filled in` | Finish the setup steps above |
| `points to something that doesn't exist` | Local was probably updated and renamed a folder. Correct that path in `config.sh` |
| `Could not read the local database` | Start the site in Local. If it's running, check `DB_PORT_OVERRIDE` against its Database tab |
| `Could not read staging's recent edits` | The line above it gives the reason, usually a missing SSH key or a server script that hasn't been uploaded |
| `Could not compare WordPress and plugin versions` | The copy still works. Usually `read-staging-db.sh` on the server is out of date; upload the current template |
| `the media files were not` | The database copy worked. Run only the `copy-staging-media.sh` command it shows; **don't** repeat a pull, which would replace your local work |
| `Staging was edited after you checked it` | Nothing was changed. Run the push again to see the new edit |
