#!/bin/bash
set -euo pipefail

# ============================================
# WordPress: Pull live (prod) DB down to local
# Uses a dedicated, restricted SSH key that can ONLY run
# export-prod-db.sh on the remote (forced command in authorized_keys).
# This script never has the ability to write to prod — export-only.
#
# run with ./pull-live-db.sh
# ============================================

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

TIMESTAMP=$(date +"%Y%m%d-%H%M%S")
mkdir -p "$BACKUP_DIR"

echo "This will REPLACE your local database with a copy of production."
echo "Remote: $REMOTE_USER@$REMOTE_HOST (restricted key, export-only)"
echo "Local:  $LOCAL_PATH"
read -p "Continue? (y/N) " CONFIRM
if [[ "$CONFIRM" != "y" && "$CONFIRM" != "Y" ]]; then
  echo "Aborted."
  exit 0
fi

echo "1/4  Backing up local DB to $BACKUP_DIR/local-backup-$TIMESTAMP.sql ..."
cd "$LOCAL_PATH"
wp db export "$BACKUP_DIR/local-backup-$TIMESTAMP.sql"

echo "2/4  Pulling production export via restricted SSH key..."
# The remote end ignores whatever command we pass here — authorized_keys
# forces it to run export-prod-db.sh regardless. We still call ssh plainly.
remote_ssh "$PROD_PULL_KEY" < /dev/null > "$BACKUP_DIR/remote-pull-$TIMESTAMP.sql"

echo "3/4  Importing into local DB..."
wp db import "$BACKUP_DIR/remote-pull-$TIMESTAMP.sql"

echo "4/4  Rewriting URLs: production -> $LOCAL_URL"
wp search-replace "$PROD_URL_PATTERN" "$LOCAL_URL" \
  --all-tables \
  --skip-columns=guid \
  --precise \
  --regex

echo ""
echo "Done. Local DB now mirrors production (Wordfence tables excluded)."
echo "  Local backup (pre-pull) saved at: $BACKUP_DIR/local-backup-$TIMESTAMP.sql"
echo "  Raw remote export saved at:       $BACKUP_DIR/remote-pull-$TIMESTAMP.sql"
echo "  To undo: wp db import \"$BACKUP_DIR/local-backup-$TIMESTAMP.sql\""

prune_backups
