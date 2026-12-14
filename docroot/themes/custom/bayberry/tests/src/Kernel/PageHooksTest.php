<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\PageHooks;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Path\PathMatcherInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the front page's browser tab title.
 */
#[CoversClass(PageHooks::class)]
#[Group('bayberry')]
class PageHooksTest extends BayberryKernelTestBase {

  /**
   * Tests that the front page's title is the site name alone.
   */
  public function testPreprocessHtml(): void {
    $this->config('system.site')->set('name', 'Governor Helena Foulkes')->save();
    $head_title = ['title' => 'Home', 'name' => 'Governor Helena Foulkes'];

    $this->setFrontPage(TRUE);
    $variables = ['head_title' => $head_title];
    $this->hooks(PageHooks::class)->preprocessHtml($variables);
    $this->assertSame(['name' => 'Governor Helena Foulkes'], $variables['head_title']);
  }

  /**
   * Tests that other pages keep their title.
   */
  public function testOtherPage(): void {
    $this->setFrontPage(FALSE);
    $variables = ['head_title' => ['title' => 'News', 'name' => 'Site']];
    $this->hooks(PageHooks::class)->preprocessHtml($variables);
    $this->assertSame(['title' => 'News', 'name' => 'Site'], $variables['head_title']);
  }

  /**
   * Tests that every page gets the Official Bar, with the settings menu.
   */
  public function testOfficialBar(): void {
    $this->setFrontPage(FALSE);
    $variables = ['head_title' => [], 'page_top' => []];
    $this->hooks(PageHooks::class)->preprocessHtml($variables);
    $this->assertSame('bayberry:official-bar', $variables['page_top']['bayberry_official_bar']['#component']);

    $html = (string) $this->container->get('renderer')->renderInIsolation($variables['page_top']);
    $this->assertStringContainsString('data-surface="official"', $html);
    $this->assertStringContainsString('Official State of Rhode Island website', $html);
    $this->assertStringContainsString('data-slot="user-settings"', $html);
    foreach (['fontSizeModifier', 'lineHeightModifier', 'wordSpaceModifier'] as $setting) {
      $this->assertStringContainsString('data-setting="' . $setting . '"', $html);
    }
    $this->assertStringNotContainsString('language-select', $html);
  }

  /**
   * Tests that the Official Bar holds the language select with GTranslate.
   */
  public function testOfficialBarLanguageSelect(): void {
    $this->enableModules(['block', 'gtranslate']);
    // The module's default settings, less language_weights, which its schema
    // does not describe.
    $path = $this->container->get('extension.list.module')->getPath('gtranslate');
    $settings = Yaml::decode(file_get_contents($path . '/config/install/gtranslate.settings.yml'));
    unset($settings['language_weights']);
    $settings['languages'] = ['en' => 'en', 'es' => 'es'];
    $this->config('gtranslate.settings')->setData($settings)->save();
    $this->setFrontPage(FALSE);
    $variables = ['head_title' => [], 'page_top' => []];
    $this->hooks(PageHooks::class)->preprocessHtml($variables);

    $html = (string) $this->container->get('renderer')->renderInIsolation($variables['page_top']);
    $this->assertStringContainsString('data-slot="language-select"', $html);
    $this->assertStringContainsString('Select Language', $html);
    $this->assertStringContainsString('<option value="es"', $html);
    $this->assertLessThan(strpos($html, 'data-slot="user-settings"'), strpos($html, 'data-slot="language-select"'));
  }

  /**
   * Sets whether the current page is the front page.
   */
  protected function setFrontPage(bool $front): void {
    $matcher = $this->createMock(PathMatcherInterface::class);
    $matcher->method('isFrontPage')->willReturn($front);
    \Drupal::getContainer()->set('path.matcher', $matcher);
  }

}
