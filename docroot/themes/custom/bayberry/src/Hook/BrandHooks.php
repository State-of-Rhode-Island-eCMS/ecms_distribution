<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Loads the site's palette and brand, and offers them as theme settings.
 *
 * The palette is the starting place: a file in src/css/palettes/ that gives
 * the color primitives their values. The shared stylesheet maps every color
 * role onto them, so a site has no colors until its palette loads.
 *
 * The brand is the site's own choices on top of the palette: today its
 * heading font and body font, from the approved list in bayberry.fonts.yml,
 * and its heading case. Each choice is a small generated file in
 * dist/settings/ (see scripts/brand-to-css.mjs).
 *
 * Each site loads only its own palette and choices.
 *
 * @see src/css/base/surfaces.css
 */
class BrandHooks {

  use StringTranslationTrait;

  /**
   * The palette a site uses when its setting names none that exists.
   */
  public const DEFAULT_PALETTE = 'evergreen';

  /**
   * The theme's default brand: what a setting falls back to when invalid.
   *
   * The same values as config/install/bayberry.settings.yml.
   */
  public const DEFAULTS = [
    'font_display' => 'system',
    'font_body' => 'system',
    'heading_case' => 'none',
  ];

  /**
   * The script font, used only by the Signature. Not a site choice.
   */
  public const SCRIPT_FONT = 'allura';

  /**
   * The font roles a site chooses, by setting.
   */
  public const ROLES = [
    'display' => 'font_display',
    'body' => 'font_body',
  ];

  /**
   * The heading cases. Matches HEADING_CASES in scripts/brand-to-css.mjs.
   */
  public const HEADING_CASES = ['uppercase', 'none'];

  /**
   * Machine names of palettes and fonts: the settings' schema pattern.
   */
  private const MACHINE_NAME = '/^[a-z][a-z0-9_]*$/';

  /**
   * Where the palettes are, relative to the theme.
   */
  private const PALETTES = 'src/css/palettes';

