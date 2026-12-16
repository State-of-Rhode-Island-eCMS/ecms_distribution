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
   * The tokens a site may override: their types and default values, by path.
   *
   * @var array<string, array{type: string, value: mixed}>|null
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
    $css = $entity_type->getClass()::toCss($tokens) . self::fluidCss($tokens);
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
    return array_map(static fn (array $token): string => $token['type'], self::tokens());
  }

  /**
   * The line a fluid heading size follows.
   *
   * It is the smallest size at a 20rem viewport and the largest at 60rem. The
   * build works out the same line for the defaults: see fluidLine() in
   * scripts/tokens-to-css.mjs. tests/fixtures/fluid-type.json holds cases for
   * both.
   *
   * @param array{value: int|float, unit: string} $min
   *   The smallest size. A px size counts 16 to the rem, the browser default.
   * @param array{value: int|float, unit: string} $max
   *   The largest size.
   *
   * @return string
   *   A CSS calc().
   */
  public static function fluidLine(array $min, array $max): string {
    [$min, $max] = array_map(
      static fn (array $size): float => $size['value'] / ($size['unit'] === 'px' ? 16 : 1),
      [$min, $max],
    );
    $slope = ($max - $min) / (60 - 20);
    return sprintf('calc(%srem + %svw)', round($min - $slope * 20, 4), round($slope * 100, 4));
  }

  /**
   * The line of each fluid heading whose size a site overrides.
   *
   * A site may override one size of the two. The other keeps its default, so
   * the line between them has to be worked out from the pair in effect.
   *
   * @param \Drupal\Core\Config\Entity\ConfigEntityInterface[] $overrides
   *   The design_token entities in use.
   *
   * @return string
   *   A CSS rule, or an empty string if no fluid size is overridden.
   */
  private static function fluidCss(array $overrides): string {
    $sizes = [];
    foreach ($overrides as $token) {
      // Core's value object fills in a missing unit, as toCss() does.
      $scopes = $token->getScopes();
      $sizes[$token->get('path')] = $scopes->has(':root') ? $scopes->get(':root')->toDtcg() : NULL;
    }
    $css = '';
    foreach (self::tokens() as $path => $token) {
      if (!preg_match('/^text\.(.+)-min$/', $path, $match)) {
        continue;
      }
      $max_path = "text.$match[1]-max";
      if (isset($sizes[$path]) || isset($sizes[$max_path])) {
        $line = self::fluidLine(
          $sizes[$path] ?? $token['value'],
          $sizes[$max_path] ?? self::tokens()[$max_path]['value'],
        );
        $css .= "--text-$match[1]-fluid:$line;";
      }
    }
    return $css === '' ? '' : ":root{{$css}}";
  }

  /**
   * The tokens in bayberry.tokens.yml: their types and defaults, by path.
   *
   * @return array<string, array{type: string, value: mixed}>
   *   Each token, keyed by its dotted path.
   */
  private static function tokens(): array {
    self::$declared ??= self::flatten(Yaml::decode(file_get_contents(dirname(__DIR__, 2) . '/bayberry.tokens.yml')) ?? []);
    return self::$declared;
  }

  /**
   * Flattens a DTCG group into tokens by path.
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
          $tokens[$path] = ['type' => $child_type, 'value' => $child['$value']];
        }
        continue;
      }
      $tokens += self::flatten($child, "$path.", $child_type);
    }
    return $tokens;
  }

}
