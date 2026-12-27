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
