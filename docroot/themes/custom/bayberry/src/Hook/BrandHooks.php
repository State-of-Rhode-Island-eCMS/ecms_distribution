<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\bayberry\BrandResolver;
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
   * The choices available to the form and to the site's assets.
   */
  private readonly BrandResolver $resolver;

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected readonly FileUrlGeneratorInterface $fileUrlGenerator,
    protected readonly ThemeExtensionList $themeList,
  ) {
    $this->resolver = new BrandResolver();
  }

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
    $brand = $this->resolver->resolve($this->configFactory->get('bayberry.settings')->get());
    $files = [BrandResolver::PALETTES . '/' . $brand['palette'] . '.css'];
    foreach (BrandResolver::ROLES as $role => $key) {
      $files[] = "dist/settings/font-$role-" . $brand[$key] . '.css';
    }
    $files[] = 'dist/settings/font-script-' . BrandResolver::SCRIPT_FONT . '.css';
    $files[] = 'dist/settings/heading-case-' . $brand['heading_case'] . '.css';
    foreach ($files as $file) {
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
    $settings = $this->configFactory->get('bayberry.settings');
    $brand = $this->resolver->resolve($settings->get());
    $fonts = $this->resolver->fonts();
    $preloads = [];
    foreach (BrandResolver::ROLES as $key) {
      $file = $fonts[$brand[$key]]['faces'][0]['file'] ?? NULL;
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
      ->addCacheableDependency($settings)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_form_system_theme_settings_alter().
   */
  #[Hook('form_system_theme_settings_alter')]
  public function formSystemThemeSettingsAlter(array &$form, FormStateInterface $form_state): void {
    $brand = $this->resolver->resolve($this->configFactory->get('bayberry.settings')->get());
    $choices = $this->resolver->choices();
    $fonts = $this->resolver->fonts();
    $palettes = [];
    foreach ($choices['palette'] as $name) {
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
        '#default_value' => $brand['palette'],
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
    foreach (BrandResolver::ROLES as $role => $key) {
      $options = [];
      foreach ($choices[$key] as $name) {
        $options[$name] = $fonts[$name]['label'];
      }
      $form['bayberry_brand'][$key] = [
        '#type' => 'select',
        '#title' => $titles[$role],
        '#options' => $options,
        '#default_value' => $brand[$key],
        '#required' => TRUE,
        '#description' => $descriptions[$role],
      ];
    }
    $cases = [];
    foreach ($choices['heading_case'] as $case) {
      $cases[$case] = match ($case) {
        'uppercase' => $this->t('Uppercase'),
        'none' => $this->t('As written'),
      };
    }
    $form['bayberry_brand']['heading_case'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading case'),
      '#options' => $cases,
      '#default_value' => $brand['heading_case'],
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
    foreach (array_keys(BrandResolver::DEFAULTS) as $key) {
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

}
