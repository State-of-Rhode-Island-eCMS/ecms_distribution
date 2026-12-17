<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\EventSubscriber;

use Drupal\Core\Cache\CacheCollectorInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Refreshes the stylesheets in bayberry/global when their settings change.
 *
 * Core invalidates rendered pages when theme settings are saved. The library
 * definition and the CSS asset lists built from it have their own cache.
 *
 * @see \Drupal\bayberry\Hook\BrandHooks::libraryInfoAlter()
 * @see \Drupal\system\EventSubscriber\ConfigCacheTag::onSave()
 */
final class BrandConfigSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly CacheCollectorInterface $libraryDiscovery,
    private readonly CacheTagsInvalidatorInterface $cacheTags,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ConfigEvents::SAVE => 'onChange',
      ConfigEvents::DELETE => 'onChange',
    ];
  }

  /**
   * Clears library discovery once per change, regardless of who saved it.
   */
  public function onChange(ConfigCrudEvent $event): void {
    $name = $event->getConfig()->getName();
    $token = str_starts_with($name, 'core.design_token.');
    $keys = match (TRUE) {
      $token => ['path', 'type', 'scopes'],
      $name === 'bayberry.settings' => [
        'palette',
        'font_display',
        'font_body',
        'heading_case',
        'card_style',
        'icon_style',
        'footer_edge',
      ],
      default => [],
    };
    foreach ($keys as $key) {
      if ($event->isChanged($key)) {
        // Drop in-memory definitions and invalidate the library_info tag.
        $this->libraryDiscovery->clear();
        if ($token) {
          // Direct config writes bypass the entity's list tag invalidation.
          $this->cacheTags->invalidateTags(['config:design_token_list']);
        }
        return;
      }
    }
  }

}
