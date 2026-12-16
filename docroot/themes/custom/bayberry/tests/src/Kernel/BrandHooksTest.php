<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\BrandResolver;
use Drupal\bayberry\Hook\BrandHooks;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests loading and choosing the site's palette and brand.
 */
#[CoversClass(BrandHooks::class)]
#[Group('bayberry')]
class BrandHooksTest extends BayberryKernelTestBase {

  /**
   * The files a new site loads: the theme's install config.
   */
  private const DEFAULTS = [
    'src/css/palettes/evergreen.css',
    'dist/settings/font-display-system.css',
    'dist/settings/font-body-system.css',
    'dist/settings/font-script-allura.css',
    'dist/settings/heading-case-none.css',
  ];

  /**
   * The settings bayberry_governor_site applies.
   */
  private const GOVERNOR_SETTINGS = [
    'palette' => 'governor',
    'font_display' => 'barlow_semi_condensed',
    'font_body' => 'montserrat',
    'heading_case' => 'uppercase',
  ];

  /**
   * The files the Governor's settings load.
   */
  private const GOVERNOR = [
    'src/css/palettes/governor.css',
    'dist/settings/font-display-barlow_semi_condensed.css',
    'dist/settings/font-body-montserrat.css',
    'dist/settings/font-script-allura.css',
    'dist/settings/heading-case-uppercase.css',
  ];

  /**
   * Tests that the install config holds the theme's default brand.
   */
  public function testDefaults(): void {
    $settings = $this->config('bayberry.settings');
    foreach (BrandResolver::DEFAULTS as $key => $value) {
      $this->assertSame($value, $settings->get($key));
    }
  }

  /**
   * Tests which files the global library loads.
   */
  public function testGlobalLibrary(): void {
    $this->assertSame(self::DEFAULTS, $this->globalFiles());

    $this->settings(self::GOVERNOR_SETTINGS);
    $this->assertSame(self::GOVERNOR, $this->globalFiles());

    // The brand settings change on their own, on top of the palette.
    $this->settings(['font_display' => 'roboto_slab', 'font_body' => 'work_sans', 'heading_case' => 'none']);
    $this->assertSame([
      'src/css/palettes/governor.css',
      'dist/settings/font-display-roboto_slab.css',
      'dist/settings/font-body-work_sans.css',
      'dist/settings/font-script-allura.css',
      'dist/settings/heading-case-none.css',
    ], $this->globalFiles());

    // A font not approved for the role falls back to the default: Barlow Semi
    // Condensed ships only its extrabold weight, so it can't set body text.
    // Neither can a font the theme doesn't ship. The values match the
    // schema's pattern, so the resolver catches them.
    $this->settings(['font_display' => 'removed', 'font_body' => 'barlow_semi_condensed']);
    $files = $this->globalFiles();
    $this->assertSame('dist/settings/font-display-system.css', $files[1]);
    $this->assertSame('dist/settings/font-body-system.css', $files[2]);

    // A palette the theme doesn't ship falls back to the default.
    $this->settings(['palette' => 'removed']);
    $this->assertSame(self::DEFAULTS[0], $this->globalFiles()[0]);
  }

  /**
   * Tests that the form, library and preloads agree on a partial fallback.
   */
  public function testInvalidChoices(): void {
    $this->settings(['palette' => 'removed', 'font_body' => 'barlow_semi_condensed'] + self::GOVERNOR_SETTINGS);
    $hooks = $this->hooks(BrandHooks::class);
    $form = [];
    $hooks->formSystemThemeSettingsAlter($form, new FormState());
    $this->assertSame('evergreen', $form['bayberry_palette']['palette']['#default_value']);
    $this->assertSame('barlow_semi_condensed', $form['bayberry_brand']['font_display']['#default_value']);
    $this->assertSame('system', $form['bayberry_brand']['font_body']['#default_value']);
    $this->assertSame('uppercase', $form['bayberry_brand']['heading_case']['#default_value']);
    $this->assertSame([
      self::DEFAULTS[0],
      self::GOVERNOR[1],
      self::DEFAULTS[2],
      self::DEFAULTS[3],
      self::GOVERNOR[4],
    ], $this->globalFiles());

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $links = $attachments['#attached']['html_head_link'];
    $this->assertCount(1, $links);
    $this->assertStringEndsWith('/assets/fonts/barlow-semi-condensed-latin-800-normal.woff2', $links[0][0]['href']);
    // Rendering the fallback leaves the saved choice available for diagnosis.
    $this->assertSame('removed', $this->config('bayberry.settings')->get('palette'));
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

    $this->settings(self::GOVERNOR_SETTINGS);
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
   * Tests the Palette and Brand sections of the theme settings form.
   */
  public function testSettingsForm(): void {
    $this->settings(self::GOVERNOR_SETTINGS);

    $form = [];
    $this->hooks(BrandHooks::class)->formSystemThemeSettingsAlter($form, new FormState());
    $palette = $form['bayberry_palette']['palette'];
    $this->assertSame('governor', $palette['#default_value']);
    $this->assertSame('Evergreen', (string) $palette['#options']['evergreen']);
    $this->assertSame('Governor', (string) $palette['#options']['governor']);

    // Each font select lists only the fonts approved for its role.
    $brand = $form['bayberry_brand'];
    $this->assertSame(['system', 'barlow_semi_condensed', 'montserrat', 'roboto_slab', 'work_sans'], array_keys($brand['font_display']['#options']));
    $this->assertSame(['system', 'montserrat', 'roboto_slab', 'work_sans'], array_keys($brand['font_body']['#options']));
    $this->assertSame('barlow_semi_condensed', $brand['font_display']['#default_value']);
    $this->assertSame('montserrat', $brand['font_body']['#default_value']);
    $this->assertSame(['uppercase', 'none'], array_keys($brand['heading_case']['#options']));
    $this->assertSame('uppercase', $brand['heading_case']['#default_value']);

    $this->assertSame([BrandHooks::class . ':saveBrand'], $form['#submit']);
    // Core resolves the callback to the hook object from the container.
    $callable = $this->container->get('callable_resolver')->getCallableFromDefinition($form['#submit'][0]);
    $this->assertSame([$this->hooks(BrandHooks::class), 'saveBrand'], $callable);
  }

  /**
   * Tests that saving the form changes the files without a cache rebuild.
   */
  public function testSaveBrand(): void {
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));

    // Saving the setting alone leaves the cached definitions as they were,
    // which is why the form needs its own submit handler.
    $this->config('bayberry.settings')->set('palette', 'governor')->save();
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));
    $this->config('bayberry.settings')->set('palette', 'evergreen')->save();

    $form = [];
    $form_state = (new FormState())->setValues(self::GOVERNOR_SETTINGS);
    $this->hooks(BrandHooks::class)->saveBrand($form, $form_state);

    $this->assertSame('governor', $this->config('bayberry.settings')->get('palette'));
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
   * Gets the palette and brand files in the global library.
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
      if (str_starts_with($path, 'src/css/palettes/') || str_starts_with($path, 'dist/settings/')) {
        $files[] = $path;
      }
    }
    return $files;
  }

}
