<?php

declare(strict_types=1);

namespace Drupal\ecms_canvas_components\Hook;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ecms_canvas_components\Event\InitialComponentStatusEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Hook implementations for eCMS Canvas components.
 */
final class ComponentHooks {

  public function __construct(
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for Canvas components.
   *
   * Dispatches InitialComponentStatusEvent for a new component that Canvas
   * switched off. An existing component keeps its status, so a component the
   * site owner switches off stays off.
   */
  #[Hook('component_presave')]
  public function componentPresave(ConfigEntityInterface $component): void {
    if (!$component->isNew() || $component->status()) {
      return;
    }
    $event = new InitialComponentStatusEvent($component);
    $this->eventDispatcher->dispatch($event);
    if ($event->isEnabled()) {
      $component->setStatus(TRUE);
    }
  }

}
