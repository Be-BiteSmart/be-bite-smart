#!/bin/bash

# read-staging-db.sh
# Read-only view of staging's database, for a developer's machine:
#   status - what was edited recently, by whom, and what is open right now
#   export - a full SQL dump on stdout
#
# Security note: invoked via a forced `command=` in authorized_keys (see
# authorized_keys_template, "staging-read-deploy" key). $SSH_ORIGINAL_COMMAND
# is client-controlled, so it is only ever compared against the two words
# above and never executed. This script must never write to the database.
#
# Location: /home/USER/ on DreamHost server
# Trigger: local-only-scripts/staging-db-status.sh, pull-staging-db.sh and
#   push-local-db-to-staging.sh via restricted SSH key

set -eo pipefail

STAGING_PATH="/home/USER/staging.SITENAME.org"
# Same lock as the two scripts that write to staging's DB, so this never
# reads a half-imported database.
LOCK_FILE="/home/USER/sync-staging-db.lock"

ACTION="${SSH_ORIGINAL_COMMAND:-}"
if [[ "$ACTION" != "status" && "$ACTION" != "export" ]]; then
  echo "ERROR: Only 'status' or 'export' is allowed." >&2
  exit 1
fi

# Fail-closed environment check, same as import-local-db-to-staging.sh.
HTTP_HOST=$(wp option get siteurl --path="$STAGING_PATH" 2>/dev/null || echo "")
if [[ ! "$HTTP_HOST" =~ staging\. ]]; then
  echo "ERROR: Could not confirm this is staging (siteurl: '${HTTP_HOST:-unreadable}')." >&2
  exit 1
fi

# Shared lock: readers can overlap each other, but not an import.
exec 200>"$LOCK_FILE"
flock -n -s 200 || { echo "ERROR: A database import is running. Try again shortly." >&2; exit 1; }

PREFIX=$(wp db prefix --path="$STAGING_PATH")
if [[ ! "$PREFIX" =~ ^[A-Za-z0-9_]+$ ]]; then
  echo "ERROR: Could not read the table prefix." >&2
  exit 1
fi

if [[ "$ACTION" == "export" ]]; then
  WORDFENCE_TABLES=$(wp db query --skip-column-names --path="$STAGING_PATH" <<< "
    SELECT table_name FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name LIKE '${PREFIX}wf%'" | paste -sd, -)
  EXCLUDE_ARGS=()
  if [[ -n "$WORDFENCE_TABLES" ]]; then
    EXCLUDE_ARGS=("--exclude_tables=$WORDFENCE_TABLES")
  fi
  wp db export - --path="$STAGING_PATH" "${EXCLUDE_ARGS[@]}"
  exit 0
fi

# Epoch seconds from the GMT columns, independent of the MySQL session timezone.
EPOCH="TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00',"
# Keep this filter identical to LATEST_EDIT_SQL in import-local-db-to-staging.sh.
CONTENT="p.post_type <> 'revision' AND p.post_status <> 'auto-draft'"
TITLE="COALESCE(NULLIF(p.post_title, ''), '(no title)')"

# Who made the latest edit, most reliable source first:
#   1. the revision saved with it (within 10s: the editor can save twice)
#   2. whoever had it open at the time (guides, guide chapters and media
#      keep no revisions)
#   3. the author, if it has not been edited since it was created
EDITOR="COALESCE(
  (SELECT u.display_name FROM ${PREFIX}posts r JOIN ${PREFIX}users u ON u.ID = r.post_author
    WHERE r.post_parent = p.ID AND r.post_type = 'revision' AND r.post_name NOT LIKE '%autosave%'
      AND r.post_date_gmt >= p.post_modified_gmt - INTERVAL 10 SECOND
    ORDER BY r.post_date_gmt DESC, r.ID DESC LIMIT 1),
  (SELECT u.display_name FROM ${PREFIX}postmeta m
    JOIN ${PREFIX}users u ON u.ID = SUBSTRING_INDEX(m.meta_value, ':', -1)
    WHERE m.post_id = p.ID AND m.meta_key = '_edit_lock'
      AND ABS(SUBSTRING_INDEX(m.meta_value, ':', 1) - $EPOCH p.post_modified_gmt)) <= 300 LIMIT 1),
  (SELECT u.display_name FROM ${PREFIX}users u
    WHERE u.ID = p.post_author AND p.post_date_gmt = p.post_modified_gmt),
  'unknown')"

# One tab-separated row per line; the first column says what the row is.
# 150 seconds is WordPress's own window for treating an edit lock as active.
wp db query --skip-column-names --path="$STAGING_PATH" <<< "
  SELECT 'now', $EPOCH UTC_TIMESTAMP());
  SELECT 'latest', $EPOCH MAX(p.post_modified_gmt)) FROM ${PREFIX}posts p WHERE $CONTENT;
  SELECT 'open', u.display_name, p.post_type, $TITLE
    FROM ${PREFIX}postmeta m
    JOIN ${PREFIX}posts p ON p.ID = m.post_id
    JOIN ${PREFIX}users u ON u.ID = SUBSTRING_INDEX(m.meta_value, ':', -1)
    WHERE m.meta_key = '_edit_lock'
      AND SUBSTRING_INDEX(m.meta_value, ':', 1) > $EPOCH UTC_TIMESTAMP()) - 150;
  SELECT 'edit', $EPOCH p.post_modified_gmt), $EDITOR, p.post_type, $TITLE
    FROM ${PREFIX}posts p WHERE $CONTENT
    ORDER BY p.post_modified_gmt DESC LIMIT 100;
"
