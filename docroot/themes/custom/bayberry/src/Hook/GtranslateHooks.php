<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;

/**
 * Hands the GTranslate block to the language-select component.
 */
class GtranslateHooks {

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for the GTranslate block.
   *
   * Passes the GTranslate settings to the language-select component: the
   * site's language and the languages it offers. Also passes the module's
   * widget markup, which holds the script that does the translating.
   *
   * @see templates/block/gtranslate.html.twig
   * @see components/language-select
   */
  #[Hook('preprocess_gtranslate')]
  public function preprocessGtranslate(array &$variables): void {
    $config = $this->configFactory->get('gtranslate.settings');
    $variables['default_language'] = (string) ($config->get('source_lang') ?: 'en');
    $variables['enabled_languages'] = array_values(array_map('strval', array_keys(array_filter($config->get('languages') ?? []))));
    // The module's template prints gtranslate_html with |raw. A string handed
    // to a component is escaped, so mark the widget's script as safe here.
    $variables['widget'] = Markup::create((string) ($variables['gtranslate_html'] ?? ''));
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheableDependency($config)
      ->applyTo($variables);
  }

}
