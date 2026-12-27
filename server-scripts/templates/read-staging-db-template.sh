#!/bin/bash

# read-staging-db.sh
# Read-only view of staging, for a developer's machine:
#   status - what was edited recently, by whom, and what is open right now
#   export - a full SQL dump on stdout
#   versions     - WordPress, theme and plugin versions
#   media-list   - size and path of each media file
#   media-export - a tar of the media files whose paths arrive on stdin
#
# Security note: invoked via a forced `command=` in authorized_keys (see
# authorized_keys_template, "staging-read-deploy" key). $SSH_ORIGINAL_COMMAND
# is client-controlled, so it is only ever compared against the words above
# and never executed. This script must never write to staging.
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
case "$ACTION" in
  status|export|versions|media-list|media-export) ;;
  *)
    echo "ERROR: Only status, export, versions, media-list or media-export is allowed." >&2
    exit 1
    ;;
esac

# Fail-closed environment check, same as import-local-db-to-staging.sh.
HTTP_HOST=$(wp option get siteurl --path="$STAGING_PATH" 2>/dev/null || echo "")
if [[ ! "$HTTP_HOST" =~ staging\. ]]; then
  echo "ERROR: Could not confirm this is staging (siteurl: '${HTTP_HOST:-unreadable}')." >&2
  exit 1
fi

# Shared lock: readers can overlap each other, but not an import.
exec 200>"$LOCK_FILE"
flock -n -s 200 || { echo "ERROR: A database import is running. Try again shortly." >&2; exit 1; }

# Prints "size<TAB>path" for each media file under a folder.
# Keep identical in read-staging-db.sh, import-local-db-to-staging.sh and
# copy-staging-media.sh: it decides what may be copied, on both sides.
media_list() {
  (cd "$1" && find . -regextype posix-extended -type f \
    -iregex '\./20[0-9]{2}/[0-9]{2}/[^/]+\.(jpe?g|png|gif|webp|avif|svg|pdf|docx|mp4|mp3)' \
    ! -iregex '.*\.(php[0-9]*|pht|phtml|phar)\..*' \
    ! -name '*[[:cntrl:]]*' -printf '%s\t%P\n')
}

if [[ "$ACTION" == "media-list" || "$ACTION" == "media-export" ]]; then
  UPLOADS="$STAGING_PATH/wp-content/uploads"
  if [[ "$ACTION" == "media-list" ]]; then
    media_list "$UPLOADS"
    exit 0
  fi
  WANTED=$(LC_ALL=C sort -u)
  # Every requested path must be one media-list would have shown, which rules
  # out "..", links, and anything that isn't media.
  if [[ -z "$WANTED" || -n "$(LC_ALL=C comm -23 <(echo "$WANTED") <(media_list "$UPLOADS" | cut -f2- | LC_ALL=C sort))" ]]; then
    echo "ERROR: Asked for a file that isn't in staging's media list." >&2
    exit 1
  fi
  echo "$WANTED" | tr '\n' '\0' | tar -C "$UPLOADS" --hard-dereference --null -T - -cf -
  exit 0
fi

# Lists WordPress, parent theme and plugin versions, one tab-separated row each.
# Keep identical in read-staging-db.sh and common.sh. It only reads: `wp plugin
# list` isn't used because it can store the results of an update check. The
# active list comes straight from the database because --skip-plugins hides it.
VERSIONS_PHP='
  global $wpdb, $wp_version;
  require_once ABSPATH . "wp-admin/includes/plugin.php";
  $clean = function ($text) { return trim(preg_replace("/[[:cntrl:]]+/", " ", $text)); };
  $active = maybe_unserialize($wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = \"active_plugins\""));
  echo "\ncore\twordpress\t", $wp_version, "\tactive\tWordPress\n";
  $theme = wp_get_theme(get_template());
  echo "theme\t", get_template(), "\t", $clean($theme->get("Version")), "\tactive\t", $clean($theme->get("Name")), " theme\n";
  foreach (get_plugins() as $file => $plugin) {
    echo "plugin\t", $file, "\t", $clean($plugin["Version"]) ?: "unknown", "\t",
      in_array($file, (array) $active, true) ? "active" : "inactive", "\t", $clean($plugin["Name"]), "\n";
  }
  echo "end\t-\t-\t-\t-\n";
'
if [[ "$ACTION" == "versions" ]]; then
  wp eval "$VERSIONS_PHP" --skip-plugins --skip-themes --path="$STAGING_PATH"
  exit 0
fi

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
