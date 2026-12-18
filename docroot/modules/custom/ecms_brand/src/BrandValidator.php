<?php

declare(strict_types=1);

namespace Drupal\ecms_brand;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Asks Bayberry for its rules without loading the theme at container build.
 */
final class BrandValidator {

  public const CONFIG = 'bayberry.settings';

  public function __construct(
    private readonly ThemeManagerInterface $themes,
  ) {}

  /**
   * Checks the complete candidate, regardless of the active theme.
   *
   * @param array $settings
   *   Complete theme settings.
   * @param string[] $changed_keys
   *   If provided, also reject updates outside the brand choices.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Problems keyed by setting.
   *
   * @see \Drupal\bayberry\Hook\BrandHooks::validateBrand()
   */
  public function validate(array $settings, array $changed_keys = []): array {
    return $this->themes->invoke('bayberry', 'ecms_brand_validate', [$settings, $changed_keys])
      ?? ['bayberry' => new TranslatableMarkup('Bayberry must be installed before its brand can be validated.')];
  }

}
