#!/usr/bin/env bats
#
# Tests that each Site Factory hook acts only on its own kind of site. The
# hooks run against a stub drush, so no site or database is needed.

load helpers

setup() {
  setup_stubs
}

# post-site-install/apply-bayberry.sh

@test "apply-bayberry.sh sets up minimal sites in order" {
  run_hook post-site-install/apply-bayberry.sh minimal
  assert_success
  run grep -n -e "pm:install acsf" -e "recipe core/recipes/standard" -e "recipe ../site-recipes/bayberry_site" -e "cache:rebuild" "$STUB_CALLS"
  [ "${#lines[@]}" -eq 4 ]
  [[ "${lines[0]}" == *"pm:install acsf"* ]]
  [[ "${lines[1]}" == *"recipe core/recipes/standard"* ]]
  [[ "${lines[2]}" == *"recipe ../site-recipes/bayberry_site"* ]]
  [[ "${lines[3]}" == *"cache:rebuild"* ]]
}

@test "apply-bayberry.sh writes to the post-install log" {
  run_hook post-site-install/apply-bayberry.sh minimal
  assert_success
  grep -q "Applying the Bayberry site recipes to example.ri.gov" "$HOOK_LOG_DIR"/post-install-example.ri.gov-*.log
}

@test "apply-bayberry.sh stops at the first failed step" {
  STUB_DRUSH_EXIT=1 run_hook post-site-install/apply-bayberry.sh minimal
  [ "$status" -ne 0 ]
  refute_called "recipe"
}

@test "apply-bayberry.sh skips eCMS profile sites" {
  for profile in ecms_base ecms_acquia; do
    run_hook post-site-install/apply-bayberry.sh "$profile"
    assert_success
    refute_called "pm:install"
    refute_called "recipe"
  done
}

@test "apply-bayberry.sh skips sites with an unknown profile" {
  run_hook post-site-install/apply-bayberry.sh ""
  assert_success
  refute_called "recipe"
}

# post-site-install/apply-recipes.sh

@test "apply-recipes.sh connects eCMS profile sites to the hub" {
  for profile in ecms_base ecms_acquia; do
    : > "$STUB_CALLS"
    run_hook post-site-install/apply-recipes.sh "$profile"
    assert_success
    assert_called "pm:install ecms_api_publisher"
    assert_called "pm:install ecms_api_recipient"
    assert_called "recipe profiles/contrib/ecms_profile/ecms_base/recipes/ecms_api_press_release_publisher"
    assert_called "cache:rebuild"
  done
}

@test "apply-recipes.sh keeps the old behavior when the profile is unknown" {
  run_hook post-site-install/apply-recipes.sh ""
  assert_success
  assert_called "pm:install ecms_api_publisher"
}

@test "apply-recipes.sh skips minimal sites" {
  run_hook post-site-install/apply-recipes.sh minimal
  assert_success
  refute_called "ecms_api"
}

# db-update/site-update.sh

@test "site-update.sh imports features on eCMS profile sites" {
  for profile in ecms_base ecms_acquia ""; do
    : > "$STUB_CALLS"
    run_hook db-update/site-update.sh "$profile"
    assert_success
    assert_called "updatedb --yes"
    assert_called "features:import ecms_basic_page"
    refute_called "features:import ecms_event"
    assert_called "^mail "
  done
}

@test "site-update.sh runs updates but no features on minimal sites" {
  run_hook db-update/site-update.sh minimal
  assert_success
  assert_called "updatedb --yes"
  assert_called "cache-rebuild"
  refute_called "features"
  refute_called "^mail "
}

@test "site-update.sh runs the profile conversion for drupal11upgrade" {
  run_hook db-update/site-update.sh ecms_acquia drupal11upgrade
  assert_success
  assert_called "scr /var/www/html/riecms.01test/docroot/profiles/contrib/ecms_profile/scripts/drush_profile_convert.php"
}

@test "site-update.sh skips the external test site" {
  STUB_PROFILE=ecms_base run "$PROJECT_ROOT/factory-hooks/db-update/site-update.sh" external.test-riecms.acsitefactory.com 01test db example.ri.gov
  assert_success
  [ ! -s "$STUB_CALLS" ]
}
