#!/bin/sh
#
# Factory Hook: post-site-install
#
# Blocks user 1 after the site is installed. It runs on every site, after
# apply-bayberry.sh, because Site Factory runs the hooks in name order.
#
# Usage: SCRIPTNAME site env db-role domain custom-arg1 custom-arg2 ...
site="$1"
env="$2"
domain="$4"

# shellcheck source=factory-hooks/lib/profile.sh
. "$(dirname "$0")/../lib/profile.sh"

# shellcheck disable=SC2086
$DRUSH_CMD user:block --uid=1 >> "$HOOK_LOG_DIR/post-install-${domain}-$(date +"%Y-%m-%d").log" 2>&1
