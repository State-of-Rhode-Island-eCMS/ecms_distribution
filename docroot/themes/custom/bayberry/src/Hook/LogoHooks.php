<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Tells the Site branding block whether the site uses the theme's own logo.
 */
class LogoHooks {

  public function __construct(
    protected readonly ThemeSettingsProvider $themeSettings,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for block templates.
   *
   * The template may inline the theme's logo, but never a file someone
   * uploaded. The theme setting is what separates them: a custom logo can have
   * any filename, "logo.svg" included.
   *
   * Core sets site_logo, the URL, from the same settings. It clears the render
   * cache when they are saved, so this adds no cache metadata of its own.
   *
   * @see \Drupal\system\Hook\SystemThemeHooks::preprocessBlock()
   * @see \Drupal\system\EventSubscriber\ConfigCacheTag::onSave()
   * @see templates/block/block--system-branding-block.html.twig
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    if (($variables['base_plugin_id'] ?? NULL) === 'system_branding_block') {
      $variables['site_logo_is_default'] = (bool) $this->themeSettings->getSetting('logo.use_default');
    }
  }

}
