#!/bin/bash

# sync-staging-db.sh
# Syncs production database and media files to staging, excluding Wordfence security state.
# This ensures staging never inherits production's lockouts, blocklists, or enforcement settings.
#
# Usage: .sync-staging-db.sh
# Location: /home/USER/ on DreamHost server
# Trigger: GitHub Actions workflow (pull_request to main) via restricted SSH key

set -e

PROD_PATH="/home/USER/SITENAME.org"
STAGING_PATH="/home/USER/staging.SITENAME.org"
PROD_URL_PATTERN='https?://(www\.)?SITENAME\.org'
STAGING_URL="https://staging.SITENAME.org"
TMP_DIR="/home/USER/tmp"
DUMP_FILE="$TMP_DIR/prod-dump-$(date +%s).sql"
LOCK_FILE="/home/USER/sync-staging-db.lock"

mkdir -p "$TMP_DIR"

# Prevent overlapping runs
exec 200>"$LOCK_FILE"
flock -n 200 || { echo "Sync already running, exiting."; exit 1; }

# Clean up this run's dump file no matter how the script exits (success or failure)
trap 'rm -f "$DUMP_FILE"' EXIT

# Purge any stale dump files left behind by previous failed runs
# NOTE: This uses -mtime +1 (files older than 1 day), so it cannot delete the
# current run's DUMP_FILE even if the sync runs for hours. The current file's
# mtime is set at creation time, and stale cleanup only touches files >24h old.
find "$TMP_DIR" -name "prod-dump-*.sql" -mtime +1 -delete

# Leave Wordfence's tables (lockouts, block lists, settings) out of the copy.
# They are looked up rather than listed by name, so tables added by a Wordfence
# update are covered too. The greps drop any PHP warnings from WP-CLI's output.
# This is a secondary defense: sync-to-staging-post.sh deactivating Wordfence is
# the primary one.
PREFIX=$(wp db prefix --path="$PROD_PATH" | grep -E '^[A-Za-z0-9_]+$' | tail -n 1)
if [[ -z "$PREFIX" ]]; then
  echo "ERROR: Could not read production's table prefix. Staging was not changed." >&2
  exit 1
fi
TABLE_OUTPUT=$(wp db query --skip-column-names --path="$PROD_PATH" <<< "
  SELECT table_name FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name LIKE '${PREFIX}wf%'")
WORDFENCE_TABLES=$(grep -E "^${PREFIX}wf[A-Za-z0-9_]*$" <<< "$TABLE_OUTPUT" | paste -sd, -)
EXCLUDE_ARGS=()
if [[ -n "$WORDFENCE_TABLES" ]]; then
  # One comma-separated list: WP-CLI only keeps the last --exclude_tables it is given.
  EXCLUDE_ARGS=("--exclude_tables=$WORDFENCE_TABLES")
fi

# 1. Export prod DB (excluding Wordfence tables)
echo "Exporting production database (excluding Wordfence tables)..."
wp db export "$DUMP_FILE" --path="$PROD_PATH" "${EXCLUDE_ARGS[@]}"

# 2. Import into staging
echo "Importing database to staging..."
wp db import "$DUMP_FILE" --path="$STAGING_PATH"

# 3. Rewrite URLs (skip guid, force PHP-based replace for encoding safety)
echo "Rewriting URLs from production to staging..."
wp search-replace "$PROD_URL_PATTERN" "$STAGING_URL" \
  --path="$STAGING_PATH" \
  --all-tables \
  --skip-columns=guid \
  --precise \
  --regex

# 4. Sync media files from prod (mirrors exactly — removes staging-only files too)
echo "Syncing media files from production..."
rsync -a --delete "$PROD_PATH/wp-content/uploads/" "$STAGING_PATH/wp-content/uploads/"

# 5. Run post-sync cleanup (deactivate Wordfence on staging)
echo "Running post-sync cleanup..."
/home/USER/sync-to-staging-post.sh

echo "Staging synced from prod at $(date)"
