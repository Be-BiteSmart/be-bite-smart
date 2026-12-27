#!/bin/bash
set -euo pipefail

# Adds media files that one side is missing, between staging and local.
# Only missing files are sent. Nothing is ever overwritten or deleted.
#
# The pull and push scripts run this for you. Run it yourself to retry, or
# when you only need the images:
#   ./copy-staging-media.sh pull    staging -> local
#   ./copy-staging-media.sh push    local -> staging

DIRECTION="${1:-}"
if [[ "$DIRECTION" != "pull" && "$DIRECTION" != "push" ]]; then
  echo "Usage: ./copy-staging-media.sh pull   (staging to local)" >&2
  echo "       ./copy-staging-media.sh push   (local to staging)" >&2
  exit 1
fi

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

UPLOADS="$LOCAL_PATH/wp-content/uploads"
WORK_DIR=$(mktemp -d)
trap 'rm -rf "${WORK_DIR:?}"' EXIT

# Prints "size<TAB>path" for each media file under a folder.
# Keep identical in read-staging-db.sh, import-local-db-to-staging.sh and
# copy-staging-media.sh: it decides what may be copied, on both sides.
media_list() {
  (cd "$1" && find . -regextype posix-extended -type f \
    -iregex '\./20[0-9]{2}/[0-9]{2}/[^/]+\.(jpe?g|png|gif|webp|avif|svg|pdf|docx|mp4|mp3)' \
    ! -iregex '.*\.(php[0-9]*|pht|phtml|phar)\..*' \
    ! -name '*[[:cntrl:]]*' -printf '%s\t%P\n')
}

echo "Comparing media files with staging..."
remote_ssh "$STAGING_READ_KEY" media-list < /dev/null > "$WORK_DIR/staging"
media_list "$UPLOADS" > "$WORK_DIR/local"

if [[ "$DIRECTION" == "pull" ]]; then
  FROM="$WORK_DIR/staging" TO="$WORK_DIR/local" TARGET="local"
else
  FROM="$WORK_DIR/local" TO="$WORK_DIR/staging" TARGET="staging"
fi

# "second" tells the two files apart even when the first one is empty.
awk -F'\t' '!second { have[$2]; next } !($2 in have)' second=0 "$TO" second=1 "$FROM" > "$WORK_DIR/missing"
awk -F'\t' '!second { size[$2] = $1; next } ($2 in size) && size[$2] != $1 { print $2 }' \
  second=0 "$TO" second=1 "$FROM" > "$WORK_DIR/different"
cut -f2- "$WORK_DIR/missing" > "$WORK_DIR/wanted"

if [[ -s "$WORK_DIR/different" ]]; then
  echo "Same name but different size, so NOT copied ($(wc -l < "$WORK_DIR/different")):"
  head -n 20 "$WORK_DIR/different" | sed 's/^/  /'
  if (( $(wc -l < "$WORK_DIR/different") > 20 )); then
    echo "  ...and more."
  fi
fi

COUNT=$(wc -l < "$WORK_DIR/wanted")
if (( COUNT == 0 )); then
  echo "No media files are missing from $TARGET."
  exit 0
fi

echo "Adding $COUNT missing media file(s) to $TARGET, $(awk -F'\t' '{ s += $1 } END { printf "%.1f MB", s / 1e6 }' "$WORK_DIR/missing"):"
head -n 20 "$WORK_DIR/wanted" | sed 's/^/  /'
if (( COUNT > 20 )); then
  echo "  ...and $((COUNT - 20)) more."
fi

if [[ "$DIRECTION" == "push" ]]; then
  tr '\n' '\0' < "$WORK_DIR/wanted" \
    | tar -C "$UPLOADS" --hard-dereference --null -T - -cf - \
    | remote_ssh "$STAGING_PUSH_KEY" media
  exit 0
fi

remote_ssh "$STAGING_READ_KEY" media-export < "$WORK_DIR/wanted" > "$WORK_DIR/bundle.tar"
mkdir "$WORK_DIR/files"
tar -C "$WORK_DIR/files" -xf "$WORK_DIR/bundle.tar"

# Exactly the files asked for, at their full size, or nothing is added.
if ! cmp -s <(media_list "$WORK_DIR/files" | LC_ALL=C sort) <(LC_ALL=C sort "$WORK_DIR/missing"); then
  echo "ERROR: The download is incomplete. No media files were added." >&2
  exit 1
fi

while IFS= read -r path; do
  mkdir -p "$UPLOADS/${path%/*}"
  # -n: never replace a file that appeared in the meantime.
  mv -n "$WORK_DIR/files/$path" "$UPLOADS/$path"
done < "$WORK_DIR/wanted"
echo "Added $COUNT media file(s) to local."
