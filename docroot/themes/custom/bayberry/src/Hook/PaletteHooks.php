<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Loads the site's palette, and lets an administrator choose it.
 *
 * A palette is a file in src/css/palettes/ that gives the color primitives
 * their values. The shared stylesheet maps every color role onto those
 * primitives, so a site has no colors until its palette loads. Each site loads
 * only its own palette, chosen by the bayberry.settings:palette setting.
 *
 * @see src/css/base/surfaces.css
 */
class PaletteHooks {

  use StringTranslationTrait;

  /**
   * The palette a site uses when its setting names none that exists.
   */
  public const DEFAULT_PALETTE = 'evergreen';

  /**
   * Where the palettes are, relative to the theme.
   */
  private const DIRECTORY = 'src/css/palettes';

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Adds the site's palette to the global library, after the shared
   * stylesheet. It is not a separate library attached per page because
   * Canvas previews load only the libraries listed in bayberry.info.yml.
   *
   * Library definitions are cached until the library_info tag is cleared.
   * Saving the theme settings form clears it. Changing the setting any other
   * way, such as with a recipe or a config import, needs a cache rebuild.
   *
   * @see \Drupal\canvas\Controller\ApiUiPreviewAssetsController
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'bayberry' || !isset($libraries['global'])) {
      return;
    }
    $libraries['global']['css']['theme'][self::DIRECTORY . '/' . $this->activePalette() . '.css'] = [];
  }

  /**
   * Implements hook_form_system_theme_settings_alter().
   */
  #[Hook('form_system_theme_settings_alter')]
  public function formSystemThemeSettingsAlter(array &$form, FormStateInterface $form_state): void {
    $options = [];
    foreach (self::palettes() as $name) {
      $options[$name] = ucfirst(str_replace('_', ' ', $name));
    }

    $form['bayberry_colors'] = [
      '#type' => 'details',
      '#title' => $this->t('Colors'),
      '#open' => TRUE,
      '#weight' => -10,
      'palette' => [
        '#type' => 'select',
        '#title' => $this->t('Palette'),
        '#options' => $options,
        '#default_value' => $this->activePalette(),
        '#required' => TRUE,
        '#description' => $this->t('The colors of every page, in light and dark mode. A developer adds new palettes to the theme.'),
      ],
    ];

    // A service:method callback, so core calls this object from the container
    // rather than a static method.
    $form['#submit'][] = self::class . ':savePalette';
  }

  /**
   * Form submission handler: saves the palette and makes it take effect.
   *
   * Saving bayberry.settings clears the render cache, but not the cached
   * library definitions that libraryInfoAlter() added the palette to, so this
   * clears them. It runs before the form's own handler, which core always
   * adds last, so it saves the palette first. Clearing the cache before the
   * new palette is stored could let another request cache the old one again.
   */
  public function savePalette(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory->getEditable('bayberry.settings');
    $palette = $form_state->getValue('palette');
    if ($config->get('palette') !== $palette) {
      $config->set('palette', $palette)->save();
      $this->cacheTagsInvalidator->invalidateTags(['library_info']);
    }
  }

  /**
   * The palette the site uses.
   */
  public function activePalette(): string {
    $palette = $this->configFactory->get('bayberry.settings')->get('palette');
    return in_array($palette, self::palettes(), TRUE) ? $palette : self::DEFAULT_PALETTE;
  }

  /**
   * The machine names of the palettes the theme ships.
   *
   * @return string[]
   *   The file names in src/css/palettes, without ".css".
   */
  public static function palettes(): array {
    $files = glob(dirname(__DIR__, 2) . '/' . self::DIRECTORY . '/*.css') ?: [];
    $names = array_map(static fn (string $file): string => basename($file, '.css'), $files);
    // Same pattern as the setting's schema, so a stray file can't become part
    // of a library path.
    return array_values(preg_grep('/^[a-z][a-z0-9_]*$/', $names));
  }

}
