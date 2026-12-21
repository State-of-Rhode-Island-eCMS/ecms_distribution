<?php

declare(strict_types=1);

namespace Drupal\ecms_authentication\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\ecms_authentication\ApiAccounts;
use Drupal\user\UserInterface;

/**
 * Password expiration hooks for the eCMS user accounts.
 */
class PasswordExpirationHooks {

  /**
   * Constructs a PasswordExpirationHooks object.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for user entities.
   *
   * API consumers authenticate with OAuth client credentials, not a password,
   * so their passwords never expire. password_policy has no hook to exclude
   * accounts, so undo the flag when its cron sets it.
   *
   * @see password_policy_cron()
   */
  #[Hook('user_presave')]
  public function userPresave(UserInterface $account): void {
    if (
      $account->isNew()
      || !$account->hasField('field_password_expiration')
      || !$account->get('field_password_expiration')->value
      || !ApiAccounts::isApiAccount($account)
    ) {
      return;
    }

    $account->set('field_password_expiration', 0);

    // Restart the 90-day clock, otherwise every cron run would select and save
    // the account again.
    $now = $this->dateFormatter->format(
      $this->time->getRequestTime(),
      'custom',
      DateTimeItemInterface::DATETIME_STORAGE_FORMAT,
      DateTimeItemInterface::STORAGE_TIMEZONE,
    );
    $account->set('field_last_password_reset', $now);
  }

}
