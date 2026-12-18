<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\bayberry\BrandResolver;
use Drupal\Core\Cache\CacheableMetadata;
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
 * The brand is the site's own choices on top of the palette: its heading font
 * and body font, from the approved list in bayberry.fonts.yml, its heading
 * case, card style, icon style and footer edge. Card and icon styles live in
 * src/css/{card,icon}-styles/. The other choices use generated files in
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
   * The ecms_brand module clears library discovery when a choice changes.
   *
   * @see \Drupal\canvas\Controller\ApiUiPreviewAssetsController
   * @see \Drupal\ecms_brand\EventSubscriber\BrandConfigSubscriber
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
    $files[] = 'src/css/card-styles/' . $brand['card_style'] . '.css';
    $files[] = 'src/css/icon-styles/' . $brand['icon_style'] . '.css';
    $files[] = 'dist/settings/footer-edge-' . $brand['footer_edge'] . '.css';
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
   * Checks proposed or stored settings for the ecms_brand module.
   *
   * @param array $settings
   *   Complete theme settings, including any proposed changes.
   * @param array $changed_keys
   *   Keys supplied by the brand-only recipe action, if applicable.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Problems keyed by setting. The module can ask this theme directly even
   *   when another theme renders the administrative page.
   */
  #[Hook('ecms_brand_validate')]
  public function validateBrand(array $settings, array $changed_keys = []): array {
    $errors = [];
    foreach (array_diff($changed_keys, array_keys($this->resolver->choices())) as $key) {
      $errors[$key] = $this->t('Unknown Bayberry brand setting “@key”.', ['@key' => $key]);
    }
    foreach ($this->resolver->validate($settings) as $key => $allowed) {
      $args = [
        '@key' => $key,
        '@allowed' => implode(', ', $allowed),
        '@default' => BrandResolver::DEFAULTS[$key],
      ];
      $errors[$key] = is_string($settings[$key] ?? NULL) && $settings[$key] !== ''
        ? $this->t('“@value” is unavailable for @key. Choose from @allowed. The fallback is @default.', $args + ['@value' => $settings[$key]])
        : $this->t('A valid @key is required. Choose from @allowed. The fallback is @default.', $args);
    }
    return $errors;
  }

  /**
   * Validates the submitted values before core saves the theme settings.
   */
  public function validateSettings(array &$form, FormStateInterface $form_state): void {
    foreach ($this->validateBrand($form_state->getValues()) as $key => $message) {
      $form_state->setErrorByName($key, $message);
    }
  }

  /**
   * Implements hook_form_system_theme_settings_alter().
   */
  #[Hook('form_system_theme_settings_alter')]
  public function formSystemThemeSettingsAlter(array &$form, FormStateInterface $form_state): void {
    $settings = $this->configFactory->get('bayberry.settings')->get();
    $brand = $this->resolver->resolve($settings);
    $form['#validate'][] = self::class . ':validateSettings';
    if ($errors = $this->validateBrand($settings)) {
      $form['bayberry_warnings'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Some saved choices are unavailable. Saving will use the selections shown below.'),
        '#items' => array_values($errors),
        '#weight' => -12,
      ];
    }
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
    $styles = [];
    foreach ($choices['card_style'] as $style) {
      $styles[$style] = match ($style) {
        'accent' => $this->t('Accent edge'),
        'outline' => $this->t('Thin outline'),
      };
    }
    $form['bayberry_brand']['card_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Card style'),
      '#options' => $styles,
      '#default_value' => $brand['card_style'],
      '#required' => TRUE,
      '#description' => $this->t('Border width and the automatic top edge on Icon Cards. An explicit accent edge on a Card is always shown.'),
    ];
    $icons = [];
    foreach ($choices['icon_style'] as $style) {
      $icons[$style] = match ($style) {
        'disc' => $this->t('Icon on a disc'),
        'plain' => $this->t('Plain line icon'),
      };
    }
    $form['bayberry_brand']['icon_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon style'),
      '#options' => $icons,
      '#default_value' => $brand['icon_style'],
      '#required' => TRUE,
      '#description' => $this->t('Icons in page content, including Icon Cards, accordions and phone links.'),
    ];
    $edges = [];
    foreach ($choices['footer_edge'] as $edge) {
      $edges[$edge] = match ($edge) {
        'none' => $this->t('None'),
        'wave' => $this->t('Wave'),
      };
    }
    $form['bayberry_brand']['footer_edge'] = [
      '#type' => 'select',
      '#title' => $this->t('Footer edge'),
      '#options' => $edges,
      '#default_value' => $brand['footer_edge'],
      '#required' => TRUE,
      '#description' => $this->t('A decorative line above the page footer.'),
    ];
  }

}
