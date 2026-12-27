# Local database scripts

Run these on your own computer to copy databases between production, staging and your Local site. They never run on the server or in GitHub Actions.

| Script | What it does | What it replaces |
|---|---|---|
| `./staging-db-status.sh` | Lists recent edits on staging, and what is open in the editor right now | Nothing |
| `./pull-staging-db.sh` | Copies staging to local | Your **whole local** database |
| `./push-local-db-to-staging.sh` | Copies local to staging | The **whole staging** database |
| `./pull-live-db.sh` | Copies production to local | Your **whole local** database |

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

Copies are database only (no uploaded images) and leave out Wordfence's tables, which is [on purpose](../server-scripts/README.md#why-wordfence-is-production-only). What the edit list can't detect is covered in the [server README, Step 7](../server-scripts/README.md#7-checking-pulling-and-pushing-stagings-db-from-your-machine).

## First-time setup

The site must already be [set up in Local](../README.md#quick-start-setting-up-locally).

1. Create your private settings file:
   ```bash
   cp config.example.sh config.sh
   ```
2. Fill in every `CHANGE_ME` in `config.sh`. Comments in the file say where to find each value.
3. Get the SSH keys the scripts use. Each needs its own line in the server's `authorized_keys`; see the server README, [Step 4](../server-scripts/README.md#4-set-up-ssh-keys) and [Step 7](../server-scripts/README.md#7-checking-pulling-and-pushing-stagings-db-from-your-machine). A new developer should make their own keys, not share someone else's.
4. Run `./staging-db-status.sh`. It changes nothing, so it's a safe first test.

**`config.sh` must never be committed.** Git ignores it, and this repo is public. If you add a setting, put a placeholder in `config.example.sh` and the real value only in `config.sh`.

## Undoing a copy

- **After a pull:** your old local database is in `app/public/db-backups/local-backup-<date>.sql`. In Local, right-click the site, choose **Open Site Shell**, and run the `wp db import` command the script printed.
- **After a push:** staging was backed up on the server first. The script prints the restore command, which you run over SSH.

## When something goes wrong

| Message | What to do |
|---|---|
| `No config.sh yet` or `isn't filled in` | Finish the setup steps above |
| `points to something that doesn't exist` | Local was probably updated and renamed a folder. Correct that path in `config.sh` |
| `Could not read the local database` | Start the site in Local. If it's running, check `DB_PORT_OVERRIDE` against its Database tab |
| `Could not read staging's recent edits` | The line above it gives the reason, usually a missing SSH key or a server script that hasn't been uploaded |
| `Staging was edited after you checked it` | Nothing was changed. Run the push again to see the new edit |
