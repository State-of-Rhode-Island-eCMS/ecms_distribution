<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\BrandHooks;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests loading and choosing the site's brand, fonts and heading case.
 */
#[CoversClass(BrandHooks::class)]
#[Group('bayberry')]
class BrandHooksTest extends BayberryKernelTestBase {

  /**
   * The files the Evergreen brand loads, with no setting changed.
   */
  private const EVERGREEN = [
    'src/css/brands/evergreen.css',
    'dist/settings/font-display-system.css',
    'dist/settings/font-body-system.css',
    'dist/settings/font-script-allura.css',
    'dist/settings/heading-case-none.css',
  ];

  /**
   * The files the Governor brand loads, with no setting changed.
   */
  private const GOVERNOR = [
    'src/css/brands/governor.css',
    'dist/settings/font-display-barlow_semi_condensed.css',
    'dist/settings/font-body-montserrat.css',
    'dist/settings/font-script-allura.css',
    'dist/settings/heading-case-uppercase.css',
  ];

  /**
   * Tests the brands and fonts the theme ships.
   */
  public function testRegistries(): void {
    $brands = BrandHooks::brands();
    $this->assertArrayHasKey('evergreen', $brands);
    $this->assertArrayHasKey('governor', $brands);
    $this->assertArrayHasKey(BrandHooks::DEFAULT_BRAND, $brands);

    $fonts = BrandHooks::fonts();
    foreach (['system', 'barlow_semi_condensed', 'montserrat', 'roboto_slab', 'work_sans', 'allura'] as $font) {
      $this->assertArrayHasKey($font, $fonts);
    }
  }

  /**
   * Tests which files the global library loads.
   */
  public function testGlobalLibrary(): void {
    // The theme's install config.
    $this->assertSame(self::EVERGREEN, $this->globalFiles());

    $this->settings(['brand' => 'governor']);
    $this->assertSame(self::GOVERNOR, $this->globalFiles());

    // The settings replace the brand's fonts and case, but not its script font.
    $this->settings(['font_display' => 'roboto_slab', 'font_body' => 'work_sans', 'heading_case' => 'none']);
    $this->assertSame([
      'src/css/brands/governor.css',
      'dist/settings/font-display-roboto_slab.css',
      'dist/settings/font-body-work_sans.css',
      'dist/settings/font-script-allura.css',
      'dist/settings/heading-case-none.css',
    ], $this->globalFiles());

    // A font not approved for the role falls back to the brand's: Barlow Semi
    // Condensed ships only its extrabold weight, so it can't set body text.
    // Neither can a font the theme doesn't ship. The values match the
    // schema's pattern, so only the hook catches them.
    $this->settings(['font_display' => 'removed', 'font_body' => 'barlow_semi_condensed', 'heading_case' => '']);
    $this->assertSame(self::GOVERNOR, $this->globalFiles());

    // A brand the theme doesn't ship falls back to the default.
    $this->settings(['brand' => 'removed', 'font_display' => '', 'font_body' => '']);
    $this->assertSame(self::EVERGREEN, $this->globalFiles());
  }

  /**
   * Tests that the alter leaves other libraries alone.
   */
  public function testOtherLibraries(): void {
    $libraries = ['global' => ['css' => ['theme' => []]]];
    $this->hooks(BrandHooks::class)->libraryInfoAlter($libraries, 'other_theme');
    $this->assertSame(['global' => ['css' => ['theme' => []]]], $libraries);

    $libraries = ['other' => []];
    $this->hooks(BrandHooks::class)->libraryInfoAlter($libraries, 'bayberry');
    $this->assertSame(['other' => []], $libraries);
  }

  /**
   * Tests the font preloads.
   */
  public function testPreloads(): void {
    // The system font is on the visitor's device: nothing to preload.
    $attachments = [];
    $this->hooks(BrandHooks::class)->pageAttachmentsAlter($attachments);
    $this->assertSame([], $attachments['#attached']['html_head_link'] ?? []);
    $this->assertContains('config:bayberry.settings', $attachments['#cache']['tags']);

    $this->settings(['brand' => 'governor']);
    $attachments = [];
    $this->hooks(BrandHooks::class)->pageAttachmentsAlter($attachments);
    $links = array_map(static fn (array $link): array => $link[0], $attachments['#attached']['html_head_link']);
    $this->assertCount(2, $links);
    $this->assertStringEndsWith('/assets/fonts/barlow-semi-condensed-latin-800-normal.woff2', $links[0]['href']);
    $this->assertStringEndsWith('/assets/fonts/montserrat-latin-wght-normal.woff2', $links[1]['href']);
    $this->assertSame(
      ['preload', 'font', 'font/woff2', 'anonymous'],
      [$links[0]['rel'], $links[0]['as'], $links[0]['type'], $links[0]['crossorigin']],
    );

    // One font for both roles is preloaded once.
    $this->settings(['font_display' => 'montserrat']);
    $attachments = [];
    $this->hooks(BrandHooks::class)->pageAttachmentsAlter($attachments);
    $this->assertCount(1, $attachments['#attached']['html_head_link']);
  }

