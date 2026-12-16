<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\LogoHooks;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the logo in the Governor template's two Site branding blocks.
 */
#[CoversClass(LogoHooks::class)]
#[Group('bayberry')]
class LogoHooksTest extends BayberryKernelTestBase {

  /**
   * The page template that places the blocks.
   */
  private const TEMPLATE = '/recipes/bayberry_governor_page_template/config/canvas.page_variant.governor.yml';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The global theme settings, where "Use the logo supplied by the theme"
    // starts out on.
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $this->config('system.site')
      ->set('name', 'Governor Helena Foulkes')
      ->set('slogan', 'State of Rhode Island')
      ->save();
    $theme = $this->container->get('theme.initialization')->getActiveThemeByName('bayberry');
    $this->container->get('theme.manager')->setActiveTheme($theme);
  }

  /**
   * Tests that the theme's own logo is inlined in both placements.
   */
  public function testDefaultLogo(): void {
    $this->assertDefaultLogo();
  }

  /**
   * Tests that a custom logo loads as an image, and that the default returns.
   *
   * The blocks are render cached throughout, so this also tests that changing
   * the theme settings replaces what was cached.
   */
  public function testCustomLogo(): void {
    $this->assertDefaultLogo();

    // Named like the theme's own logo, and unsafe to inline.
    $uri = 'public://logo.svg';
    file_put_contents($uri, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 50"><script>alert("custom")</script><path d="M0 0h400v50z"/></svg>');
    $this->logo(['use_default' => FALSE, 'path' => $uri]);
    $url = $this->container->get('file_url_generator')->generateString($uri);

    foreach (['header', 'footer'] as $placement) {
      $block = $this->block($placement);
      $images = $block->filter('img');
      $this->assertCount(1, $images);
      $this->assertSame($url, $images->attr('src'));
      $this->assertSame('', $images->attr('alt'));
      $this->assertCount(0, $block->filter('svg, script'));
    }
    $this->assertHomeLink();

    $this->logo(['use_default' => TRUE, 'path' => '']);
    $this->assertDefaultLogo();
  }

  /**
   * Tests that the logo's URL can't add markup.
   */
  public function testUrlIsEscaped(): void {
    $url = 'https://example.com/logo.svg?a="><script>alert(1)</script>';
    $this->logo(['use_default' => FALSE, 'path' => $url]);
    $block = $this->block('header');
    $this->assertCount(0, $block->filter('script'));
    $this->assertStringStartsWith('https://example.com/logo.svg', $block->filter('img')->attr('src'));
  }

  /**
   * Tests a logo the block hides, and a site with no logo.
   *
   * @param array $logo
   *   The theme's logo settings.
   * @param array $settings
   *   Block settings to change.
   */
  #[DataProvider('noLogoProvider')]
  public function testNoLogo(array $logo, array $settings): void {
    $this->logo($logo);

    // The header keeps its name and slogan.
    $header = $this->block('header', $settings);
    $this->assertCount(0, $header->filter('img, svg, [data-slot="logo"]'));
    $this->assertHomeLink($settings);

    // The footer has only a logo, so nothing is left: no link, and no empty
    // element for the column to space.
    $this->assertSame('', $this->html('footer', $settings));

    // A slogan shows without a name or a logo.
    $slogan = $this->block('footer', $settings + ['use_site_slogan' => TRUE]);
    $this->assertSame('State of Rhode Island', trim($slogan->text()));
    $this->assertCount(0, $slogan->filter('a, img, svg'));
  }

  /**
   * Provides the ways to have no logo.
   */
  public static function noLogoProvider(): array {
    return [
      'default logo, hidden by the block' => [['use_default' => TRUE], ['use_site_logo' => FALSE]],
      'custom logo, hidden by the block' => [
        ['use_default' => FALSE, 'path' => 'public://logo.svg'],
        ['use_site_logo' => FALSE],
      ],
      'no custom logo chosen' => [['use_default' => FALSE, 'path' => ''], []],
    ];
  }

  /**
   * Asserts that both placements inline the theme's own logo.
   */
  private function assertDefaultLogo(): void {
    foreach (['header', 'footer'] as $placement) {
      $block = $this->block($placement);
      $this->assertCount(1, $block->filter('[data-slot="logo"] > svg[aria-hidden="true"]'));
      $this->assertStringContainsString('var(--color-accent', $block->html());
      $this->assertCount(0, $block->filter('img'));
    }
    $this->assertCount(0, $this->block('footer')->filter('a'));
    $this->assertHomeLink();
  }

  /**
   * Asserts that the header links home, named by its text alone.
   */
  private function assertHomeLink(array $settings = []): void {
    $link = $this->block('header', $settings)->filter('a');
    $this->assertCount(1, $link);
    $this->assertSame('/', $link->attr('href'));
    $this->assertSame('home', $link->attr('rel'));
    $this->assertNull($link->attr('aria-label'));
    // Less the logo, which is hidden from screen readers, as tested above.
    $this->assertSame('Governor Helena Foulkes State of Rhode Island', $link->filter('[data-slot="text"]')->text());
    $this->assertCount(0, $link->filter('img:not([alt=""]), svg:not([aria-hidden="true"])'));
  }

  /**
   * Saves the theme's logo settings, as the theme settings form does.
   */
  private function logo(array $logo): void {
    $this->config('bayberry.settings')->set('logo', $logo)->save();
  }

  /**
   * Renders a placement, for querying.
   */
  private function block(string $placement, array $settings = []): Crawler {
    return new Crawler($this->html($placement, $settings));
  }

  /**
   * Renders a placement with the template's settings, as Canvas does.
   *
   * @see \Drupal\canvas\Plugin\Canvas\ComponentSource\BlockComponent::renderComponent()
   */
  private function html(string $placement, array $settings = []): string {
    $path = $this->container->get('extension.list.theme')->getPath('bayberry');
    $template = Yaml::decode(file_get_contents($this->root . '/' . $path . self::TEMPLATE));
    $slot = ['header' => 'branding', 'footer' => 'column_1'][$placement];
    $placed = array_filter($template['component_tree'], static fn (array $item): bool => $item['component_id'] === 'block.system_branding_block' && $item['slot'] === $slot);
    $this->assertCount(1, $placed);
    $settings += reset($placed)['inputs'];

    $block = $this->container->get('plugin.manager.block')->createInstance('system_branding_block', $settings);
    $build = [
      '#theme' => 'block',
      '#configuration' => $block->getConfiguration(),
      '#plugin_id' => $block->getPluginId(),
      '#base_plugin_id' => $block->getBaseId(),
      '#derivative_plugin_id' => $block->getDerivativeId(),
      '#cache' => [
        'keys' => ['logo_test', $placement, md5(serialize($settings))],
        'tags' => $block->getCacheTags(),
      ],
      'content' => $block->build(),
    ];
    return trim((string) $this->container->get('renderer')->renderInIsolation($build));
  }

}
