<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\PaletteHooks;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests loading and choosing the site's palette.
 */
#[CoversClass(PaletteHooks::class)]
#[Group('bayberry')]
class PaletteHooksTest extends BayberryKernelTestBase {

  /**
   * Tests the palettes the theme ships.
   */
  public function testPalettes(): void {
    $palettes = PaletteHooks::palettes();
    $this->assertContains('evergreen', $palettes);
    $this->assertContains('governor', $palettes);
    $this->assertContains(PaletteHooks::DEFAULT_PALETTE, $palettes);
  }

  /**
   * Tests which palette the global library loads.
   */
  public function testGlobalLibrary(): void {
    // The theme's install config.
    $this->assertSame(['src/css/palettes/evergreen.css'], $this->globalPalettes());

    $this->config('bayberry.settings')->set('palette', 'governor')->save();
    $this->container->get('library.discovery')->clear();
    $this->assertSame(['src/css/palettes/governor.css'], $this->globalPalettes());

    // A palette the theme doesn't ship falls back to the default. The value
    // matches the schema's pattern, so only the hook catches it.
    $this->config('bayberry.settings')->set('palette', 'removed')->save();
    $this->container->get('library.discovery')->clear();
    $this->assertSame(['src/css/palettes/' . PaletteHooks::DEFAULT_PALETTE . '.css'], $this->globalPalettes());
  }

  /**
   * Tests that the alter leaves other libraries alone.
   */
  public function testOtherLibraries(): void {
    $libraries = ['global' => ['css' => ['theme' => []]]];
    $this->hooks(PaletteHooks::class)->libraryInfoAlter($libraries, 'other_theme');
    $this->assertSame(['global' => ['css' => ['theme' => []]]], $libraries);

    $libraries = ['other' => []];
    $this->hooks(PaletteHooks::class)->libraryInfoAlter($libraries, 'bayberry');
    $this->assertSame(['other' => []], $libraries);
  }

  /**
   * Tests the Colors section of the theme settings form.
   */
  public function testSettingsForm(): void {
    $this->config('bayberry.settings')->set('palette', 'governor')->save();

    $form = [];
    $this->hooks(PaletteHooks::class)->formSystemThemeSettingsAlter($form, new FormState());
    $select = $form['bayberry_colors']['palette'];
    $this->assertSame('governor', $select['#default_value']);
    $this->assertSame('Evergreen', (string) $select['#options']['evergreen']);
    $this->assertSame('Governor', (string) $select['#options']['governor']);
    $this->assertSame([PaletteHooks::class . ':savePalette'], $form['#submit']);

    // Core resolves the callback to the hook object from the container.
    $callable = $this->container->get('callable_resolver')->getCallableFromDefinition($form['#submit'][0]);
    $this->assertSame([$this->hooks(PaletteHooks::class), 'savePalette'], $callable);
  }

  /**
   * Tests that saving the form changes the palette without a cache rebuild.
   */
  public function testSavePalette(): void {
    $this->assertSame(['src/css/palettes/evergreen.css'], $this->globalPalettes(TRUE));

    // Saving the setting alone leaves the cached definitions as they were,
    // which is why the form needs its own submit handler.
    $this->config('bayberry.settings')->set('palette', 'governor')->save();
    $this->assertSame(['src/css/palettes/evergreen.css'], $this->globalPalettes(TRUE));
    $this->config('bayberry.settings')->set('palette', 'evergreen')->save();

    $form = [];
    $form_state = (new FormState())->setValue('palette', 'governor');
    $this->hooks(PaletteHooks::class)->savePalette($form, $form_state);

    $this->assertSame('governor', $this->config('bayberry.settings')->get('palette'));
    $this->assertSame(['src/css/palettes/governor.css'], $this->globalPalettes(TRUE));
  }

  /**
   * Gets the palette files in the global library.
   *
   * @param bool $new_request
   *   Whether to read the definitions as a new request would: from the
   *   persistent cache, not from what this request already holds in memory.
   *
   * @return string[]
   *   The palette files' paths, relative to the theme.
   */
  protected function globalPalettes(bool $new_request = FALSE): array {
    if ($new_request) {
      $discovery = $this->container->get('library.discovery');
      // Writes what this request built to the persistent cache, as the end of
      // a request does, then forgets it.
      $discovery->destruct();
      $discovery->reset();
    }
    $library = $this->container->get('library.discovery')->getLibraryByName('bayberry', 'global');
    $theme_path = $this->container->get('extension.list.theme')->getPath('bayberry') . '/';
    $palettes = [];
    foreach ($library['css'] as $css) {
      $path = str_replace($theme_path, '', $css['data']);
      if (str_starts_with($path, 'src/css/palettes/')) {
        $palettes[] = $path;
      }
    }
    return $palettes;
  }

}
