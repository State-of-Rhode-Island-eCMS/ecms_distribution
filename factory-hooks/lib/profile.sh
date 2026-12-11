#!/bin/sh
#
# Shared setup for factory hooks. Source it after setting site, env and
# domain:
#
#   . "$(dirname "$0")/../lib/profile.sh"
#
# It sets DRUSH_CMD, HOOK_LOG_DIR and profile, and defines is_bayberry_site.
# Tests can set DRUSH_CMD and HOOK_LOG_DIR before they source this file.

# The websites' document root can be derived from the site/env. Hooks use it.
# shellcheck disable=SC2034
docroot="${docroot:-/var/www/html/$site.$env/docroot}"

# Acquia recommends the following two practices:
# 1. Hardcode the drush version.
# 2. When running drush, provide the application + url, rather than relying
#    on aliases. This can prevent some hard to trace problems.
DRUSH_CMD="${DRUSH_CMD:-/var/www/html/$site.$env/vendor/bin/drush --verbose --root=$docroot --uri=https://$domain}"

HOOK_LOG_DIR="${HOOK_LOG_DIR:-/var/log/sites/${AH_SITE_NAME}/logs/$(hostname -s)}"

# The install profile of the site. It is empty if drush cannot read it.
# shellcheck disable=SC2086
profile=$($DRUSH_CMD core:status --field=install-profile 2>/dev/null || true)

# Bayberry sites are installed with the core minimal profile. Every other
# profile, and an unknown profile, keeps the eCMS profile behavior.
is_bayberry_site() {
  [ "$profile" = "minimal" ]
}
