#!/usr/bin/env bash
#
# Smoke test for a new Bayberry site. It follows the site admin workflow:
#
#   1. Install the site and run the Site Factory post-install hooks. Check
#      that user 1 is blocked and the site email is set. Check the eCMS
#      baseline: roles, meta tags, automated logout, password policy and
#      Security Kit. Check the Acquia hosting modules and page caching.
#      Check the default Bayberry recipes: theme, media, Canvas and the
#      Social media menu.
#   2. Check that Project Browser lists only the eCMS recipes.
#   3. Apply ecms_fillout_media, ecms_gtranslate, ecms_office_hours,
#      ecms_sso, ecms_analytics and ecms_news through Project Browser.
#   4. Run the Drupal Test Traits tests in tests/src/ExistingSite, such as
#      what each role can reach and do. They need a web server. Without
#      DTT_BASE_URL, the test starts PHP's built-in server on port 8888.
#
# Run it from the project root. It reinstalls the site and drops all its
# tables. Outside CI, pass --yes to confirm:
#
#   scripts/ci/test-bayberry-site.sh --yes
#
# DRUSH sets the drush command (default: vendor/bin/drush). To test a
# throwaway site instead of the default one, set DRUSH to
# "vendor/bin/drush --uri=<site>" and DRUPAL_DEV_SITE_PATH to sites/<site>.
# The built-in server picks the site by host, so name the site directory
# 8888.127.0.0.1, or set DTT_BASE_URL to a server that serves the site.
#
# Recipe paths are relative to the docroot, the same as in the hook.

set -euo pipefail

if [ -z "${CI:-}" ] && [ "${1:-}" != "--yes" ]; then
  echo "This test reinstalls the site and drops its database tables." >&2
  echo "Run it again with --yes to confirm." >&2
  exit 2
fi

read -r -a drush <<< "${DRUSH:-vendor/bin/drush}"

pass() { echo "ok - $*"; }
fail() { echo "not ok - $*" >&2; exit 1; }

assert_eq() {
  local expected="$1" actual="$2" message="$3"
  [ "$expected" = "$actual" ] || fail "$message: expected '$expected', got '$actual'"
  pass "$message"
}

# Prints "1" for each listed module that is enabled, "0" for the others.
module_enabled() {
  "${drush[@]}" php:eval "echo (int) \Drupal::moduleHandler()->moduleExists('$1');"
}

# Prints the machine names that the eCMS recipes source lists.
catalog() {
  "${drush[@]}" php:eval '
    $page = \Drupal::service(\Drupal\project_browser\QueryManager::class)->getProjects("ecms_recipes");
    $names = array_map(fn ($p) => $p->machineName, $page->list);
    sort($names);
    echo implode(",", $names);
  '
}

# Applies a catalog recipe with the activator that Project Browser uses.
activate() {
  "${drush[@]}" php:eval '
    $page = \Drupal::service(\Drupal\project_browser\QueryManager::class)->getProjects("ecms_recipes");
    foreach ($page->list as $project) {
      if ($project->machineName === "'"$1"'") {
        \Drupal::service(\Drupal\project_browser\ActivationManager::class)->activate($project);
        echo "applied";
        return;
      }
    }
    echo "missing";
  '
}

# Runs the Drupal Test Traits tests against the site.
run_existing_site_tests() {
  local base_url="${DTT_BASE_URL:-}" server_pid="" status=0
  if [ -z "$base_url" ]; then
    base_url="http://127.0.0.1:8888"
    (cd docroot && exec php -S 127.0.0.1:8888 .ht.router.php) > /dev/null 2>&1 &
    server_pid=$!
    for _ in $(seq 1 30); do
      curl -s -o /dev/null "$base_url/" && break
      sleep 1
    done
  fi
  DTT_BASE_URL="$base_url" vendor/bin/phpunit -c phpunit.xml --testsuite existing-site --testdox || status=$?
  [ -n "$server_pid" ] && kill "$server_pid" 2> /dev/null
  return "$status"
}

