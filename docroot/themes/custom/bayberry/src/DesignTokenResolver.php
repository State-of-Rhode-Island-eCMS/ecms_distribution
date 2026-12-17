<?php

declare(strict_types=1);

namespace Drupal\bayberry;

use Drupal\Component\Serialization\Yaml;
use Psr\Log\LoggerInterface;

/**
 * Resolves site overrides against Bayberry's token contract.
 */
final class DesignTokenResolver {

  /**
   * The tokens a site may override: their types and default values, by path.
   *
   * @var array<string, array{type: string, value: mixed}>|null
   */
  private static ?array $declared = NULL;

  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Produces only site overrides. Defaults already ship in the shared build.
   *
   * @param \Drupal\Core\Config\Entity\ConfigEntityInterface[] $tokens
   *   The site's design token entities, if the core patch is installed.
   */
  public function resolve(array $tokens): string {
    if (!$tokens) {
      return '';
    }
    $declared = self::declared();
    $by_path = [];
    foreach ($tokens as $token) {
      $path = $token->get('path');
      if (!isset($declared[$path])) {
        $this->logger->warning('Ignoring undeclared token @path.', ['@path' => $path]);
        continue;
      }
      $by_path[$path][] = $token;
    }

    // Use declaration order for stable hashes. Never let load order decide
    // which value wins when two configuration entities claim the same path.
    $overrides = [];
    foreach ($declared as $path => $type) {
      if (!isset($by_path[$path])) {
        continue;
      }
      $group = $by_path[$path];
      $token = $group[0];
      $scopes = $token->get('scopes');
      if (count($group) !== 1 || $token->get('type') !== $type
        || !is_array($scopes) || array_keys($scopes) !== [':root']
        || !self::validValue($path, $type, $scopes[':root'])) {
        $this->logger->warning('Ignoring invalid or duplicate override for @path.', ['@path' => $path]);
        continue;
      }
      $overrides[] = $token;
    }

    // Avoid a hard reference to the experimental core entity class.
    return $overrides ? $overrides[0]::toCss($overrides) . self::fluidCss($overrides) : '';
  }

  /**
   * Checks stored values before core constructs its typed value plugins.
   */
  private static function validValue(string $path, string $type, mixed $value): bool {
    if ($type === 'dimension') {
      if (!is_array($value) || (array_key_exists('unit', $value) && !in_array($value['unit'], ['px', 'rem'], TRUE))) {
        return FALSE;
      }
      $value = $value['value'] ?? NULL;
    }
    return match ($type) {
      'dimension', 'number' => (is_int($value) || is_float($value)) && is_finite($value)
        && ($value > 0 || ($value == 0 && str_starts_with($path, 'spacing.'))),
      'fontWeight' => is_int($value) && $value >= 1 && $value <= 1000,
      default => FALSE,
    };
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
      $sizes[$token->get('path')] = $token->getScopes()->get(':root')->toDtcg();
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
    self::$declared ??= self::flatten(Yaml::decode(file_get_contents(dirname(__DIR__) . '/bayberry.tokens.yml')) ?? []);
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
