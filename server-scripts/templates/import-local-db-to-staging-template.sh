#!/bin/bash

# import-local-db-to-staging.sh
# Imports a developer's LOCAL database dump into staging, replacing whatever
# is currently there. Backs staging up first so the push is reversible.
#
# This is the local -> staging counterpart to sync-staging-db.sh (which does
# prod -> staging). It exists so a developer can push their local WordPress
# content/DB changes to staging for manual review, without ever touching
# production.
#
# Security note: this script is invoked via a forced `command=` in
# authorized_keys (see authorized_keys_template, "local-push-deploy" key),
# so a leaked key can ONLY ever run this script — never arbitrary shell, and
# never against anything but the hardcoded STAGING_PATH below. The dump
# itself arrives as raw stdin (piped by push-local-db-to-staging.sh) — it is
# DATA, not a command, so it can't expand the blast radius of the key beyond
# "whatever wp db import does with untrusted SQL," which is the same trust
# boundary sync-staging-db.sh already accepts for production's export.
#
# With the command "media", stdin is instead a tar of media files to add. Only
# files of known media types that staging lacks are added; nothing is replaced.
#
# Otherwise the command must be "expect=<epoch seconds>":
# the latest staging edit the developer saw before confirming. It is matched
# against a digits-only pattern. If staging has been edited since, the import
# is refused so nobody's WordPress edit is silently lost. Neither command is
# ever executed.
#
# Usage: Called automatically via SSH forced command (stdin = the SQL dump).
#   Not meant to be run interactively without piping a dump in first.
# Location: /home/USER/ on DreamHost server
# Trigger: local-only-scripts/push-local-db-to-staging.sh via restricted SSH key

set -e

STAGING_PATH="/home/USER/staging.SITENAME.org"
LOCAL_URL_PATTERN='https?://bebitesmart\.local'
STAGING_URL="https://staging.SITENAME.org"
TMP_DIR="/home/USER/tmp"
DUMP_FILE="$TMP_DIR/local-push-$(date +%s).sql"
# Shares the SAME lock file as sync-staging-db.sh, deliberately: this script
# and the prod->staging sync both write to staging's DB, so they
# must never run concurrently. Whichever one wins the lock finishes cleanly;
# the other waits/fails and can just be re-run.
LOCK_FILE="/home/USER/sync-staging-db.lock"
BACKUP_DIR="/home/USER/staging-db-backups"

if [[ "${SSH_ORIGINAL_COMMAND:-}" == "media" ]]; then
  EXPECTED_EDIT=""
elif [[ "${SSH_ORIGINAL_COMMAND:-}" =~ ^expect=([0-9]+)$ ]]; then
  EXPECTED_EDIT="${BASH_REMATCH[1]}"
else
  echo "ERROR: Missing the expected latest-edit time. Use the current push-local-db-to-staging.sh." >&2
  exit 1
fi

mkdir -p "$TMP_DIR" "$BACKUP_DIR"

# Fail-closed environment check FIRST, before touching anything. This must
# run before any import/backup step — the whole point is that a misconfigured
# STAGING_PATH (or a copy-paste of this template gone wrong) can never let a
# local dump land on production. Same pattern as sync-to-staging-post.sh.
HTTP_HOST=$(wp option get siteurl --path="$STAGING_PATH" 2>/dev/null || echo "")
if [[ -z "$HTTP_HOST" ]]; then
  echo "ERROR: Failed to retrieve siteurl (wp command returned empty). Aborting import." >&2
  exit 1
fi
if [[ ! "$HTTP_HOST" =~ staging\. ]]; then
  echo "ERROR: Not running on staging environment. Aborting import." >&2
  echo "Current siteurl: $HTTP_HOST" >&2
  exit 1
fi

# Prevent overlapping runs (with sync-staging-db.sh, and with itself)
exec 200>"$LOCK_FILE"
flock -n 200 || { echo "Sync already running, exiting." >&2; exit 1; }

# Prints "size<TAB>path" for each media file under a folder.
# Keep identical in read-staging-db.sh, import-local-db-to-staging.sh and
# copy-staging-media.sh: it decides what may be copied, on both sides.
media_list() {
  (cd "$1" && find . -regextype posix-extended -type f \
    -iregex '\./20[0-9]{2}/[0-9]{2}/[^/]+\.(jpe?g|png|gif|webp|avif|svg|pdf|docx|mp4|mp3)' \
    ! -iregex '.*\.(php[0-9]*|pht|phtml|phar)\..*' \
    ! -name '*[[:cntrl:]]*' -printf '%s\t%P\n')
}

