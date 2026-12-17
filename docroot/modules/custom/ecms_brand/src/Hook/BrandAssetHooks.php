<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Site\Settings;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\ecms_brand\Asset\BrandStylesheet;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Maintains the site's generated stylesheets.
 */
final class BrandAssetHooks {

  public function __construct(
    private readonly ThemeManagerInterface $themeManager,
    #[Autowire(service: 'library.discovery')]
    private readonly LibraryDiscoveryCollector $libraries,
    private readonly CacheTagsInvalidatorInterface $cacheTags,
    private readonly BrandStylesheet $stylesheet,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Keeps the same grace period for old stylesheets as for Drupal aggregates.
   */
  #[Hook('cron')]
  public function cron(): void {
    // Another theme's library definitions would not include Bayberry's alter.
    if ($this->themeManager->getActiveTheme()->getName() !== 'bayberry') {
      return;
    }
    $current = $this->libraries->getLibraryByName('bayberry', 'global')['ecms_brand'] ?? NULL;
    if ($current === FALSE || ($current !== NULL && !is_file($current))) {
      // A cached definition can outlive its file, e.g. after a site copy.
      $this->libraries->clear();
      $current = $this->libraries->getLibraryByName('bayberry', 'global')['ecms_brand'] ?? NULL;
      if ($current === FALSE) {
        return;
      }
      $this->cacheTags->invalidateTags(['config:design_token_list']);
    }
    $age = Settings::get('aggregate_gc_threshold', 86400 * 45);
    $this->stylesheet->prune($current, $this->time->getRequestTime() - $age);
  }

}
