<?php

/**
 * @file
 * Gives the admin role to the site owner of a new Bayberry site.
 *
 * Run with drush php:script from factory-hooks/post-site-install/
 * apply-bayberry.sh, after the standard recipe.
 *
 * Site Factory creates the site owner during the install and gives the owner
 * the first role marked is_admin. The minimal profile has no such role at
 * that point; the standard recipe creates it later. This script does what
 * Site Factory could not: it gives that role to every account except uid 1,
 * which at this point is only the site owner.
 */

declare(strict_types=1);

use Drupal\user\Entity\User;

$admin_roles = \Drupal::entityQuery('user_role')
  ->condition('is_admin', TRUE)
  ->accessCheck(FALSE)
  ->execute();
$admin_role = reset($admin_roles);
if (!$admin_role) {
  throw new \RuntimeException('The site has no admin role. Was the standard recipe applied?');
}

$uids = \Drupal::entityQuery('user')
  ->condition('uid', 1, '>')
  ->accessCheck(FALSE)
  ->execute();

foreach (User::loadMultiple($uids) as $account) {
  if (!$account->hasRole($admin_role)) {
    $account->addRole($admin_role)->save();
    echo "Gave the $admin_role role to {$account->getAccountName()}." . PHP_EOL;
  }
}
