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
 * Loads the site's brand, fonts and heading case, and offers them as settings.
 *
 * A brand is an entry in bayberry.brands.yml and a color file in
 * src/css/brands/. The color file gives the color primitives their values; the
 * shared stylesheet maps every color role onto them, so a site has no colors
 * until its brand loads. The entry names the brand's default fonts, from the
 * approved list in bayberry.fonts.yml, and its heading case. The theme
 * settings can swap the display and body fonts for other approved ones, and
 * change the heading case.
 *
 * Each font and heading case choice is a small generated file in
 * dist/settings/ (see scripts/brands-to-css.mjs). Each site loads only its own.
 *
 * @see src/css/base/surfaces.css
 */
class BrandHooks {

  use StringTranslationTrait;

  /**
   * The brand a site uses when its setting names none that exists.
   */
  public const DEFAULT_BRAND = 'evergreen';

  /**
   * The font roles a site can change in the theme settings.
   *
   * The script font, used only by the signature, always comes from the brand.
   */
  public const SETTABLE_ROLES = ['display', 'body'];

  /**
   * The heading cases. Matches HEADING_CASES in scripts/brands-to-css.mjs.
   */
  public const HEADING_CASES = ['uppercase', 'none'];

  /**
   * Machine names of brands and fonts: the settings' schema pattern.
   */
  private const MACHINE_NAME = '/^[a-z][a-z0-9_]*$/';

  /**
   * The parsed bayberry.brands.yml and bayberry.fonts.yml, by file name.
   *
   * @var array<string, array>
   */
  private static array $registries = [];

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected readonly FileUrlGeneratorInterface $fileUrlGenerator,
    protected readonly ThemeExtensionList $themeList,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Adds the site's brand colors and its font and heading case files to the
   * global library, after the shared stylesheet. They are not a separate
   * library attached per page because Canvas previews load only the libraries
   * listed in bayberry.info.yml.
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
    foreach (self::SETTABLE_ROLES as $role) {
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
    $settings = $this->configFactory->get('bayberry.settings');

    $form['bayberry_brand'] = [
      '#type' => 'details',
      '#title' => $this->t('Brand'),
      '#open' => TRUE,
      '#weight' => -10,
      'brand' => [
        '#type' => 'select',
        '#title' => $this->t('Brand'),
        '#options' => array_map(static fn (array $brand): string => $brand['label'], self::brands()),
        '#default_value' => $this->activeBrand(),
        '#required' => TRUE,
        '#description' => $this->t('The colors of every page, in light and dark mode, and the fonts and heading case below unless you change them. A developer adds new brands to the theme.'),
      ],
    ];

    $titles = [
      'display' => $this->t('Heading font'),
      'body' => $this->t('Body font'),
    ];
    $descriptions = [
      'display' => $this->t('Headings, titles, labels and the site name. Only approved fonts are listed.'),
      'body' => $this->t('All other text. Only approved fonts are listed.'),
    ];
    foreach (self::SETTABLE_ROLES as $role) {
      $options = ['' => $this->t("The brand's font")];
      foreach (self::fonts() as $name => $font) {
        if (in_array($role, $font['roles'], TRUE)) {
          $options[$name] = $font['label'];
        }
      }
      $chosen = (string) $settings->get("font_$role");
      $form['bayberry_brand']["font_$role"] = [
        '#type' => 'select',
        '#title' => $titles[$role],
        '#options' => $options,
        '#default_value' => isset($options[$chosen]) ? $chosen : '',
        '#description' => $descriptions[$role],
      ];
    }

    $chosen = (string) $settings->get('heading_case');
    $form['bayberry_brand']['heading_case'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading case'),
      '#options' => [
        '' => $this->t("The brand's case"),
        'uppercase' => $this->t('Uppercase'),
        'none' => $this->t('As written'),
      ],
      '#default_value' => in_array($chosen, self::HEADING_CASES, TRUE) ? $chosen : '',
      '#description' => $this->t('How the largest headings and the site name are shown.'),
    ];

    // A service:method callback, so core calls this object from the container
    // rather than a static method.
    $form['#submit'][] = self::class . ':saveBrand';
  }

  /**
   * Form submission handler: saves the brand settings and makes them apply.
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
    foreach (['brand', 'font_display', 'font_body', 'heading_case'] as $key) {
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
   * The brand the site uses.
   */
  public function activeBrand(): string {
    $brand = $this->configFactory->get('bayberry.settings')->get('brand');
    return is_string($brand) && isset(self::brands()[$brand]) ? $brand : self::DEFAULT_BRAND;
  }

  /**
   * The font the site uses for a role: display, body or script.
   *
   * The theme setting, if it names an approved font for the role. Otherwise
   * the brand's.
   */
  public function activeFont(string $role): string {
    if (in_array($role, self::SETTABLE_ROLES, TRUE)) {
      $chosen = $this->configFactory->get('bayberry.settings')->get("font_$role");
      if (is_string($chosen) && in_array($role, self::fonts()[$chosen]['roles'] ?? [], TRUE)) {
        return $chosen;
      }
    }
    return self::brands()[$this->activeBrand()]['fonts'][$role];
  }

  /**
   * The heading case the site uses: uppercase or none.
   */
  public function activeHeadingCase(): string {
    $chosen = $this->configFactory->get('bayberry.settings')->get('heading_case');
    return in_array($chosen, self::HEADING_CASES, TRUE)
      ? $chosen
      : self::brands()[$this->activeBrand()]['heading_case'];
  }

  /**
   * The files the global library adds for this site, relative to the theme.
   *
   * @return string[]
   *   The brand's color file, then the font and heading case files.
   */
  public function files(): array {
    $files = ['src/css/brands/' . $this->activeBrand() . '.css'];
    foreach (['display', 'body', 'script'] as $role) {
      $files[] = "dist/settings/font-$role-" . $this->activeFont($role) . '.css';
    }
    $files[] = 'dist/settings/heading-case-' . $this->activeHeadingCase() . '.css';
    return $files;
  }

  /**
   * The brands the theme ships, by machine name.
   *
   * Only brands whose name matches the settings' schema and that have a color
   * file, so a stray entry can't become part of a library path.
   *
   * @return array<string, array{label: string, fonts: array<string, string>, heading_case: string}>
   *   The brands' entries in bayberry.brands.yml.
   */
  public static function brands(): array {
    $directory = dirname(__DIR__, 2) . '/src/css/brands';
    return array_filter(
      self::registry('bayberry.brands.yml'),
      static fn (array $brand, string $name): bool => preg_match(self::MACHINE_NAME, $name) === 1 && is_file("$directory/$name.css"),
      ARRAY_FILTER_USE_BOTH,
    );
  }

  /**
   * The approved fonts, by machine name.
   *
   * @return array<string, array{label: string, stack: string[], roles: string[], faces?: array}>
   *   The fonts' entries in bayberry.fonts.yml.
   */
  public static function fonts(): array {
    return array_filter(
      self::registry('bayberry.fonts.yml'),
      static fn (string $name): bool => preg_match(self::MACHINE_NAME, $name) === 1,
      ARRAY_FILTER_USE_KEY,
    );
  }

  /**
   * Reads one of the theme's YAML registries once per request.
   */
  private static function registry(string $file): array {
    return self::$registries[$file] ??= Yaml::decode(file_get_contents(dirname(__DIR__, 2) . "/$file")) ?? [];
  }

}
