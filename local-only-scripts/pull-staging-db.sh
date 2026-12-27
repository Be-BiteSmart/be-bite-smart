#!/bin/bash
set -euo pipefail

# ============================================
# WordPress: Pull staging's DB down to local
# Run this BEFORE starting local work, so your copy includes the other
# admin's edits. It replaces the whole local database; it does not merge.
# Uses a restricted SSH key that can only read staging.
#
# run with ./pull-staging-db.sh
# ============================================

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

TIMESTAMP=$(date +"%Y%m%d-%H%M%S")
mkdir -p "$BACKUP_DIR"
LOCAL_BACKUP="$BACKUP_DIR/local-backup-$TIMESTAMP.sql"
PULL_FILE="$BACKUP_DIR/staging-pull-$TIMESTAMP.sql"

show_staging_status
show_version_differences pull

echo "This will REPLACE your whole local database with a copy of staging."
echo "Any local database changes you haven't pushed will be gone (a backup is saved first)."
echo "Images and PDFs that local is missing are added afterwards. None are replaced or deleted."
read -r -p "Continue? (y/N) " CONFIRM
if [[ "$CONFIRM" != "y" && "$CONFIRM" != "Y" ]]; then
  echo "Aborted."
  exit 0
fi

cd "$LOCAL_PATH"

echo "1/4  Downloading staging's database..."
remote_ssh "$STAGING_READ_KEY" export < /dev/null > "$PULL_FILE"
# mysqldump writes this line last, so its absence means a cut-off download.
if ! tail -n 5 "$PULL_FILE" | grep -q -- '-- Dump completed'; then
  echo "ERROR: The download is incomplete. Your local database was not changed." >&2
  exit 1
fi

echo "2/4  Backing up local DB to $LOCAL_BACKUP ..."
wp db export "$LOCAL_BACKUP"

# From here on local is being changed, so say how to undo if a step fails.
# (EXIT, not ERR: an ERR trap doesn't fire for failures inside the wp function.)
trap '[[ $? -eq 0 ]] || echo "ERROR: The pull did not finish. To restore: wp db import \"$LOCAL_BACKUP\"" >&2' EXIT

echo "3/4  Importing into local DB..."
wp db import "$PULL_FILE"

echo "4/4  Rewriting URLs: staging -> $LOCAL_URL"
wp search-replace "$STAGING_URL_PATTERN" "$LOCAL_URL" \
  --all-tables \
  --skip-columns=guid \
  --precise \
  --regex

# WP Super Cache keeps serving old pages after the DB changes underneath it.
wp eval 'if (function_exists("wp_cache_clear_cache")) { wp_cache_clear_cache(); }'

# When the list was read, not now: an edit made during the download is then
# listed again next time rather than missed.
save_sync_time "$STAGING_NOW"
trap - EXIT

echo ""
MEDIA_OK=yes
"$SCRIPT_DIR/copy-staging-media.sh" pull || MEDIA_OK=no

echo ""
echo "Done. Local DB now mirrors staging (Wordfence tables excluded)."
echo "  Local backup (pre-pull): $LOCAL_BACKUP"
echo "  To undo: wp db import \"$LOCAL_BACKUP\""
if [[ "$MEDIA_OK" == "no" ]]; then
  echo ""
  echo "The database was copied, but the media files were not." >&2
  echo "Don't run the pull again. Retry only the media: ./copy-staging-media.sh pull" >&2
  exit 1
fi

prune_backups
