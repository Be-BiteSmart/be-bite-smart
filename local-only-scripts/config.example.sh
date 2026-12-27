#!/bin/bash
# Settings for the scripts in this folder.
#
# Copy this file to config.sh and replace every CHANGE_ME:
#   cp config.example.sh config.sh
#
# config.sh is ignored by git. This repo is public, so never put real values
# in this example file.

# ---- Server login ----
# DreamHost panel: Websites > SFTP Users & Files.
REMOTE_USER="CHANGE_ME"
REMOTE_HOST="CHANGE_ME"

# ---- SSH private keys ----
# One key per job. Each is locked to a single script on the server, so a key
# can never do more than its own job. See server-scripts/README.md.
PROD_PULL_KEY="$HOME/.ssh/local_pull_key"        # reads production  (pull-live-db.sh)
STAGING_READ_KEY="$HOME/.ssh/staging_read_key"   # reads staging     (staging-db-status.sh, pull-staging-db.sh)
STAGING_PUSH_KEY="$HOME/.ssh/local_push_key"     # replaces staging  (push-local-db-to-staging.sh)

# ---- Your Local (by Flywheel) site ----
# Local bundles its own PHP, MySQL and WP-CLI, which aren't on the system PATH.
# Write Windows paths the Git Bash way: C:\Users\you becomes /c/Users/you.
LOCAL_URL="https://bebitesmart.local"            # your site's domain in Local

# Version numbers in these folder names change when Local updates.
PHP_BIN="$HOME/AppData/Roaming/Local/lightning-services/CHANGE_ME/bin/win64/php.exe"
MYSQL_BIN_DIR="$HOME/AppData/Roaming/Local/lightning-services/CHANGE_ME/bin/win64/bin"

# In the folder where Local is installed.
WP_CLI_PHAR="CHANGE_ME/resources/extraResources/bin/wp-cli/wp-cli.phar"

# Local makes one "run" folder per site, with a random name. To find yours,
# look for the one whose conf/mysql/my.cnf has your site's database port.
PHP_INI="$HOME/AppData/Roaming/Local/run/CHANGE_ME/conf/php/php.ini"

# From your site's Database tab in Local. The port can change.
DB_HOST_OVERRIDE="127.0.0.1"
DB_PORT_OVERRIDE="CHANGE_ME"
DB_USER_OVERRIDE="root"
DB_PASS_OVERRIDE="root"
