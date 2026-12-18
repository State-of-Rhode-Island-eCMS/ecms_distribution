<?php

/**
 * @file
 * Post update hooks for the ecms_authentication module.
 */

declare(strict_types=1);

use Drupal\ecms_authentication\ApiAccounts;

/**
 * Block user one for all sites.
 */
function ecms_authentication_post_update_block_user_one(&$sandbox): void {
  $userStorage = \Drupal::entityTypeManager()
    ->getStorage('user');

  /** @var \Drupal\user\UserInterface $user */
  $user = $userStorage->load(1);

  if ($user) {
    // Block user/1 for all sites.
    $user->block();
    $user->save();
  }
}

/**
 * Rebuild the container for the OOP hooks and autowired services.
 */
function ecms_authentication_post_update_oop_hooks_autowiring(&$sandbox): void {
  // Empty on purpose. Running a post update clears all caches, which rebuilds
  // the container and registers the new hooks class and service IDs.
}

/**
 * Force every active non-SSO account to change its password at next login.
 */
function ecms_authentication_post_update_expire_local_passwords(array &$sandbox): string {
  $userStorage = \Drupal::entityTypeManager()->getStorage('user');

  // password_policy provides the expiration flag. Without it there is nothing
  // to enforce the reset.
  $fieldDefinitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('user', 'user');
  if (!isset($fieldDefinitions['field_password_expiration'])) {
    return (string) t('Skipped: password_policy is not installed, so passwords cannot be expired.');
  }

  if (!isset($sandbox['uids'])) {
    $database = \Drupal::database();
    $query = $database->select('users_field_data', 'u')
      ->fields('u', ['uid'])
      ->condition('u.uid', 0, '>')
      ->condition('u.status', 1)
      ->orderBy('u.uid');

    // SSO accounts have an externalauth authmap entry and are exempt, matching
    // password_policy_cron().
    if ($database->schema()->tableExists('authmap')) {
      $query->leftJoin('authmap', 'a', '[a].[uid] = [u].[uid]');
      $query->isNull('a.uid');
    }

    $sandbox['uids'] = $query->execute()->fetchCol();
    $sandbox['total'] = count($sandbox['uids']);
    $sandbox['processed'] = 0;
    $sandbox['expired'] = 0;
  }

  $batch = array_splice($sandbox['uids'], 0, 50);

  /** @var \Drupal\user\UserInterface $user */
  foreach ($userStorage->loadMultiple($batch) as $user) {
    // API consumers authenticate with OAuth client credentials, so they are
    // exempt too.
    if (ApiAccounts::isApiAccount($user)) {
      continue;
    }

    $user->set('field_password_expiration', '1');
    $user->save();
    $sandbox['expired']++;
  }

  $sandbox['processed'] += count($batch);
  $sandbox['#finished'] = $sandbox['uids'] === [] ? 1 : $sandbox['processed'] / $sandbox['total'];

  return (string) t('Expired the passwords of @count non-SSO accounts.', ['@count' => $sandbox['expired']]);
}
