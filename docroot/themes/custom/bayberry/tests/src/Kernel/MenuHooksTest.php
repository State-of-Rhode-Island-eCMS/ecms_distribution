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
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'path_alias',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The nodes need not exist: only their paths and aliases are read.
    $aliases = [
      '/node/1' => '/get-involved',
      '/node/2' => '/get-involved/share-an-idea',
      '/node/3' => '/news',
    ];
    $alias_manager = $this->createMock(AliasManagerInterface::class);
    $alias_manager->method('getAliasByPath')->willReturnCallback(fn (string $path): string => $aliases[$path] ?? $path);
    \Drupal::getContainer()->set('path_alias.manager', $alias_manager);
    // The current page is Share an idea, in the Get Involved section.
    \Drupal::service('path.current')->setPath('/node/2');
  }

  /**
   * Tests the section flags on main menu items.
   */
  public function testPreprocessMenu(): void {
    $variables = [
      'menu_name' => 'main',
      'items' => [
        'section' => ['url' => $this->page(1)],
        'other' => ['url' => $this->page(3)],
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
      'items' => ['section' => ['url' => $this->page(1)]],
    ];
    $this->hooks(MenuHooks::class)->preprocessMenu($variables);
    $this->assertArrayNotHasKey('in_section', $variables['items']['section']);
    $this->assertArrayNotHasKey('#cache', $variables);
  }

  /**
   * Gets the URL of a node.
   */
  protected function page(int $nid): Url {
    return Url::fromRoute('entity.node.canonical', ['node' => $nid]);
  }

}
