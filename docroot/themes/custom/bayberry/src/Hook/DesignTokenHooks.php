<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;

/**
 * Attaches site-level design token overrides to the page.
 */
class DesignTokenHooks {

  /**
   * The tokens a site may override: their types, by path.
   *
   * @var array<string, string>|null
   */
  private static ?array $declared = NULL;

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
   *
   * Only an override of a token in bayberry.tokens.yml, with that token's
   * type, for the whole page (:root) is attached. Core accepts any path and
   * any CSS selector, and the overrides are unlayered, so without this check
   * a site could set a variable the theme doesn't offer, such as a font the
   * brand settings don't list, or restyle one part of a page.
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

    $declared = self::declared();
    $tokens = array_filter(
      $this->entityTypeManager->getStorage('design_token')->loadMultiple(),
      static fn ($token): bool => isset($declared[$token->get('path')])
        && $declared[$token->get('path')] === $token->get('type')
        && array_diff(array_keys($token->get('scopes') ?? []), [':root']) === [],
    );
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

  /**
   * The tokens in bayberry.tokens.yml: their types, by path.
   *
   * @return array<string, string>
   *   The DTCG type of each token, such as "dimension", keyed by its dotted
   *   path, such as "spacing.section". A token without its own $type takes
   *   its group's.
   */
  public static function declared(): array {
    self::$declared ??= self::flatten(Yaml::decode(file_get_contents(dirname(__DIR__, 2) . '/bayberry.tokens.yml')) ?? []);
    return self::$declared;
  }

  /**
   * Flattens a DTCG group into token types by path.
   */
  private static function flatten(array $group, string $prefix = '', ?string $type = NULL): array {
    $tokens = [];
    foreach ($group as $key => $child) {
      if (str_starts_with((string) $key, '$') || !is_array($child)) {
        continue;
      }
      $path = $prefix . $key;
      $child_type = $child['$type'] ?? $type;
      if (array_key_exists('$value', $child)) {
        if ($child_type !== NULL) {
          $tokens[$path] = $child_type;
        }
        continue;
      }
      $tokens += self::flatten($child, "$path.", $child_type);
    }
    return $tokens;
  }

}