  /**
   * Tests the Brand section of the theme settings form.
   */
  public function testSettingsForm(): void {
    $this->settings(['brand' => 'governor', 'font_body' => 'work_sans']);

    $form = [];
    $this->hooks(BrandHooks::class)->formSystemThemeSettingsAlter($form, new FormState());
    $section = $form['bayberry_brand'];
    $this->assertSame('governor', $section['brand']['#default_value']);
    $this->assertSame(['evergreen' => 'Evergreen', 'governor' => 'Governor'], $section['brand']['#options']);

    // Each font select lists only the fonts approved for its role.
    $this->assertSame(['', 'system', 'barlow_semi_condensed', 'montserrat', 'roboto_slab', 'work_sans'], array_keys($section['font_display']['#options']));
    $this->assertSame(['', 'system', 'montserrat', 'roboto_slab', 'work_sans'], array_keys($section['font_body']['#options']));
    $this->assertSame('', $section['font_display']['#default_value']);
    $this->assertSame('work_sans', $section['font_body']['#default_value']);
    $this->assertSame(['', 'uppercase', 'none'], array_keys($section['heading_case']['#options']));

    $this->assertSame([BrandHooks::class . ':saveBrand'], $form['#submit']);
    // Core resolves the callback to the hook object from the container.
    $callable = $this->container->get('callable_resolver')->getCallableFromDefinition($form['#submit'][0]);
    $this->assertSame([$this->hooks(BrandHooks::class), 'saveBrand'], $callable);
  }

  /**
   * Tests that saving the form changes the files without a cache rebuild.
   */
  public function testSaveBrand(): void {
    $this->assertSame(self::EVERGREEN, $this->globalFiles(TRUE));

    // Saving the setting alone leaves the cached definitions as they were,
    // which is why the form needs its own submit handler.
    $this->config('bayberry.settings')->set('brand', 'governor')->save();
    $this->assertSame(self::EVERGREEN, $this->globalFiles(TRUE));
    $this->config('bayberry.settings')->set('brand', 'evergreen')->save();

    $form = [];
    $form_state = (new FormState())->setValues([
      'brand' => 'governor',
      'font_display' => '',
      'font_body' => '',
      'heading_case' => '',
    ]);
    $this->hooks(BrandHooks::class)->saveBrand($form, $form_state);

    $this->assertSame('governor', $this->config('bayberry.settings')->get('brand'));
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
  }

  /**
   * Saves theme settings and clears the library definitions.
   *
   * @param array<string, string> $values
   *   The settings to change.
   */
  protected function settings(array $values): void {
    $config = $this->config('bayberry.settings');
    foreach ($values as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $this->container->get('library.discovery')->clear();
  }

  /**
   * Gets the brand and settings files in the global library.
   *
   * @param bool $new_request
   *   Whether to read the definitions as a new request would: from the
   *   persistent cache, not from what this request already holds in memory.
   *
   * @return string[]
   *   The files' paths, relative to the theme.
   */
  protected function globalFiles(bool $new_request = FALSE): array {
    if ($new_request) {
      $discovery = $this->container->get('library.discovery');
      // Writes what this request built to the persistent cache, as the end of
      // a request does, then forgets it.
      $discovery->destruct();
      $discovery->reset();
    }
    $library = $this->container->get('library.discovery')->getLibraryByName('bayberry', 'global');
    $theme_path = $this->container->get('extension.list.theme')->getPath('bayberry') . '/';
    $files = [];
    foreach ($library['css'] as $css) {
      $path = str_replace($theme_path, '', $css['data']);
      if (str_starts_with($path, 'src/css/brands/') || str_starts_with($path, 'dist/settings/')) {
        $files[] = $path;
      }
    }
    return $files;
  }

}
