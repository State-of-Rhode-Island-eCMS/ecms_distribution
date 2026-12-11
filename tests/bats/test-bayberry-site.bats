#!/usr/bin/env bats
#
# Tests the safety guard of scripts/ci/test-bayberry-site.sh. The script
# reinstalls the site, so it must not run by accident.

load helpers

setup() {
  setup_stubs
  export DRUSH="drush"
}

@test "the smoke test refuses to run outside CI without --yes" {
  CI= run "$PROJECT_ROOT/scripts/ci/test-bayberry-site.sh"
  [ "$status" -eq 2 ]
  [[ "$output" == *"Run it again with --yes"* ]]
  [ ! -s "$STUB_CALLS" ]
}

@test "the smoke test starts with --yes" {
  # The stub drush returns no values, so the first assertion fails. The site
  # install must have been called before that.
  CI= run "$PROJECT_ROOT/scripts/ci/test-bayberry-site.sh" --yes
  [ "$status" -eq 1 ]
  assert_called "site:install minimal --yes"
}

@test "the smoke test starts in CI without --yes" {
  CI=true run "$PROJECT_ROOT/scripts/ci/test-bayberry-site.sh"
  [ "$status" -eq 1 ]
  assert_called "site:install minimal --yes"
}