  /**
   * The parsed bayberry.fonts.yml.
   *
   * @var array<string, array>|null
   */
  private static ?array $fonts = NULL;

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected readonly FileUrlGeneratorInterface $fileUrlGenerator,
    protected readonly ThemeExtensionList $themeList,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Adds the site's palette and its brand's files to the global library,
   * after the shared stylesheet. They are not a separate library attached per
   * page because Canvas previews load only the libraries listed in
   * bayberry.info.yml.
   *
   * Library definitions are cached until the library_info tag is cleared.
   * Saving the theme settings form clears it. Changing a setting any other
   * way, such as with a recipe or a config import, needs a cache rebuild.
   *
   * @see \Drupal\canvas\Controller\ApiUiPreviewAssetsController
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'bayberry' || !isset($libraries['global'])) {
      return;
    }
    foreach ($this->files() as $file) {
      $libraries['global']['css']['theme'][$file] = [];
    }
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Preloads the first file of the display and body fonts, which every page
   * uses. The rest load when their text appears.
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    $fonts = self::fonts();
    $preloads = [];
    foreach (array_keys(self::ROLES) as $role) {
      $file = $fonts[$this->activeFont($role)]['faces'][0]['file'] ?? NULL;
      if ($file) {
        $preloads[$file] = $file;
      }
    }
    $path = $this->themeList->getPath('bayberry');
    foreach ($preloads as $file) {
      $attachments['#attached']['html_head_link'][] = [
        [
          'rel' => 'preload',
          'as' => 'font',
          'type' => 'font/woff2',
          'crossorigin' => 'anonymous',
          'href' => $this->fileUrlGenerator->generateString("$path/assets/fonts/$file"),
        ],
      ];
    }
    CacheableMetadata::createFromRenderArray($attachments)
      ->addCacheableDependency($this->configFactory->get('bayberry.settings'))
      ->applyTo($attachments);
  }

  /**
   * Implements hook_form_system_theme_settings_alter().
   */
  #[Hook('form_system_theme_settings_alter')]
  public function formSystemThemeSettingsAlter(array &$form, FormStateInterface $form_state): void {
    $palettes = [];
    foreach (self::palettes() as $name) {
      $palettes[$name] = ucfirst(str_replace('_', ' ', $name));
    }

    $form['bayberry_palette'] = [
      '#type' => 'details',
      '#title' => $this->t('Palette'),
      '#open' => TRUE,
      '#weight' => -11,
      'palette' => [
        '#type' => 'select',
        '#title' => $this->t('Palette'),
        '#options' => $palettes,
        '#default_value' => $this->activePalette(),
        '#required' => TRUE,
        '#description' => $this->t('The colors the site starts from, in light and dark mode. A developer adds new palettes to the theme.'),
      ],
    ];

    $form['bayberry_brand'] = [
      '#type' => 'details',
      '#title' => $this->t('Brand'),
      '#description' => $this->t("The site's own choices on top of its palette."),
      '#open' => TRUE,
      '#weight' => -10,
    ];
    $titles = [
      'display' => $this->t('Heading font'),
      'body' => $this->t('Body font'),
    ];
    $descriptions = [
      'display' => $this->t('Headings, titles, labels and the site name. Only approved fonts are listed.'),
      'body' => $this->t('All other text. Only approved fonts are listed.'),
    ];
    foreach (self::ROLES as $role => $key) {
      $options = [];
      foreach (self::fonts() as $name => $font) {
        if (in_array($role, $font['roles'], TRUE)) {
          $options[$name] = $font['label'];
        }
      }
      $form['bayberry_brand'][$key] = [
        '#type' => 'select',
        '#title' => $titles[$role],
        '#options' => $options,
        '#default_value' => $this->activeFont($role),
        '#required' => TRUE,
        '#description' => $descriptions[$role],
      ];
    }
    $form['bayberry_brand']['heading_case'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading case'),
      '#options' => [
        'uppercase' => $this->t('Uppercase'),
        'none' => $this->t('As written'),
      ],
      '#default_value' => $this->activeHeadingCase(),
      '#required' => TRUE,
      '#description' => $this->t('How the largest headings and the site name are shown.'),
    ];

    // A service:method callback, so core calls this object from the container
    // rather than a static method.
    $form['#submit'][] = self::class . ':saveBrand';
  }

  /**
   * Form submission handler: saves the palette and brand, and applies them.
   *
   * Saving bayberry.settings clears the render cache, but not the cached
   * library definitions that libraryInfoAlter() added the files to, so this
   * clears them. It runs before the form's own handler, which core always
   * adds last, so it saves the settings first. Clearing the cache before the
   * new settings are stored could let another request cache the old ones.
   */
  public function saveBrand(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory->getEditable('bayberry.settings');
    $changed = FALSE;
    foreach (['palette', ...array_keys(self::DEFAULTS)] as $key) {
      $value = (string) $form_state->getValue($key);
      if ($config->get($key) !== $value) {
        $config->set($key, $value);
        $changed = TRUE;
      }
    }
    if ($changed) {
      $config->save();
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
   * The font the site uses for a role: display, body or script.
   *
   * The setting, if it names a font approved for the role. Otherwise the
   * theme's default.
   */
  public function activeFont(string $role): string {
    if (!isset(self::ROLES[$role])) {
      return self::SCRIPT_FONT;
    }
    $key = self::ROLES[$role];
    $chosen = $this->configFactory->get('bayberry.settings')->get($key);
    return is_string($chosen) && in_array($role, self::fonts()[$chosen]['roles'] ?? [], TRUE)
      ? $chosen
      : self::DEFAULTS[$key];
  }

  /**
   * The heading case the site uses: uppercase or none.
   */
  public function activeHeadingCase(): string {
    $chosen = $this->configFactory->get('bayberry.settings')->get('heading_case');
    return in_array($chosen, self::HEADING_CASES, TRUE) ? $chosen : self::DEFAULTS['heading_case'];
  }

  /**
   * The files the global library adds for this site, relative to the theme.
   *
   * @return string[]
   *   The palette, then the font and heading case files.
   */
  public function files(): array {
    $files = [self::PALETTES . '/' . $this->activePalette() . '.css'];
    foreach (['display', 'body', 'script'] as $role) {
      $files[] = "dist/settings/font-$role-" . $this->activeFont($role) . '.css';
    }
    $files[] = 'dist/settings/heading-case-' . $this->activeHeadingCase() . '.css';
    return $files;
  }

  /**
   * The machine names of the palettes the theme ships.
   *
   * @return string[]
   *   The file names in src/css/palettes, without ".css".
   */
  public static function palettes(): array {
    $files = glob(dirname(__DIR__, 2) . '/' . self::PALETTES . '/*.css') ?: [];
    $names = array_map(static fn (string $file): string => basename($file, '.css'), $files);
    // Same pattern as the setting's schema, so a stray file can't become part
    // of a library path.
    return array_values(preg_grep(self::MACHINE_NAME, $names));
  }

  /**
   * The approved fonts, by machine name.
   *
   * @return array<string, array{label: string, stack: string[], roles: string[], faces?: array}>
   *   The fonts' entries in bayberry.fonts.yml.
   */
  public static function fonts(): array {
    self::$fonts ??= Yaml::decode(file_get_contents(dirname(__DIR__, 2) . '/bayberry.fonts.yml')) ?? [];
    return array_filter(
      self::$fonts,
      static fn (string $name): bool => preg_match(self::MACHINE_NAME, $name) === 1,
      ARRAY_FILTER_USE_KEY,
    );
  }

}
