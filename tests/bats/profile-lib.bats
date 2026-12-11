#!/usr/bin/env bats
#
# Tests for factory-hooks/lib/profile.sh.

load helpers

setup() {
  setup_stubs
  site=riecms
  env=01test
  domain=example.ri.gov
}

@test "profile holds the install profile that drush reports" {
  STUB_PROFILE=ecms_acquia
  export STUB_PROFILE
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  [ "$profile" = "ecms_acquia" ]
  assert_called "core:status --field=install-profile"
}

@test "profile ignores PHP notices and spaces around the value" {
  export STUB_NOISE=$'Deprecated: a notice\n\nWarning: another notice'
  export STUB_PROFILE="  minimal  "
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  [ "$profile" = "minimal" ]
}

@test "profile is empty when drush fails after printing a notice" {
  export STUB_NOISE="Deprecated: a notice"
  export STUB_PROFILE="minimal"
  export STUB_FAIL_ON="core:status"
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  [ -z "$profile" ]
  run require_profile
  [ "$status" -eq 1 ]
}

@test "require_profile passes when the profile is known" {
  export STUB_PROFILE=ecms_base
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  require_profile
}

@test "require_profile stops the hook when the profile is unknown" {
  export STUB_PROFILE=""
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  run require_profile
  [ "$status" -eq 1 ]
  [[ "$output" == *"Could not read the install profile of example.ri.gov"* ]]
}

@test "is_bayberry_site is true for the minimal profile" {
  export STUB_PROFILE=minimal
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  is_bayberry_site
}

@test "is_bayberry_site is false for eCMS profiles and an unknown profile" {
  for STUB_PROFILE in ecms_base ecms_acquia ""; do
    export STUB_PROFILE
    . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
    run is_bayberry_site
    [ "$status" -ne 0 ]
  done
}

@test "the defaults match the Acquia paths" {
  unset DRUSH_CMD HOOK_LOG_DIR
  # Without the stub on DRUSH_CMD the lookup fails, which leaves profile empty.
  AH_SITE_NAME=riecms01test
  . "$PROJECT_ROOT/factory-hooks/lib/profile.sh"
  [ "$docroot" = "/var/www/html/riecms.01test/docroot" ]
  [ "$DRUSH_CMD" = "/var/www/html/riecms.01test/vendor/bin/drush --verbose --root=/var/www/html/riecms.01test/docroot --uri=https://example.ri.gov" ]
  [ "$HOOK_LOG_DIR" = "/var/log/sites/riecms01test/logs/$(hostname -s)" ]
  [ -z "$profile" ]
}
