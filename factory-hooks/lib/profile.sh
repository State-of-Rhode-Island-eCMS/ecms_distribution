#!/bin/sh
#
# Shared setup for factory hooks. Source it after setting site, env and
# domain:
#
#   . "$(dirname "$0")/../lib/profile.sh"
#
# It sets DRUSH_CMD, HOOK_LOG_DIR and profile, and defines require_profile and
# is_bayberry_site.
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

# The install profile of the site. It is empty if drush fails, even when drush
# printed something first. PHP notices can print before the value, so keep
# only the last non-empty line, without surrounding spaces.
# shellcheck disable=SC2086
profile_output=$($DRUSH_CMD core:status --field=install-profile 2>/dev/null) || profile_output=""
profile=$(printf '%s\n' "$profile_output" \
  | awk 'NF { line = $0 } END { gsub(/^[[:space:]]+|[[:space:]]+$/, "", line); print line }')

# Stops the hook when the profile is unknown. Running eCMS steps on a
# Bayberry site, or Bayberry steps on an eCMS site, would damage it.
require_profile() {
  if [ -z "$profile" ]; then
    echo "Could not read the install profile of ${domain:-$site}. Stopping the hook." >&2
    exit 1
  fi
}

# Bayberry sites are installed with the core minimal profile.
is_bayberry_site() {
  [ "$profile" = "minimal" ]
}
