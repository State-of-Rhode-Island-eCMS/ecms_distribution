<?php

/**
 * @file
 * Checks what each eCMS role can reach and do on a Bayberry site.
 *
 * Run with drush php:script after the site recipes are applied. It creates
 * one user per role, named ci_<role>, if the user does not exist yet. Set
 * ROLE_USER_PREFIX to use other names, such as test_ on a local site. Then it
 * checks route access and entity access against the tables below. Drupal's
 * access checks are the same ones a page request runs, so no web server is
 * needed.
 *
 * It prints one "ok" or "not ok" line per check, and exits 1 if any check
 * fails. A check for a route or bundle the site does not have is skipped.
 *
 * Y means the role has access. A dash means it does not.
 */

declare(strict_types=1);

use Drupal\Core\Url;
use Drupal\user\Entity\User;

// The columns of the tables, in order.
$roles = [
  'anonymous',
  'content_author',
  'content_publisher',
  'site_admin',
  'drupal_admin',
  'content_editor',
  'administrator',
];

// Route access. The first column is anonymous.
$routes = [
  '/admin/content'                                      => '- - - - Y Y Y',
  '/admin/content/pages'                                => '- Y Y Y Y Y Y',
  '/node/add/news'                                      => '- Y Y Y Y - Y',
  '/media/add/image'                                    => '- Y Y Y Y Y Y',
  '/admin/content/media'                                => '- Y Y Y Y - Y',
  '/admin/content/block'                                => '- - - Y Y - Y',
  '/block/add/office_hours'                             => '- - - Y Y - Y',
  '/admin/structure/taxonomy/manage/news_type/overview' => '- - - Y Y - Y',
  '/admin/people'                                       => '- - - - Y - Y',
  '/admin/appearance'                                   => '- - - - Y - Y',
  '/admin/modules'                                      => '- - - - Y - Y',
  '/admin/structure/menu'                               => '- - - - Y - Y',
  '/admin/config/people/autologout'                     => '- - - Y Y - Y',
  '/admin/config/services/google-tag'                   => '- - - - Y - Y',
  '/admin/config/system/seckit'                         => '- - - - Y - Y',
  '/admin/config/security/password-policy'              => '- - - - Y - Y',
  '/admin/config/search/metatag'                        => '- - - - Y - Y',
];

// Create access, keyed by entity type and bundle.
$create = [
  'node:news'                  => '- Y Y Y Y - Y',
  'canvas_page:canvas_page'    => '- Y Y Y Y Y Y',
  'media:image'                => '- Y Y Y Y Y Y',
  'media:fillout'              => '- Y Y Y Y - Y',
  'block_content:office_hours' => '- - - Y Y - Y',
  'taxonomy_term:news_type'    => '- - - Y Y - Y',
];

// Update and delete access to an entity another user owns.
$operations = [
  'node:news update'                  => '- Y Y Y Y - Y',
  'node:news delete'                  => '- - Y Y Y - Y',
  'canvas_page:canvas_page update'    => '- Y Y Y Y Y Y',
  'canvas_page:canvas_page delete'    => '- Y Y Y Y Y Y',
  'block_content:office_hours update' => '- - - Y Y - Y',
];

$failures = 0;
$report = function (bool $passed, string $message) use (&$failures): void {
  echo ($passed ? 'ok' : 'not ok') . " - $message" . PHP_EOL;
  if (!$passed) {
    $failures++;
  }
};
$skip = fn (string $message) => print("ok - # SKIP $message" . PHP_EOL);

// Returns the expected value for a role from a table row.
$expects = function (string $row, string $role) use ($roles): bool {
  $values = preg_split('/\s+/', trim($row));
  return $values[array_search($role, $roles, TRUE)] === 'Y';
};

