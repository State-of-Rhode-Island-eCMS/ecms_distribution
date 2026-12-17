<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\EventSubscriber;

use Drupal\Core\Cache\CacheCollectorInterface;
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
    if ($event->getConfig()->getName() !== 'bayberry.settings') {
      return;
    }

    foreach (['palette', 'font_display', 'font_body', 'heading_case'] as $key) {
      if ($event->isChanged($key)) {
        // Drop in-memory definitions and invalidate the library_info tag.
        $this->libraryDiscovery->clear();
        return;
      }
    }
  }

}
