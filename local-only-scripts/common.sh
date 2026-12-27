#!/bin/bash
# Shared by every script in this folder. Sourced, not run directly.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONFIG_FILE="$SCRIPT_DIR/config.sh"
LOCAL_PATH="$(cd "$SCRIPT_DIR/../.." && pwd)"   # WP root, two levels up from this folder
BACKUP_DIR="$LOCAL_PATH/db-backups"
KEEP_BACKUPS=5   # how many of each kind of backup to keep
STAGING_URL_PATTERN='https?://staging\.bebitesmart\.org'
PROD_URL_PATTERN='https?://(www\.)?bebitesmart\.org'

# Stop with a clear reason, before touching anything, if setup isn't finished.
check_config() {
  local name path
  if [[ ! -f "$CONFIG_FILE" ]]; then
    echo "ERROR: No config.sh yet. In $SCRIPT_DIR, copy config.example.sh to config.sh and fill it in." >&2
    return 1
  fi
  source "$CONFIG_FILE"
  for name in REMOTE_USER REMOTE_HOST PROD_PULL_KEY STAGING_READ_KEY STAGING_PUSH_KEY \
      LOCAL_URL PHP_BIN MYSQL_BIN_DIR WP_CLI_PHAR PHP_INI \
      DB_HOST_OVERRIDE DB_PORT_OVERRIDE DB_USER_OVERRIDE DB_PASS_OVERRIDE; do
    if [[ -z "${!name:-}" || "${!name}" == *CHANGE_ME* ]]; then
      echo "ERROR: $name isn't filled in. Edit $CONFIG_FILE." >&2
      return 1
    fi
  done
  # Local updates can rename these folders, so say which one has moved.
  for name in PHP_BIN MYSQL_BIN_DIR WP_CLI_PHAR PHP_INI; do
    path="${!name}"
    if [[ ! -e "$path" ]]; then
      echo "ERROR: $name points to something that doesn't exist: $path" >&2
      echo "Local may have been updated. Correct it in $CONFIG_FILE." >&2
      return 1
    fi
  done
  if [[ ! -f "$LOCAL_PATH/wp-config.php" ]]; then
    echo "ERROR: No WordPress site found at $LOCAL_PATH. Run this from the copy inside your Local site." >&2
    return 1
  fi
}
check_config || exit 1

# Only `wp db ...` shells out to the real MySQL binaries, which need the
# explicit connection details (they would otherwise try the default port).
# Other commands connect through wp-config.php and reject these flags.
# PHP_INI is passed because this PHP loads no php.ini by itself, which would
# leave it without its MySQL extension.
wp() {
  if [[ "${1:-}" == "db" ]]; then
    PATH="$MYSQL_BIN_DIR:$PATH" "$PHP_BIN" -c "$PHP_INI" "$WP_CLI_PHAR" "$@" \
      --host="$DB_HOST_OVERRIDE" \
      --port="$DB_PORT_OVERRIDE" \
      --user="$DB_USER_OVERRIDE" \
      --password="$DB_PASS_OVERRIDE"
  else
    PATH="$MYSQL_BIN_DIR:$PATH" "$PHP_BIN" -c "$PHP_INI" "$WP_CLI_PHAR" "$@"
  fi
}

# IdentitiesOnly matters: without it ssh may offer the unrestricted admin key
# first, and the server would then skip the restricted script entirely.
# A password login would skip it too, so only keys are allowed: a missing key
# must fail, not appear to work.
remote_ssh() {
  local key="$1"
  shift
  ssh -i "$key" -o IdentitiesOnly=yes -o PreferredAuthentications=publickey \
    "$REMOTE_USER@$REMOTE_HOST" "$@"
}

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

