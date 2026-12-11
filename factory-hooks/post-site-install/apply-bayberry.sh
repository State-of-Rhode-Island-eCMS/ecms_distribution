#!/bin/sh
#
# Factory Hook: post-site-install
#
# Sets up a new Bayberry site. Site Factory installs these sites with the core
# minimal profile. This hook applies the core standard recipe and then the
# bayberry_site recipe. Sites with an eCMS profile are skipped.
#
# Usage: SCRIPTNAME site env db-role domain custom-arg1 custom-arg2 ...
site="$1"
env="$2"
domain="$4"

# shellcheck source=factory-hooks/lib/profile.sh
. "$(dirname "$0")/../lib/profile.sh"
require_profile

if ! is_bayberry_site; then
  exit 0
fi

log="$HOOK_LOG_DIR/post-install-${domain}-$(date +"%Y-%m-%d").log"
lib_dir="$(cd "$(dirname "$0")/../lib" && pwd)"

# Stop on the first failed step, so a half-built site shows up in the log.
set -e

# shellcheck disable=SC2086
{
  echo "Applying the Bayberry site recipes to $domain."
  # Site Factory needs the acsf module on every site.
  $DRUSH_CMD pm:install acsf --yes
  # Recipe paths are relative to the docroot.
  $DRUSH_CMD recipe core/recipes/standard
  $DRUSH_CMD recipe ../site-recipes/bayberry_site
  # Site Factory created the site owner before the admin role existed.
  $DRUSH_CMD php:script "$lib_dir/grant-site-owner-admin.php"
  $DRUSH_CMD cache:rebuild
} >> "$log" 2>&1
