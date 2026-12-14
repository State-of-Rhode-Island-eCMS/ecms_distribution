<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;

/**
 * Attaches site-level design token overrides to the page.
 */
class DesignTokenHooks {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches site-level design token overrides as CSS custom properties.
   *
   * The theme's stylesheet already carries every token's default value, built
   * from bayberry.tokens.yml. Core's Design Tokens API (core issue 3531854,
   * patched into 11.4) lets a site override a token through a design_token
   * config entity, but leaves attaching the resulting CSS to the theme. Without
   * the patch the entity type does not exist and this does nothing.
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if (!$this->entityTypeManager->hasDefinition('design_token')) {
      return;
    }

    $entity_type = $this->entityTypeManager->getDefinition('design_token');
    $attachments['#cache']['tags'] = Cache::mergeTags(
      $attachments['#cache']['tags'] ?? [],
      $entity_type->getListCacheTags(),
    );

    $tokens = $this->entityTypeManager->getStorage('design_token')->loadMultiple();
    if (!$tokens) {
      return;
    }

    // The class is resolved from the entity type so this file has no hard
    // reference to code that only exists with the core patch.
    $css = $entity_type->getClass()::toCss($tokens);
    // Scopes and values are validated config, and neither a CSS selector nor a
    // token value needs "<". Removing it keeps the style element from being
    // closed early whatever the config holds.
    $css = str_replace('<', '', $css);
    if ($css === '') {
      return;
    }

    $attachments['#attached']['html_head'][] = [
      [
        '#tag' => 'style',
        '#value' => Markup::create($css),
        '#attributes' => ['id' => 'bayberry-design-tokens'],
        // After the theme stylesheet's place in the head is irrelevant: the
        // built defaults sit in a cascade layer, and unlayered rules win.
        '#weight' => 100,
      ],
      'bayberry_design_tokens',
    ];
  }

}