if [[ "$SSH_ORIGINAL_COMMAND" == "media" ]]; then
  UPLOADS="$STAGING_PATH/wp-content/uploads"
  # Unpacked and checked outside the website first, so nothing unexpected is
  # ever reachable from the web, even briefly.
  MEDIA_TMP=$(mktemp -d "$TMP_DIR/media-XXXXXX")
  trap 'rm -rf "${MEDIA_TMP:?}"' EXIT
  cat > "$MEDIA_TMP/bundle.tar"
  mkdir "$MEDIA_TMP/files"
  tar -C "$MEDIA_TMP/files" --no-same-owner --no-same-permissions -xf "$MEDIA_TMP/bundle.tar"

  media_list "$MEDIA_TMP/files" > "$MEDIA_TMP/list"
  # Anything unpacked that media_list doesn't recognise (code, links, files in
  # other folders) means the bundle can't be trusted, so none of it is used.
  TOTAL=$(find "$MEDIA_TMP/files" ! -type d -printf x | wc -c)
  if (( TOTAL == 0 || TOTAL != $(wc -l < "$MEDIA_TMP/list") )); then
    echo "ERROR: The bundle is empty or contains something other than media files. Nothing was added." >&2
    exit 1
  fi

  ADDED=0
  while IFS=$'\t' read -r _ path; do
    if [[ -e "$UPLOADS/$path" || -L "$UPLOADS/$path" ]]; then
      continue
    fi
    mkdir -p "$UPLOADS/${path%/*}"
    chmod 644 "$MEDIA_TMP/files/$path"
    mv -n "$MEDIA_TMP/files/$path" "$UPLOADS/$path"
    ADDED=$((ADDED + 1))
  done < "$MEDIA_TMP/list"
  echo "Added $ADDED media file(s) to staging."
  exit 0
fi

# Clean up this run's dump file no matter how the script exits
trap 'rm -f "$DUMP_FILE"' EXIT

# Purge stale dump files left behind by previous failed runs (>1 day old)
find "$TMP_DIR" -name "local-push-*.sql" -mtime +1 -delete 2>/dev/null || true

# 1. Read the incoming dump from stdin (piped by push-local-db-to-staging.sh)
echo "Receiving local database dump..."
cat > "$DUMP_FILE"

if [[ ! -s "$DUMP_FILE" ]]; then
  echo "ERROR: Received empty dump — aborting before touching staging's DB." >&2
  exit 1
fi

# Refuse if staging was edited after the developer checked it. Done after the
# upload, right before the backup, to leave as small a gap as possible.
# Keep this filter identical to CONTENT in read-staging-db.sh.
PREFIX=$(wp db prefix --path="$STAGING_PATH")
LATEST_EDIT_SQL="SELECT TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', MAX(p.post_modified_gmt))
  FROM ${PREFIX}posts p WHERE p.post_type <> 'revision' AND p.post_status <> 'auto-draft'"
# Keep only the number: PHP can print warnings into WP-CLI's output. If the
# query fails, this is empty, never matches, and the import is refused.
LATEST_EDIT=$(wp db query --skip-column-names --path="$STAGING_PATH" <<< "$LATEST_EDIT_SQL" \
  | grep -E '^[0-9]+$' | tail -n 1)
if [[ "$LATEST_EDIT" != "$EXPECTED_EDIT" ]]; then
  echo "ERROR: Staging was edited after you checked it. Nothing was changed." >&2
  echo "Run the push again to see the new edits." >&2
  exit 1
fi

# 2. Back up staging's CURRENT database before overwriting it, so this is
# reversible if the push turns out to be a mistake.
BACKUP_FILE="$BACKUP_DIR/staging-pre-local-push-$(date +%Y%m%d-%H%M%S).sql"
echo "Backing up staging's current database to $BACKUP_FILE ..."
wp db export "$BACKUP_FILE" --path="$STAGING_PATH"

# Keep a week of these backups, not just one day like the tmp dump cleanup —
# this is the actual rollback point for staging, worth more retention.
find "$BACKUP_DIR" -name "staging-pre-local-push-*.sql" -mtime +7 -delete 2>/dev/null || true

# 3. Import the pushed dump
echo "Importing local database into staging..."
wp db import "$DUMP_FILE" --path="$STAGING_PATH"

# 4. Rewrite URLs (local -> staging), same flags as sync-staging-db.sh
echo "Rewriting URLs from local to staging..."
wp search-replace "$LOCAL_URL_PATTERN" "$STAGING_URL" \
  --path="$STAGING_PATH" \
  --all-tables \
  --skip-columns=guid \
  --precise \
  --regex

# 5. Run the same post-sync cleanup as the prod->staging sync (Wordfence
# deactivation, only if present) — staging should never be left in a state
# where Wordfence is active, regardless of which sync path put it there.
echo "Running post-sync cleanup..."
/home/USER/sync-to-staging-post.sh

echo "Staging synced from local at $(date)"
echo "Restore point (staging's pre-push DB): $BACKUP_FILE"
echo "  To undo: wp db import \"$BACKUP_FILE\" --path=\"$STAGING_PATH\""
