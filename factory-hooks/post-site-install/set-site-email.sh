#!/bin/sh
#
# Factory Hook: post-site-install
#
# Sets the default site email address to ecms@notification.ri.gov.
#
# Usage: SCRIPTNAME site env db-role domain custom-arg1 custom-arg2 ...
site="$1"
env="$2"
domain="$4"

# shellcheck source=factory-hooks/lib/profile.sh
. "$(dirname "$0")/../lib/profile.sh"

# shellcheck disable=SC2086
$DRUSH_CMD config:set system.site mail "ecms@notification.ri.gov" --yes >> "$HOOK_LOG_DIR/post-install-${domain}-$(date +"%Y-%m-%d").log" 2>&1
