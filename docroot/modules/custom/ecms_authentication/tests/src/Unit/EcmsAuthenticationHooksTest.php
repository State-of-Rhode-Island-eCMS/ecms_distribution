<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_authentication\Unit;

use Drupal\ecms_authentication\EcmsUserAuthentication;
use Drupal\ecms_authentication\Hook\EcmsAuthenticationHooks;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the OpenID Connect hooks.
 */
#[CoversClass(EcmsAuthenticationHooks::class)]
#[Group('ecms_authentication')]
class EcmsAuthenticationHooksTest extends UnitTestCase {

  /**
   * AAD groups as the windows_aad plugin returns them.
   */
  private const AAD_GROUPS = [
    ['displayName' => 'Drupal_Admin'],
    ['displayName' => 'example.ri.gov'],
  ];

  /**
   * Tests that the pre-authorize hook passes the AAD group names on.
   */
  public function testPreAuthorizeWithAadGroups(): void {
    $service = $this->createMock(EcmsUserAuthentication::class);
    $service->expects($this->once())
      ->method('checkGroupAccess')
      ->with(['Drupal_Admin', 'example.ri.gov'])
      ->willReturn(TRUE);

    $hooks = new EcmsAuthenticationHooks($service);
    $this->assertTrue($hooks->openidConnectPreAuthorize(NULL, [
      'plugin_id' => 'windows_aad',
      'userinfo' => ['aad_groups' => self::AAD_GROUPS],
    ]));
  }

  /**
   * Tests that other plugins and missing groups check an empty group list.
   */
  public function testPreAuthorizeWithoutAadGroups(): void {
    $service = $this->createMock(EcmsUserAuthentication::class);
    $service->expects($this->exactly(2))
      ->method('checkGroupAccess')
      ->with([])
      ->willReturn(FALSE);

    $hooks = new EcmsAuthenticationHooks($service);
    $this->assertFalse($hooks->openidConnectPreAuthorize(NULL, [
      'plugin_id' => 'generic',
      'userinfo' => ['aad_groups' => self::AAD_GROUPS],
    ]));
    $this->assertFalse($hooks->openidConnectPreAuthorize(NULL, [
      'plugin_id' => 'windows_aad',
      'userinfo' => [],
    ]));
  }

  /**
   * Tests that the userinfo save hook removes the admin group when needed.
   */
  public function testUserinfoSave(): void {
    $account = $this->createMock(UserInterface::class);
    $service = $this->createMock(EcmsUserAuthentication::class);
    $service->expects($this->once())
      ->method('removeAdminGroup')
      ->with(['Drupal_Admin', 'example.ri.gov'], $account);

    $hooks = new EcmsAuthenticationHooks($service);
    $hooks->openidConnectUserinfoSave($account, [
      'plugin_id' => 'windows_aad',
      'userinfo' => ['aad_groups' => self::AAD_GROUPS],
    ]);
  }

  /**
   * Tests that the userinfo save hook skips other plugins and empty groups.
   */
  public function testUserinfoSaveSkips(): void {
    $account = $this->createMock(UserInterface::class);
    $service = $this->createMock(EcmsUserAuthentication::class);
    $service->expects($this->never())->method('removeAdminGroup');

    $hooks = new EcmsAuthenticationHooks($service);
    $hooks->openidConnectUserinfoSave($account, [
      'plugin_id' => 'generic',
      'userinfo' => ['aad_groups' => self::AAD_GROUPS],
    ]);
    $hooks->openidConnectUserinfoSave($account, [
      'plugin_id' => 'windows_aad',
      'userinfo' => ['aad_groups' => []],
    ]);
  }

}
