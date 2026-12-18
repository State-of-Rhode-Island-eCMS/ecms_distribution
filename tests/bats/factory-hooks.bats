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
  run grep -n -e "pm:install acsf" -e "recipe core/recipes/standard" -e "recipe ../site-recipes/bayberry_site" -e "php:script" -e "cache:rebuild" "$STUB_CALLS"
  [ "${#lines[@]}" -eq 5 ]
  [[ "${lines[0]}" == *"pm:install acsf"* ]]
  [[ "${lines[1]}" == *"recipe core/recipes/standard"* ]]
  [[ "${lines[2]}" == *"recipe ../site-recipes/bayberry_site"* ]]
  [[ "${lines[3]}" == *"php:script $PROJECT_ROOT/factory-hooks/lib/grant-site-owner-admin.php"* ]]
  [[ "${lines[4]}" == *"cache:rebuild"* ]]
}

@test "apply-bayberry.sh writes to the post-install log" {
  run_hook post-site-install/apply-bayberry.sh minimal
  assert_success
  grep -q "Applying the Bayberry site recipes to example.ri.gov" "$HOOK_LOG_DIR"/post-install-example.ri.gov-*.log
}

@test "apply-bayberry.sh stops at the first failed step" {
  STUB_FAIL_ON="pm:install acsf" run_hook post-site-install/apply-bayberry.sh minimal
  [ "$status" -ne 0 ]
  assert_called "pm:install acsf"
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

@test "apply-bayberry.sh stops when the profile is unknown" {
  run_hook post-site-install/apply-bayberry.sh ""
  [ "$status" -eq 1 ]
  [[ "$output" == *"Could not read the install profile of example.ri.gov"* ]]
  refute_called "recipe"
}

@test "apply-bayberry.sh finds minimal after PHP notices" {
  STUB_NOISE="Deprecated: something in /var/www/x.php" run_hook post-site-install/apply-bayberry.sh minimal
  assert_success
  assert_called "recipe ../site-recipes/bayberry_site"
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

@test "apply-recipes.sh stops when the profile is unknown" {
  run_hook post-site-install/apply-recipes.sh ""
  [ "$status" -eq 1 ]
  refute_called "ecms_api"
}

@test "apply-recipes.sh skips minimal sites after PHP notices" {
  STUB_NOISE="Deprecated: something in /var/www/x.php" run_hook post-site-install/apply-recipes.sh minimal
  assert_success
  refute_called "ecms_api"
}

@test "apply-recipes.sh skips minimal sites" {
  run_hook post-site-install/apply-recipes.sh minimal
  assert_success
  refute_called "ecms_api"
}

# post-site-install/block-user-one.sh

@test "block-user-one.sh blocks user 1 on every site" {
  for profile in minimal ecms_base; do
    : > "$STUB_CALLS"
    run_hook post-site-install/block-user-one.sh "$profile"
    assert_success
    assert_called "user:block --uid=1"
  done
}

@test "block-user-one.sh writes to the post-install log" {
  run_hook post-site-install/block-user-one.sh minimal
  assert_success
  [ -f "$HOOK_LOG_DIR"/post-install-example.ri.gov-*.log ]
}

# post-site-install/set-site-email.sh

@test "set-site-email.sh sets the site email on every site" {
  for profile in minimal ecms_base; do
    : > "$STUB_CALLS"
    run_hook post-site-install/set-site-email.sh "$profile"
    assert_success
    assert_called "config:set system.site mail ecms@notification.ri.gov --yes"
  done
}

# db-update/site-update.sh

@test "site-update.sh imports features on eCMS profile sites" {
  for profile in ecms_base ecms_acquia; do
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

@test "site-update.sh ignores the eCMS custom arguments on minimal sites" {
  for argument in drupal11upgrade release301; do
    : > "$STUB_CALLS"
    run_hook db-update/site-update.sh minimal "$argument"
    assert_success
    assert_called "updatedb --yes"
    refute_called "drush_profile_convert.php"
    refute_called "asset_injector"
    refute_called "features"
  done
}

@test "site-update.sh fails on minimal sites when updatedb fails" {
  STUB_FAIL_ON="updatedb" run_hook db-update/site-update.sh minimal
  [ "$status" -ne 0 ]
  assert_called "updatedb --yes"
  refute_called "cache-rebuild"
}

@test "site-update.sh fails on minimal sites when the cache rebuild fails" {
  STUB_FAIL_ON="cache-rebuild" run_hook db-update/site-update.sh minimal
  [ "$status" -ne 0 ]
  assert_called "cache-rebuild"
}

@test "site-update.sh stops when the profile is unknown" {
  run_hook db-update/site-update.sh ""
  [ "$status" -eq 1 ]
  refute_called "updatedb"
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
