<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\BrandResolver;
use Drupal\bayberry\Hook\BrandHooks;
use Drupal\Core\Asset\AttachedAssets;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\Core\Config\ConfigImporterException;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Form\FormState;
use Drupal\ecms_brand\Hook\BrandStatusHooks;
use Drupal\system\Form\ThemeSettingsForm;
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
    'src/css/card-styles/accent.css',
    'src/css/icon-styles/disc.css',
    'dist/settings/footer-edge-none.css',
  ];

  /**
   * The Governor's first palette and type, with every other choice not default.
   */
  private const GOVERNOR_SETTINGS = [
    'palette' => 'governor',
    'font_display' => 'barlow_semi_condensed',
    'font_body' => 'montserrat',
    'heading_case' => 'uppercase',
    'card_style' => 'outline',
    'icon_style' => 'plain',
    'footer_edge' => 'wave',
  ];

  /**
   * The files those settings load.
   */
  private const GOVERNOR = [
    'src/css/palettes/governor.css',
    'dist/settings/font-display-barlow_semi_condensed.css',
    'dist/settings/font-body-montserrat.css',
    'dist/settings/font-script-allura.css',
    'dist/settings/heading-case-uppercase.css',
    'src/css/card-styles/outline.css',
    'src/css/icon-styles/plain.css',
    'dist/settings/footer-edge-wave.css',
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
      'src/css/card-styles/outline.css',
      'src/css/icon-styles/plain.css',
      'dist/settings/footer-edge-wave.css',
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
    $this->settings(['palette' => 'removed', 'font_body' => 'barlow_semi_condensed', 'card_style' => 'removed'] + self::GOVERNOR_SETTINGS);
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
      self::DEFAULTS[5],
      self::GOVERNOR[6],
      self::GOVERNOR[7],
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
    $this->assertSame(['accent', 'outline'], array_keys($brand['card_style']['#options']));
    $this->assertSame('outline', $brand['card_style']['#default_value']);
    $this->assertSame(['disc', 'plain'], array_keys($brand['icon_style']['#options']));
    $this->assertSame('plain', $brand['icon_style']['#default_value']);
    $this->assertSame(['none', 'wave'], array_keys($brand['footer_edge']['#options']));
    $this->assertSame('wave', $brand['footer_edge']['#default_value']);

    // Core saves these fields along with the other theme settings.
    $this->assertArrayNotHasKey('#submit', $form);
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
    $form_state = (new FormState())->setValues(['config_key' => 'bayberry.settings'] + BrandResolver::DEFAULTS);
    ThemeSettingsForm::create($this->container)->submitForm($form, $form_state);
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));
  }

  /**
   * Tests each choice with both in-memory and persistent libraries populated.
   */
  public function testDirectSave(): void {
    $expected = self::DEFAULTS;
    foreach (self::GOVERNOR_SETTINGS as $key => $value) {
      $this->assertSame($expected, $this->globalFiles(TRUE));
      $this->config('bayberry.settings')->set($key, $value)->save();
      $index = match ($key) {
        'palette' => 0,
        'font_display' => 1,
        'font_body' => 2,
        'heading_case' => 4,
        'card_style' => 5,
        'icon_style' => 6,
        'footer_edge' => 7,
      };
      $expected[$index] = self::GOVERNOR[$index];
      $this->assertSame($expected, $this->globalFiles());
      $this->assertSame($expected, $this->globalFiles(TRUE));
    }

    $this->config('bayberry.settings')->delete();
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));
  }

  /**
   * Tests the recipe action and the cached CSS assets built from the library.
   */
  public function testRecipeAction(): void {
    $assets = (new AttachedAssets())->setLibraries(['bayberry/global']);
    $resolver = $this->container->get('asset.resolver');
    $theme = $this->container->get('extension.list.theme')->getPath('bayberry');
    $before = array_column($resolver->getCssAssets($assets, FALSE), 'data');
    $this->assertContains($theme . '/src/css/palettes/evergreen.css', $before);
    $aggregates = array_column($resolver->getCssAssets($assets, TRUE), 'data');
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));

    $this->container->get('plugin.manager.config_action')->applyAction('setBayberryBrand', 'bayberry.settings', self::GOVERNOR_SETTINGS);
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
    $after = array_column($resolver->getCssAssets($assets, FALSE), 'data');
    $this->assertContains($theme . '/src/css/palettes/governor.css', $after);
    $this->assertNotContains($theme . '/src/css/palettes/evergreen.css', $after);
    $this->assertNotSame($aggregates, array_column($resolver->getCssAssets($assets, TRUE), 'data'));
  }

  /**
   * Tests importing a change after the previous brand has been cached.
   */
  public function testConfigImport(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $sync->write('bayberry.settings', self::GOVERNOR_SETTINGS + $sync->read('bayberry.settings'));
    $this->assertSame(self::DEFAULTS, $this->globalFiles(TRUE));
    $this->configImporter()->import();
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
  }

  /**
   * Rejects all invalid fields together without writing or clearing caches.
   */
  public function testValidatedRecipeUpdates(): void {
    $this->settings(self::GOVERNOR_SETTINGS);
    $this->config('bayberry.settings')->set('logo.path', 'public://agency.svg')->save();
    $actions = $this->container->get('plugin.manager.config_action');
    $before = $this->config('bayberry.settings')->getRawData();
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
    $cache = $this->container->get('cache.default');
    $cache->set('brand_test', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['library_info']);
    foreach ([
      ['palette' => 'evergreen', 'font_body' => 'barlow_semi_condensed', 'font_display' => 'allura'],
      ['logo' => ['use_default' => FALSE]],
      ['palete' => 'evergreen'],
      ['heading_case' => 'lowercase'],
      ['card_style' => 'shadow', 'icon_style' => 'glow', 'footer_edge' => 'zigzag'],
    ] as $changes) {
      try {
        $actions->applyAction('setBayberryBrand', 'bayberry.settings', $changes);
        $this->fail('Invalid changes should fail.');
      }
      catch (ConfigActionException $e) {
        foreach (array_keys($changes) as $key) {
          if ($key !== 'palette') {
            $this->assertStringContainsString($key, $e->getMessage());
          }
        }
      }
      $this->assertSame($before, $this->config('bayberry.settings')->getRawData());
      $this->assertNotFalse($cache->get('brand_test'));
      $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
    }
    $actions->applyAction('setBayberryBrand', 'bayberry.settings', ['font_body' => 'work_sans']);
    $before['font_body'] = 'work_sans';
    $this->assertSame($before, $this->config('bayberry.settings')->getRawData());
    $this->assertFalse($cache->get('brand_test'));
  }

  /**
   * A bad staged brand stops the whole import, even under another theme.
   */
  public function testRejectInvalidImport(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $this->settings(self::GOVERNOR_SETTINGS);
    $this->container->get('theme_installer')->install(['stark']);
    $this->container->get('theme.manager')->setActiveTheme($this->container->get('theme.initialization')->getActiveThemeByName('stark'));
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $site = $sync->read('system.site');
    $sync->write('system.site', ['name' => 'Staged name'] + $site);
    $brand = $sync->read('bayberry.settings');
    $candidate = ['palette' => 'governer', 'font_body' => 'barlow_semi_condensed'] + $brand;
    unset($candidate['heading_case']);
    $sync->write('bayberry.settings', $candidate);
    try {
      $this->configImporter()->import();
      $this->fail('Invalid staged choices should prevent the import.');
    }
    catch (ConfigImporterException $e) {
      foreach (['governer', 'font_body', 'heading_case'] as $problem) {
        $this->assertStringContainsString($problem, $e->getMessage());
      }
    }
    $this->assertSame($brand, $this->config('bayberry.settings')->getRawData());
    $this->assertSame($site, $this->config('system.site')->getRawData());
  }

  /**
   * An import cannot leave the installed theme without its settings.
   */
  public function testRejectSettingsDeletion(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $sync->delete('bayberry.settings');
    $this->expectException(ConfigImporterException::class);
    $this->expectExceptionMessage('Cannot delete bayberry.settings');
    $this->configImporter()->import();
  }

  /**
   * An import can install Bayberry when ecms_brand is already enabled.
   */
  public function testImportInstallsTheme(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $this->settings(self::GOVERNOR_SETTINGS);
    $themes = $this->container->get('theme_installer');
    $themes->install(['stark']);
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $this->config('system.theme')->set('default', 'stark')->save();
    $themes->uninstall(['bayberry']);
    $this->configImporter()->import();
    $this->assertTrue(\Drupal::service('theme_handler')->themeExists('bayberry'));
    $this->assertSame('governor', $this->config('bayberry.settings')->get('palette'));
  }

  /**
   * A previously removed palette does not hold up unrelated changes.
   */
  public function testUnrelatedImport(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $this->settings(['palette' => 'removed']);
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $sync->write('system.site', ['name' => 'New site name'] + $sync->read('system.site'));
    $this->configImporter()->import();
    $this->assertSame('New site name', $this->config('system.site')->get('name'));
    $this->assertSame('removed', $this->config('bayberry.settings')->get('palette'));
  }

  /**
   * Low-level writes remain visible and can be repaired in one valid update.
   */
  public function testReportAndRepair(): void {
    $this->settings(['palette' => 'removed', 'font_display' => 'allura']);
    $status = $this->hooks(BrandStatusHooks::class);
    $warning = $status->runtime()['ecms_brand'];
    $this->assertSame(RequirementSeverity::Warning, $warning['severity']);
    $this->assertCount(2, $warning['description']['#items']);
    $this->assertStringContainsString('evergreen', (string) $warning['description']['#items'][0]);
    $this->assertSame(self::DEFAULTS, $this->globalFiles());
    $form = [];
    $state = new FormState();
    $this->hooks(BrandHooks::class)->formSystemThemeSettingsAlter($form, $state);
    $this->assertCount(2, $form['bayberry_warnings']['#items']);
    $validate = $this->container->get('callable_resolver')->getCallableFromDefinition($form['#validate'][0]);
    $state->setValues(['palette' => 'removed', 'font_body' => 'barlow_semi_condensed'] + self::GOVERNOR_SETTINGS);
    $validate($form, $state);
    $this->assertSame(['palette', 'font_body'], array_keys($state->getErrors()));
    $state->clearErrors();
    $state->setValues(self::GOVERNOR_SETTINGS);
    $validate($form, $state);
    $this->assertSame([], $state->getErrors());
    $this->assertSame('removed', $this->config('bayberry.settings')->get('palette'));
    $this->container->get('plugin.manager.config_action')->applyAction('setBayberryBrand', 'bayberry.settings', self::GOVERNOR_SETTINGS);
    $this->assertSame(RequirementSeverity::OK, $status->runtime()['ecms_brand']['severity']);
    $this->assertSame(self::GOVERNOR, $this->globalFiles(TRUE));
  }

  /**
   * Tests that unrelated changes leave the library_info tag alone.
   */
  public function testUnrelatedChanges(): void {
    $cache = $this->container->get('cache.default');
    $cache->set('brand_test', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['library_info']);
    $this->config('bayberry.settings')->save();
    $this->config('bayberry.settings')->set('logo.use_default', FALSE)->save();
    $this->config('system.site')->set('name', 'Test site')->save();
    $this->assertNotFalse($cache->get('brand_test'));

    $this->config('bayberry.settings')->set('palette', 'governor')->save();
    $this->assertFalse($cache->get('brand_test'));
  }

  /**
   * Saves theme settings through the config API.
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
  }

  /**
   * Gets the palette, card, icon and settings files in the global library.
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
      if (preg_match('#^(src/css/(palettes|card-styles|icon-styles)|dist/settings)/#', $path)) {
        $files[] = $path;
      }
    }
    return $files;
  }

}
