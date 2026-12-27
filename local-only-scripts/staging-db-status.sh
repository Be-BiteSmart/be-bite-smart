#!/bin/bash
set -euo pipefail

# Shows what has been edited on staging since your last pull or push, and what
# is open in the editor right now. Changes nothing.
#
# run with ./staging-db-status.sh

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

show_staging_status
