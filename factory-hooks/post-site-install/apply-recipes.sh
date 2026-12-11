#!/bin/sh
#
# Factory Hook: post-site-install
#
# This script connects new eCMS profile sites to the hub. Bayberry sites are
# skipped: apply-bayberry.sh sets them up.
#
# Usage: SCRIPTNAME site env db-role domain custom-arg1 custom-arg2 ...
# Map the script inputs to convenient names.
# Acquia hosting site / environment names
site="$1"
env="$2"

# The public domain name of the website.
domain="$4"

# Custom argument passed with the code update UI.
# Custom argument.
# custom_argument="$5"

# shellcheck source=factory-hooks/lib/profile.sh
. "$(dirname "$0")/../lib/profile.sh"
require_profile

if is_bayberry_site; then
  exit 0
fi

log="$HOOK_LOG_DIR/post-install-${domain}-$(date +"%Y-%m-%d").log"

# Apply the hub connection requirements to all new sites
# shellcheck disable=SC2086
{
  $DRUSH_CMD pm:install ecms_api_publisher --yes >> "$log"
  $DRUSH_CMD pm:install ecms_api_recipient --yes >> "$log"
  $DRUSH_CMD recipe profiles/contrib/ecms_profile/ecms_base/recipes/ecms_api_press_release_publisher >> "$log"
  $DRUSH_CMD cache:rebuild
}
