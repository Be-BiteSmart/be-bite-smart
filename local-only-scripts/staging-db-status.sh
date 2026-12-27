#!/bin/bash
set -euo pipefail

# Shows what has been edited on staging since your last pull or push, and what
# is open in the editor right now, and whether WordPress and the plugins are
# the same version on both sides. Changes nothing.
#
# run with ./staging-db-status.sh

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

show_staging_status
show_version_differences status