# Warns when staging and local run different versions. A copy moves the
# database but not WordPress or plugin files, so content saved by a newer
# plugin can display wrongly, or lose settings, on the side with the older one.
# Usage: show_version_differences pull|push|status   (which way the copy will go)
# Only ever a warning: it never stops a copy, and says so if it can't check.
show_version_differences() {
  local direction="$1" staging local_versions differences
  staging=$(remote_ssh "$STAGING_READ_KEY" versions < /dev/null) || staging=""
  local_versions=$(wp eval "$VERSIONS_PHP" --skip-plugins --skip-themes --path="$LOCAL_PATH") || local_versions=""

  # The "end" row proves a list is complete.
  if [[ "$staging" != *$'\nend\t'* || "$local_versions" != *$'\nend\t'* ]]; then
    echo "WARNING: Could not compare WordPress and plugin versions with staging." >&2
    echo "Check them by hand in wp-admin before you continue." >&2
    echo ""
    return 0
  fi

  # Only plugins switched on somewhere matter. Which ones are switched on is
  # stored in the database, so a push also changes that on staging.
  differences=$(awk -F'\t' -v direction="$direction" '
    { gsub(/\r/, "") }
    $1 != "core" && $1 != "theme" && $1 != "plugin" { next }
    { key = $2; name[key] = $5; if (!(key in seen)) { seen[key]; order[++n] = key } }
    !second { sv[key] = $3; sa[key] = $4; next }
    { lv[key] = $3; la[key] = $4 }
    END {
      for (i = 1; i <= n; i++) {
        k = order[i]
        if (sa[k] != "active" && la[k] != "active") continue
        # Settled first: merely reading sv[k] or lv[k] would create the entry.
        on_staging = (k in sv) ? sv[k] : "not installed"
        on_local = (k in lv) ? lv[k] : "not installed"
        note = ""
        if (direction == "push" && sa[k] == "active" && la[k] != "active") note = "  <- a push turns this OFF for staging"
        if (direction == "push" && sa[k] != "active" && on_staging != "not installed") note = "  <- a push turns this ON for staging"
        if (on_staging == on_local && note == "") continue
        printf "  %-40s %-15s %-15s%s\n", substr(name[k], 1, 40), on_staging, on_local, note
      }
    }' second=0 <(printf '%s\n' "$staging") second=1 <(printf '%s\n' "$local_versions") | tr -d '\000-\010\013-\037\177')

  if [[ -z "$differences" ]]; then
    echo "WordPress and plugin versions match."
    echo ""
    return 0
  fi
  echo "WARNING: Staging and local don't run the same versions:"
  printf '  %-40s %-15s %s\n' "" "STAGING" "LOCAL"
  printf '%s\n' "$differences"
  if [[ "$direction" == "push" ]]; then
    echo "Pushing can break pages on staging. It's safest to cancel, update the older side, and"
    echo "check your pages before pushing."
  elif [[ "$direction" == "status" ]]; then
    echo "Update the older side before you edit templates or push."
  else
    echo "After the pull, update local to match, or pages can look wrong. Don't edit or push until you have."
  fi
  echo "If wp-admin says \"Database Update Required\", don't click it: update WordPress itself first."
  echo ""
}

# Prints the backups that are no longer needed: for each kind, everything after
# the newest $KEEP_BACKUPS. Empty or cut-off files don't count towards that
# number, so failed runs can't push out good backups; they are listed too.
# Only exact automatic names match, so a renamed backup is kept for good.
old_backups() {
  local kind file i kept
  local d='[0-9][0-9]'
  local -a files
  for kind in local-backup staging-pull remote-pull pushed-to-staging; do
    files=("$BACKUP_DIR/$kind-"$d$d$d$d-$d$d$d.sql)
    kept=0
    # The names sort by date, so go backwards for newest first.
    for (( i = ${#files[@]} - 1; i >= 0; i-- )); do
      file="${files[i]}"
      [[ -f "$file" ]] || continue
      if (( kept < KEEP_BACKUPS )) && tail -n 5 "$file" | grep -aq -- '-- Dump completed'; then
        kept=$((kept + 1))
      else
        printf '%s\n' "$file"
      fi
    done
  done
}

# Call only after a pull or push has succeeded. A failed deletion is reported
# but doesn't turn a successful copy into a failure.
prune_backups() {
  local file
  while IFS= read -r file; do
    if rm -f -- "$file"; then
      echo "  Deleted old backup: $(basename "$file")"
    else
      echo "  WARNING: Could not delete old backup: $file" >&2
    fi
  done < <(old_backups)
}

# The time of the last pull or push is kept inside the local database, not in
# a file, so it always describes the data it sits with: restoring an older
# local backup, or pulling production, brings back that database's own answer.
SYNC_OPTION="bbs_last_staging_sync"

save_sync_time() {
  wp option update "$SYNC_OPTION" "$1" --autoload=no --path="$LOCAL_PATH" \
    --skip-plugins --skip-themes
}

format_time() {
  date -d "@$1" "+%b %-d %-I:%M %p"
}

# Prints staging's recent edits. Sets STAGING_NOW and STAGING_LATEST (epoch
# seconds). Returns non-zero, with a reason, if anything can't be read.
show_staging_status() {
  local status option_output last_sync kind a b c d
  local -a edits=() open=()
  local shown=0 total=0

  if ! status=$(remote_ssh "$STAGING_READ_KEY" status < /dev/null); then
    echo "ERROR: Could not read staging's recent edits. Stopping." >&2
    return 1
  fi

  # `option list` succeeds with no output when the option doesn't exist, which
  # separates "never synced" from "local database unreachable".
  if ! option_output=$(wp option list --search="$SYNC_OPTION" --field=option_value \
      --path="$LOCAL_PATH" --skip-plugins --skip-themes); then
    echo "ERROR: Could not read the local database. Is the site started in Local?" >&2
    return 1
  fi
  # Local's PHP can print warnings to stdout, so keep only the number.
  last_sync=$(tr -d '\r' <<< "$option_output" | grep -E '^[0-9]+$' | tail -n 1 || true)

  STAGING_NOW=""
  STAGING_LATEST=""
  # Titles are other people's text: drop control characters before printing.
  while IFS=$'\t' read -r kind a b c d; do
    case "$kind" in
      now) STAGING_NOW="$a" ;;
      latest) STAGING_LATEST="$a" ;;
      open) open+=("$(printf '  %-20s %-14s "%s"' "$a" "$b" "$c")") ;;
      edit)
        total=$((total + 1))
        if [[ -n "$last_sync" ]]; then
          (( a > last_sync )) || continue
        elif (( total > 10 )); then
          continue
        fi
        shown=$((shown + 1))
        edits+=("$(printf '  %-17s %-20s %-14s "%s"' "$(format_time "$a")" "$b" "$c" "$d")")
        ;;
    esac
  done < <(tr -d '\000-\010\013-\037\177' <<< "$status")

  if [[ ! "$STAGING_NOW" =~ ^[0-9]+$ || ! "$STAGING_LATEST" =~ ^[0-9]+$ ]]; then
    echo "ERROR: Staging sent an unexpected reply. Stopping." >&2
    return 1
  fi

  echo ""
  if [[ -n "$last_sync" ]]; then
    echo "Edited on staging since your last pull or push, $(format_time "$last_sync") (your local time):"
  else
    echo "No earlier pull or push recorded. Latest 10 edits on staging (your local time):"
  fi
  if (( shown == 0 )); then
    echo "  Nothing."
  else
    printf '%s\n' "${edits[@]}"
  fi
  if [[ -n "$last_sync" ]] && (( shown >= 100 )); then
    echo "  ...there may be more; only the latest 100 are checked."
  fi
  echo "Being edited right now:"
  if (( ${#open[@]} == 0 )); then
    echo "  Nothing."
  else
    printf '%s\n' "${open[@]}"
  fi
  echo ""
  echo "Covers posts, pages, media, menus and templates. Not settings, users,"
  echo "comments, categories or permanent deletions."
  echo ""
}
