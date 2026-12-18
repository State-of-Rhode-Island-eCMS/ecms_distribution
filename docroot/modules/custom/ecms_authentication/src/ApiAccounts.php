<?php

declare(strict_types=1);

namespace Drupal\ecms_authentication;

use Drupal\user\UserInterface;

/**
 * Identifies the eCMS syndication API accounts.
 *
 * These accounts sign in with OAuth client credentials, never a password, so
 * they are exempt from password expiration.
 */
final class ApiAccounts {

  /**
   * The roles held by the eCMS syndication API accounts.
   */
  const ROLES = [
    'ecms_api_publisher',
    'ecms_api_recipient',
  ];

  /**
   * Whether the account is one of the eCMS syndication API accounts.
   */
  public static function isApiAccount(UserInterface $account): bool {
    foreach (self::ROLES as $role) {
      if ($account->hasRole($role)) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
