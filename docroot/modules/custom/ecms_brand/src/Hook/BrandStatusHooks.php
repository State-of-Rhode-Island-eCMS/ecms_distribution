<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ecms_brand\BrandValidator;

/**
 * Reports stored choices that would fall back when Bayberry renders.
 */
final class BrandStatusHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly ThemeHandlerInterface $themes,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly BrandValidator $validator,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    if (!$this->themes->themeExists('bayberry')) {
      return [];
    }
    $settings = $this->configFactory->get(BrandValidator::CONFIG)->getRawData();
    $errors = $this->validator->validate($settings);
    return [
      'ecms_brand' => [
        'title' => $this->t('Bayberry brand configuration'),
        'severity' => $errors ? RequirementSeverity::Warning : RequirementSeverity::OK,
        'value' => $errors ? $this->t('Review saved choices') : $this->t('All choices are valid'),
        'description' => $errors
          ? ['#theme' => 'item_list', '#items' => array_values($errors)]
          : $this->t('Palette @palette. Heading font @display. Body font @body. Heading case @case. Card style @card. Icon style @icon. Footer edge @edge.', [
            '@palette' => $settings['palette'],
            '@display' => $settings['font_display'],
            '@body' => $settings['font_body'],
            '@case' => $settings['heading_case'],
            '@card' => $settings['card_style'],
            '@icon' => $settings['icon_style'],
            '@edge' => $settings['footer_edge'],
          ]),
      ],
    ];
  }

}
