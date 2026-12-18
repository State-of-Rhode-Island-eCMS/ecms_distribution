<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_authentication\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\password_policy\Entity\PasswordPolicy;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests forcing non-SSO accounts to change their password.
 *
 * @see ecms_authentication_post_update_expire_local_passwords()
 * @see https://thinkoomph.jira.com/browse/RIGA-944
 */
#[Group('ecms_authentication')]
class ExpireLocalPasswordsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'datetime',
    'externalauth',
    'password_policy',
    'ecms_authentication',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installSchema('externalauth', ['authmap']);
    $this->installConfig(['password_policy']);

    require_once $this->container->get('extension.list.module')->getPath('ecms_authentication') . '/ecms_authentication.post_update.php';
  }

  /**
   * Only active accounts without an SSO mapping are expired.
   */
  public function testOnlyActiveLocalAccountsAreExpired(): void {
    // Take uid 1 so the accounts under test are ordinary users.
    $this->createUser();

    $local = $this->createUser();
    $sso = $this->createUser();
    $blocked = $this->createUser([], NULL, FALSE, ['status' => 0]);

    $this->container->get('externalauth.authmap')
      ->save($sso, 'openid_connect.windows_aad', 'aad-subject');

    $this->runPostUpdate();

    $this->assertTrue($this->isExpired($local), 'The local account is forced to change its password.');
    $this->assertFalse($this->isExpired($sso), 'The SSO account is left alone.');
    $this->assertFalse($this->isExpired($blocked), 'The blocked account is left alone.');
  }

  /**
   * The post update skips the eCMS API accounts.
   */
  public function testApiAccountsAreNotExpired(): void {
    $this->createUser();

    $local = $this->createUser();
    $recipient = $this->createApiRoleAccount('ecms_api_recipient');

    $this->runPostUpdate();

    $this->assertTrue($this->isExpired($local));
    $this->assertFalse($this->isExpired($recipient), 'The API role account is left alone.');
  }

  /**
   * Password policy's cron expires local accounts but not API accounts.
   */
  public function testCronDoesNotExpireApiAccounts(): void {
    PasswordPolicy::create([
      'id' => 'password_rules',
      'label' => 'Password Rules',
      'password_reset' => 90,
      'send_reset_email' => FALSE,
      'send_pending_email' => [0],
      'policy_constraints' => [],
      'roles' => ['authenticated' => 'authenticated'],
    ])->save();

    $this->createUser();

    $local = $this->createUser();
    $publisher = $this->createApiRoleAccount('ecms_api_publisher');

    $longAgo = gmdate('Y-m-d\TH:i:s', strtotime('-100 days'));
    foreach ([$local, $publisher] as $account) {
      $account->set('field_last_password_reset', $longAgo);
      $account->save();
    }

    password_policy_cron();

    $this->assertTrue($this->isExpired($local), 'The local account expires after 90 days.');
    $this->assertFalse($this->isExpired($publisher), 'The API role account never expires.');

    // The clock restarts so cron does not keep re-saving the API account.
    $publisher = $this->reload($publisher);
    $this->assertGreaterThan($longAgo, $publisher->get('field_last_password_reset')->value);
  }

  /**
   * Creates an account holding one of the eCMS API roles.
   */
  private function createApiRoleAccount(string $role): UserInterface {
    if (!Role::load($role)) {
      Role::create(['id' => $role, 'label' => $role])->save();
    }

    $account = $this->createUser();
    $account->addRole($role);
    $account->save();

    return $account;
  }

  /**
   * Sites with more accounts than one batch are processed completely.
   */
  public function testAllBatchesAreProcessed(): void {
    $accounts = [];
    for ($i = 0; $i < 120; $i++) {
      $accounts[] = $this->createUser();
    }

    $passes = $this->runPostUpdate();

    $this->assertSame(3, $passes);
    foreach ($accounts as $account) {
      $this->assertTrue($this->isExpired($account));
    }
  }

  /**
   * Runs the post update hook until it reports it has finished.
   *
   * @return int
   *   The number of passes it took.
   */
  private function runPostUpdate(): int {
    $sandbox = [];
    $passes = 0;
    do {
      ecms_authentication_post_update_expire_local_passwords($sandbox);
      $passes++;
    } while ($sandbox['#finished'] < 1 && $passes < 100);

    return $passes;
  }

  /**
   * Whether the account's password is flagged as expired.
   */
  private function isExpired(UserInterface $account): bool {
    return (bool) $this->reload($account)->get('field_password_expiration')->value;
  }

  /**
   * Loads the account fresh from storage.
   */
  private function reload(UserInterface $account): UserInterface {
    return $this->container->get('entity_type.manager')
      ->getStorage('user')
      ->loadUnchanged($account->id());
  }

}