// One account per role. Saving a user also checks that every module that
// adds user fields left them in place.
$accounts = ['anonymous' => User::getAnonymousUser()];
$user_storage = \Drupal::entityTypeManager()->getStorage('user');
$prefix = getenv('ROLE_USER_PREFIX') ?: 'ci_';
foreach (array_slice($roles, 1) as $role) {
  $name = $prefix . $role;
  $account = user_load_by_name($name);
  if (!$account) {
    try {
      $account = $user_storage->create([
        'name' => $name,
        'mail' => "$name@example.com",
        'status' => 1,
        'roles' => [$role],
      ]);
      $account->save();
    }
    catch (\Throwable $e) {
      $report(FALSE, "a $role user can be saved: " . $e->getMessage());
      exit(1);
    }
  }
  $accounts[$role] = $account;
}
$report(TRUE, 'a user of each role can be saved');

$entity_type_manager = \Drupal::entityTypeManager();
$bundle_info = \Drupal::service('entity_type.bundle.info');
$has_bundle = function (string $entity_type_id, string $bundle) use ($entity_type_manager, $bundle_info): bool {
  return $entity_type_manager->hasDefinition($entity_type_id)
    && isset($bundle_info->getBundleInfo($entity_type_id)[$bundle]);
};

foreach ($routes as $path => $row) {
  try {
    $url = Url::fromUserInput($path);
    $routed = $url->isRouted();
  }
  catch (\Throwable) {
    $routed = FALSE;
  }
  if (!$routed) {
    $skip("$path does not exist on this site");
    continue;
  }
  foreach ($roles as $role) {
    $expected = $expects($row, $role);
    $report($url->access($accounts[$role]) === $expected, sprintf('%s %s %s', $role, $expected ? 'can reach' : 'cannot reach', $path));
  }
}

foreach ($create as $key => $row) {
  [$entity_type_id, $bundle] = explode(':', $key);
  if (!$has_bundle($entity_type_id, $bundle)) {
    $skip("$key does not exist on this site");
    continue;
  }
  $handler = $entity_type_manager->getAccessControlHandler($entity_type_id);
  $handler->resetCache();
  foreach ($roles as $role) {
    $expected = $expects($row, $role);
    $report($handler->createAccess($bundle, $accounts[$role]) === $expected, sprintf('%s %s create %s', $role, $expected ? 'can' : 'cannot', $key));
  }
}

// Entities owned by the administrator user, so no role owns them.
$owner = $accounts['administrator'];
$samples = [];
$sample = function (string $entity_type_id, string $bundle) use ($entity_type_manager, $owner, &$samples) {
  $key = "$entity_type_id:$bundle";
  if (!isset($samples[$key])) {
    $definition = $entity_type_manager->getDefinition($entity_type_id);
    $values = [];
    if ($definition->hasKey('bundle')) {
      $values[$definition->getKey('bundle')] = $bundle;
    }
    if ($definition->hasKey('label')) {
      $values[$definition->getKey('label')] = "CI role access $key";
    }
    if ($entity_type_id === 'block_content') {
      $values['reusable'] = TRUE;
    }
    $entity = $entity_type_manager->getStorage($entity_type_id)->create($values);
    if ($entity instanceof \Drupal\user\EntityOwnerInterface) {
      $entity->setOwner($owner);
    }
    $entity->save();
    $samples[$key] = $entity;
  }
  return $samples[$key];
};

foreach ($operations as $key => $row) {
  [$type_bundle, $operation] = explode(' ', $key);
  [$entity_type_id, $bundle] = explode(':', $type_bundle);
  if (!$has_bundle($entity_type_id, $bundle)) {
    $skip("$type_bundle does not exist on this site");
    continue;
  }
  $entity = $sample($entity_type_id, $bundle);
  $entity_type_manager->getAccessControlHandler($entity_type_id)->resetCache();
  foreach ($roles as $role) {
    $expected = $expects($row, $role);
    $report($entity->access($operation, $accounts[$role]) === $expected, sprintf('%s %s %s another user\'s %s', $role, $expected ? 'can' : 'cannot', $operation, $type_bundle));
  }
}

foreach ($samples as $entity) {
  $entity->delete();
}

if ($failures) {
  echo "$failures role access checks failed." . PHP_EOL;
  exit(1);
}
