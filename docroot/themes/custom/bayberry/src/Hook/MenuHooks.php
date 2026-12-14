<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Url;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Hands the main menu's section state to the main-navigation component.
 */
class MenuHooks {

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   The current path.
   * @param \Drupal\path_alias\AliasManagerInterface|null $aliasManager
   *   The alias manager, or NULL when the Path Alias module is off. Paths are
   *   then compared as they are.
   */
  public function __construct(
    protected readonly CurrentPathStack $currentPath,
    protected readonly ?AliasManagerInterface $aliasManager = NULL,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for menu templates.
   *
   * In the main menu, flags the link for the section the current page is in,
   * by path: on /get-involved/share-an-idea, the link to /get-involved. Pages
   * below a section are not in the menu, so Drupal's active trail can't find
   * the section. Drupal itself marks a link to the current page.
   *
   * @see components/main-navigation
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? NULL) !== 'main' || empty($variables['items'])) {
      return;
    }

    $variables['#cache']['contexts'][] = 'url.path';
    $current = $this->alias($this->currentPath->getPath());
    foreach ($variables['items'] as &$item) {
      $url = $item['url'] ?? NULL;
      // A route with an empty path would match every page: <front>, and
      // <nolink> for a heading-only item.
      if (!$url instanceof Url || !$url->isRouted() || $url->getInternalPath() === '') {
        continue;
      }
      $section = $this->alias('/' . $url->getInternalPath());
      $item['in_section'] = str_starts_with($current, rtrim($section, '/') . '/');
    }
  }

  /**
   * Gets a path's alias, or the path when it has none.
   */
  protected function alias(string $path): string {
    return $this->aliasManager?->getAliasByPath($path) ?? $path;
  }

}
