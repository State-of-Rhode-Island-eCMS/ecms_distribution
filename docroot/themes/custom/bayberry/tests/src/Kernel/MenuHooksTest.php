<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\MenuHooks;
use Drupal\Core\Url;
use Drupal\path_alias\AliasManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests flagging the main menu link for the current page's section.
 */
#[CoversClass(MenuHooks::class)]
#[Group('bayberry')]
class MenuHooksTest extends BayberryKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'path_alias'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // System routes stand in for pages, with these aliases.
    $aliases = [
      '/user/login' => '/get-involved',
      '/user/password' => '/get-involved/share-an-idea',
      '/user/register' => '/news',
    ];
    $alias_manager = $this->createMock(AliasManagerInterface::class);
    $alias_manager->method('getAliasByPath')->willReturnCallback(fn (string $path): string => $aliases[$path] ?? $path);
    \Drupal::getContainer()->set('path_alias.manager', $alias_manager);
    \Drupal::service('path.current')->setPath('/user/password');
  }

  /**
   * Tests the section flags on main menu items.
   */
  public function testPreprocessMenu(): void {
    $variables = [
      'menu_name' => 'main',
      'items' => [
        'section' => ['url' => Url::fromRoute('user.login')],
        'other' => ['url' => Url::fromRoute('user.register')],
        'front' => ['url' => Url::fromRoute('<front>')],
        'external' => ['url' => Url::fromUri('https://example.com/get-involved')],
      ],
    ];
    $this->hooks(MenuHooks::class)->preprocessMenu($variables);

    $this->assertTrue($variables['items']['section']['in_section']);
    $this->assertFalse($variables['items']['other']['in_section']);
    $this->assertArrayNotHasKey('in_section', $variables['items']['front']);
    $this->assertArrayNotHasKey('in_section', $variables['items']['external']);
    $this->assertContains('url.path', $variables['#cache']['contexts']);
  }

  /**
   * Tests that other menus are left alone.
   */
  public function testOtherMenu(): void {
    $variables = [
      'menu_name' => 'footer',
      'items' => ['section' => ['url' => Url::fromRoute('user.login')]],
    ];
    $this->hooks(MenuHooks::class)->preprocessMenu($variables);
    $this->assertArrayNotHasKey('in_section', $variables['items']['section']);
    $this->assertArrayNotHasKey('#cache', $variables);
  }

}