install_site() {
  "${drush[@]}" site:install minimal --yes --account-name=admin
  # Site Factory creates the site owner before the post-install hook runs.
  "${drush[@]}" user:create site_owner --mail=site_owner@example.com
  # Run the real hooks in name order, as Site Factory does. Recipe paths are
  # relative to the docroot.
  local log_dir hook
  log_dir="$(mktemp -d)"
  for hook in factory-hooks/post-site-install/*.sh; do
    DRUSH_CMD="${drush[*]}" HOOK_LOG_DIR="$log_dir" \
      "$hook" local 01dev db localhost \
      || { cat "$log_dir"/*.log; fail "$(basename "$hook") failed"; }
  done
  cat "$log_dir"/*.log
}

echo "# Install the site as Site Factory does"
install_site

assert_eq "bayberry" "$("${drush[@]}" config:get system.theme default --format=string)" "bayberry is the default theme"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) user_load_by_name("site_owner")->hasRole("administrator");')" \
  "the site owner has the administrator role"
assert_eq "0" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\User::load(1)->isActive();')" \
  "user 1 is blocked"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) user_load_by_name("site_owner")->isActive();')" \
  "the site owner is active"
if "${drush[@]}" user:login --uid=1 >/dev/null 2>&1; then
  fail "drush user:login refuses user 1"
fi
pass "drush user:login refuses user 1"
assert_eq "ecms@notification.ri.gov" "$("${drush[@]}" config:get system.site mail --format=string)" "the site email is set"
for module in acsf project_browser package_manager ecms_project_browser; do
  assert_eq "1" "$(module_enabled "$module")" "$module is enabled"
done
for module in openid_connect ecms_authentication google_tag; do
  assert_eq "0" "$(module_enabled "$module")" "$module is not enabled yet"
done
echo "# Text formats"
assert_eq "basic_html,full_html,minimal,plain_text,restricted_html" \
  "$("${drush[@]}" php:eval '$ids = array_keys(array_filter(filter_formats(), fn ($f) => !str_starts_with($f->id(), "canvas_"))); sort($ids); echo implode(",", $ids);')" \
  "the eCMS profile text formats exist"
for role in content_author content_publisher site_admin; do
  assert_eq "basic_html,minimal,plain_text" \
    "$("${drush[@]}" php:eval "\$a = \\Drupal::entityTypeManager()->getStorage('user')->create(['uid' => 99999, 'roles' => ['$role']]); \$ids = array_keys(array_filter(filter_formats(\$a), fn (\$f) => !str_starts_with(\$f->id(), 'canvas_'))); sort(\$ids); echo implode(',', \$ids);")" \
    "$role uses Basic HTML and Minimal, not Full HTML"
done
echo "# Default Bayberry recipes"
for module in canvas canvas_icon_picker media_library; do
  assert_eq "1" "$(module_enabled "$module")" "$module is enabled"
done
assert_eq "document,image" \
  "$("${drush[@]}" php:eval '$ids = array_keys(\Drupal::entityTypeManager()->getStorage("media_type")->loadMultiple()); sort($ids); echo implode(",", $ids);')" \
  "the image and document media types exist"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::entityTypeManager()->getStorage("component")->load("sdc.bayberry.heading"); echo (int) ($c && $c->status());')" \
  "Canvas has the sdc.bayberry.heading component, enabled"
assert_eq "0" \
  "$("${drush[@]}" php:eval 'echo count(array_filter(\Drupal::entityTypeManager()->getStorage("component")->loadMultiple(), fn ($c) => $c->status() && str_starts_with($c->id(), "sdc.") && !str_starts_with($c->id(), "sdc.bayberry.")));')" \
  "Canvas offers no other single-directory components"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal\system\Entity\Menu::load("social");')" \
  "the Social media menu exists"
assert_eq "0" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal\node\Entity\NodeType::load("news");')" \
  "the News content type does not exist yet"
assert_eq "ecms_recipes" \
  "$("${drush[@]}" php:eval 'echo implode(",", array_keys(\Drupal::config("project_browser.admin_settings")->get("enabled_sources")));')" \
  "ecms_recipes is the only Project Browser source"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal::service("plugin.manager.sdc")->hasDefinition("bayberry:heading");')" \
  "the bayberry:heading component exists"
assert_eq "bayberry_content,bayberry_messages,bayberry_page_title,bayberry_primary_admin_actions,bayberry_primary_local_tasks,bayberry_site_branding" \
  "$("${drush[@]}" php:eval '$ids = array_keys(\Drupal::entityTypeManager()->getStorage("block")->loadByProperties(["theme" => "bayberry"])); sort($ids); echo implode(",", $ids);')" \
  "Bayberry has only its own blocks"
# Render the template directly. Component prop validation would reject the
# value before the template sees it.
assert_eq "h2" \
  "$("${drush[@]}" php:eval 'echo preg_match("/^\s*<(\w+)/", (string) \Drupal::service("twig")->load("themes/custom/bayberry/components/heading/heading.twig")->render(["text" => "x", "level" => "div onclick=alert(1)"]), $m) ? $m[1] : "none";')" \
  "the heading falls back to h2 for an unknown level"

echo "# eCMS baseline"
for module in metatag metatag_open_graph metatag_extended_perms autologout password_policy password_policy_length password_policy_character_types seckit; do
  assert_eq "1" "$(module_enabled "$module")" "$module is enabled"
done
assert_eq "content_author:Content Author,content_publisher:Content Publisher,drupal_admin:Drupal_Admin,site_admin:Site Admin" \
  "$("${drush[@]}" php:eval '$out = []; foreach (["content_author", "content_publisher", "drupal_admin", "site_admin"] as $id) { $out[] = $id . ":" . (\Drupal\user\Entity\Role::load($id)?->label() ?? "missing"); } echo implode(",", $out);')" \
  "the four eCMS roles exist with the labels Azure AD matches"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\Role::load("drupal_admin")->isAdmin();')" \
  "Drupal_Admin is an admin role"
assert_eq "403,404,front,global,node,taxonomy_term,user" \
  "$("${drush[@]}" php:eval '$ids = array_keys(\Drupal::entityTypeManager()->getStorage("metatag_defaults")->loadMultiple()); sort($ids); echo implode(",", $ids);')" \
  "the Metatag defaults exist"
assert_eq "28800" "$("${drush[@]}" config:get autologout.settings timeout --format=string)" "automated logout waits eight hours"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\Role::load("site_admin")->hasPermission("administer autologout");')" \
  "Site Admin manages automated logout"
assert_eq "authenticated" \
  "$("${drush[@]}" php:eval 'echo implode(",", \Drupal\password_policy\Entity\PasswordPolicy::load("password_rules")?->getRoles() ?? []);')" \
  "the password policy applies to authenticated users"
assert_eq "90:0" \
  "$("${drush[@]}" php:eval '$p = \Drupal\password_policy\Entity\PasswordPolicy::load("password_rules"); echo $p?->getPasswordReset() . ":" . (int) $p?->get("send_reset_email");')" \
  "local passwords expire after 90 days without a reset email"
assert_eq "1:same-origin" \
  "$("${drush[@]}" php:eval '$c = \Drupal::config("seckit.settings"); echo (int) $c->get("seckit_ssl.hsts") . ":" . $c->get("seckit_various.coop_policy");')" \
  "Security Kit sends HSTS and the same-origin COOP header"

echo "# Acquia hosting"
for module in acquia_connector acquia_purge purge purge_drush purge_processor_cron purge_processor_lateruntime purge_queuer_coretags purge_ui syslog; do
  assert_eq "1" "$(module_enabled "$module")" "$module is enabled"
done
assert_eq "acquia_purge" \
  "$("${drush[@]}" php:eval 'echo implode(",", array_column(\Drupal::config("purge.plugins")->get("purgers") ?? [], "plugin_id"));')" \
  "Acquia Purge is the only purger"
assert_eq "31536000:1:1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::configFactory()->getEditable("system.performance"); echo $c->get("cache.page.max_age") . ":" . (int) $c->get("css.preprocess") . ":" . (int) $c->get("js.preprocess");')" \
  "pages are cached for one year with CSS and JS aggregation"

echo "# Project Browser catalog"
assert_eq "ecms_analytics,ecms_fillout_media,ecms_gtranslate,ecms_news,ecms_office_hours,ecms_sso" "$(catalog)" "Project Browser lists only the eCMS recipes"

echo "# Canvas"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal\views\Entity\View::load("canvas_pages");')" \
  "the Canvas pages list exists"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\Role::load("content_editor")->hasPermission("edit canvas_page");')" \
  "content editors can edit Canvas pages"
for role in content_author content_publisher site_admin; do
  assert_eq "1" \
    "$("${drush[@]}" php:eval "echo (int) \\Drupal\\user\\Entity\\Role::load('$role')->hasPermission('edit canvas_page');")" \
    "$role can edit Canvas pages"
done
assert_eq '["image"]' \
  "$("${drush[@]}" php:eval 'echo json_encode(\Drupal::service("entity_field.manager")->getBaseFieldDefinitions("canvas_page")["image"]->getSetting("handler_settings")["target_bundles"]);')" \
  "the Canvas page image field allows the image media type"

echo "# Apply Fillout forms from Project Browser"
assert_eq "applied" "$(activate ecms_fillout_media)" "ecms_fillout_media applied"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (\Drupal\media\Entity\MediaType::load("fillout")?->getSource()->getPluginId() === "fillout");')" \
  "the fillout media type uses the Fillout source"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::entityTypeManager()->getStorage("component")->load("block.ecms_fillout_form"); echo (int) ($c && $c->status());')" \
  "Canvas has the Fillout form block component, enabled"

echo "# Apply GTranslate from Project Browser"
assert_eq "applied" "$(activate ecms_gtranslate)" "ecms_gtranslate applied"
assert_eq "1" "$(module_enabled gtranslate)" "gtranslate is enabled"
assert_eq "lang_names" "$("${drush[@]}" config:get gtranslate.settings widget_look --format=string)" "GTranslate uses the language names widget"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::entityTypeManager()->getStorage("component")->load("block.gtranslate_block"); echo (int) ($c && $c->status());')" \
  "Canvas has the GTranslate block component, enabled"

echo "# Apply Office hours from Project Browser"
assert_eq "applied" "$(activate ecms_office_hours)" "ecms_office_hours applied"
assert_eq "1" "$(module_enabled office_hours)" "office_hours is enabled"
assert_eq "office_hours" \
  "$("${drush[@]}" php:eval 'echo (\Drupal::service("entity_field.manager")->getFieldDefinitions("block_content", "office_hours")["field_office_hours"] ?? NULL)?->getType();')" \
  "the Office hours block type has its hours field"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\Role::load("site_admin")->hasPermission("create office_hours block content");')" \
  "Site Admin can add an Office hours block"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$b = \Drupal\block_content\Entity\BlockContent::create(["type" => "office_hours", "info" => "CI office hours", "reusable" => TRUE]); $b->save(); $c = \Drupal::entityTypeManager()->getStorage("component")->load("block.block_content." . $b->uuid()); echo (int) ($c && $c->status()); $b->delete();')" \
  "Canvas switches on the component of a new Office hours block"

echo "# Apply SSO from Project Browser"
assert_eq "applied" "$(activate ecms_sso)" "ecms_sso applied"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal::entityTypeManager()->getStorage("openid_connect_client")->load("windows_aad");')" \
  "the windows_aad OpenID Connect client exists"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$role = \Drupal\user\Entity\Role::load("drupal_admin"); echo (int) ($role && $role->isAdmin());')" \
  "the drupal_admin role exists and is an admin role"
assert_eq "replace" "$("${drush[@]}" config:get openid_connect.settings user_login_display --format=string)" "SSO replaces the login form"
assert_eq "modules/custom/ecms_authentication" \
  "$("${drush[@]}" php:eval 'echo \Drupal::service("extension.list.module")->getPath("ecms_authentication");')" \
  "the root copy of ecms_authentication is active"
for hook in openid_connect_pre_authorize openid_connect_userinfo_save; do
  assert_eq "1" \
    "$("${drush[@]}" php:eval "echo (int) \\Drupal::moduleHandler()->hasImplementations('$hook', 'ecms_authentication');")" \
    "ecms_authentication implements $hook"
done

echo "# Apply analytics from Project Browser"
assert_eq "applied" "$(activate ecms_analytics)" "ecms_analytics applied"
assert_eq "1" "$(module_enabled google_tag)" "google_tag is enabled"
assert_eq "0:request_path,response_code,user_role" \
  "$("${drush[@]}" php:eval '$c = \Drupal\google_tag\Entity\TagContainer::load("ecms"); echo $c ? (int) $c->status() . ":" . implode(",", array_keys($c->get("conditions"))) : "missing";')" \
  "the Google Tag container exists, disabled, with the profile conditions"
assert_eq "ecms" "$("${drush[@]}" config:get google_tag.settings default_google_tag_entity --format=string)" "the ecms container is the default Google Tag container"

echo "# Apply News from Project Browser"
assert_eq "applied" "$(activate ecms_news)" "ecms_news applied"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal\node\Entity\NodeType::load("news");')" \
  "the News content type exists"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) (bool) \Drupal::entityTypeManager()->getStorage("content_template")->load("node.news.full");')" \
  "News has its Canvas template"
assert_eq "1" \
  "$("${drush[@]}" php:eval 'echo (int) \Drupal\user\Entity\Role::load("content_author")->hasPermission("edit own news content");')" \
  "authors edit their own News items"
assert_eq "[]" \
  "$("${drush[@]}" php:eval 'echo json_encode(\Drupal\field\Entity\FieldConfig::loadByName("node", "news", "field_news_body")->getSetting("allowed_formats"));')" \
  "the News body accepts every format the editor can use"
assert_eq "metatag_firehose:[node:field_news_summary]" \
  "$("${drush[@]}" php:eval '$w = \Drupal::service("entity_display.repository")->getFormDisplay("node", "news")->getComponent("field_meta_tags_news"); $d = \Drupal\metatag\Entity\MetatagDefaults::load("node__news"); echo ($w["type"] ?? "none") . ":" . ($d?->get("tags")["description"] ?? "none");')" \
  "News has the Meta tags field and a description default from its summary"

echo "# Drupal Test Traits tests"
run_existing_site_tests || fail "the existing-site tests failed"
pass "the existing-site tests pass"

echo "# Recipes apply again without errors"
"${drush[@]}" recipe ../site-recipes/bayberry_site
pass "bayberry_site applies again"

echo "# Reinstall and apply the catalog recipes in another order"
install_site
assert_eq "applied" "$(activate ecms_sso)" "ecms_sso applied first"
assert_eq "applied" "$(activate ecms_fillout_media)" "ecms_fillout_media applied second"
assert_eq "applied" "$(activate ecms_gtranslate)" "ecms_gtranslate applied third"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::entityTypeManager()->getStorage("component")->load("block.ecms_fillout_form"); echo (int) ($c && $c->status());')" \
  "Canvas finds the Fillout form block when it is applied later"
assert_eq "1" \
  "$("${drush[@]}" php:eval '$c = \Drupal::entityTypeManager()->getStorage("component")->load("block.gtranslate_block"); echo (int) ($c && $c->status());')" \
  "Canvas finds the GTranslate block when it is applied later"
assert_eq "1" "$(module_enabled canvas)" "canvas is enabled"
assert_eq "1" "$(module_enabled canvas_icon_picker)" "canvas_icon_picker is enabled"
assert_eq "1" "$(module_enabled openid_connect)" "openid_connect is enabled"

echo "All Bayberry site checks passed."
