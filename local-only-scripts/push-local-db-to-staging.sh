#!/bin/bash
set -euo pipefail

# ============================================
# WordPress: Push local DB up to staging
# Uses a dedicated, restricted SSH key that can ONLY run
# import-local-db-to-staging.sh on the remote (forced command in authorized_keys).
# This script never has the ability to write to prod, and never reads
# prod either. It's a one-way local -> staging channel.
#
# This replaces staging's database, except its user accounts; it does not
# merge. Another admin edits posts on staging, so it first lists what changed
# there since your last pull or push. If edits are listed, cancel and copy them
# into local by hand (pulling at that point would replace your local work).

# run with ./push-local-db-to-staging.sh
# ============================================

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

TIMESTAMP=$(date +"%Y%m%d-%H%M%S")
mkdir -p "$BACKUP_DIR"
PUSH_FILE="$BACKUP_DIR/pushed-to-staging-$TIMESTAMP.sql"

show_staging_status
show_version_differences push

echo "This will REPLACE staging's database with a copy of your LOCAL database."
echo "Any edits listed above will be lost unless they are already in local."
echo "Images and PDFs that staging is missing are added afterwards. None are replaced or deleted."
echo "Staging keeps its own user accounts and passwords. Accounts that exist only on local are not copied."
read -r -p "Type 'replace staging' to continue: " CONFIRM
if [[ "$CONFIRM" != "replace staging" ]]; then
  echo "Aborted. Nothing was changed."
  exit 0
fi

cd "$LOCAL_PATH"

# Leave the user accounts out of the push, so passwords, roles and accounts
# changed on staging survive. The import only replaces tables it is sent.
#
# Also leave Wordfence's tables (block lists, login history, settings) out.
# Wordfence is deliberately not run on staging because it interferes with
# the tests, and local still has its tables from pulling production. They are
# looked up rather than listed by name so new ones are covered too.
# The greps drop PHP warnings, which Local's PHP can print into the output.
PREFIX=$(wp config get table_prefix | tr -d '\r' | grep -E '^[A-Za-z0-9_]+$' | tail -n 1)
TABLE_OUTPUT=$(wp db query --skip-column-names <<< "
  SELECT table_name FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name LIKE '${PREFIX}wf%'")
# No Wordfence tables is fine, so a grep with no matches must not stop the script.
WORDFENCE_TABLES=$(tr -d '\r' <<< "$TABLE_OUTPUT" | { grep -E "^${PREFIX}wf[A-Za-z0-9_]*$" || true; } | paste -sd, -)
# One comma-separated list: WP-CLI only keeps the last --exclude_tables it is given.
EXCLUDE_TABLES="${PREFIX}users,${PREFIX}usermeta${WORDFENCE_TABLES:+,$WORDFENCE_TABLES}"

echo "1/2  Exporting local database to $PUSH_FILE ..."
wp db export "$PUSH_FILE" "--exclude_tables=$EXCLUDE_TABLES"

echo "2/2  Pushing to staging via restricted SSH key (import-local-db-to-staging.sh)..."
# The server always runs import-local-db-to-staging.sh, whatever is sent here.
# It reads the latest-edit time from "expect=" and refuses the import if
# staging has been edited since the list above. Otherwise it backs up staging,
# imports the dump from stdin, and rewrites local URLs to staging's.
remote_ssh "$STAGING_PUSH_KEY" "expect=$STAGING_LATEST" < "$PUSH_FILE"

save_sync_time "$STAGING_NOW"

echo ""
MEDIA_OK=yes
"$SCRIPT_DIR/copy-staging-media.sh" push || MEDIA_OK=no

echo ""
echo "Done. Staging DB now mirrors local (user accounts and Wordfence tables excluded)."
echo "  Copy of what was pushed saved at: $PUSH_FILE"
echo "  Staging's pre-push DB was backed up server-side by import-local-db-to-staging.sh"
echo "  (see its output above for the exact path / restore command)."
if [[ "$MEDIA_OK" == "no" ]]; then
  echo ""
  echo "The database was pushed, but the media files were not." >&2
  echo "Retry only the media: ./copy-staging-media.sh push" >&2
  exit 1
fi

prune_backups
