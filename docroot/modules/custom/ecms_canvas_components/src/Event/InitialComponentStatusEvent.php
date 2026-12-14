<?php

declare(strict_types=1);

namespace Drupal\ecms_canvas_components\Event;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Lets subscribers switch on a Canvas component when it is created.
 *
 * Canvas sets a component's status once, when it creates the component config
 * entity. It switches off the components of blocks from core modules, which
 * include every content block. After that, the status is the site owner's to
 * change. This event is dispatched only for a new component that Canvas
 * switched off, and not for one created by a config import.
 *
 * @see \Drupal\ecms_canvas_components\Hook\ComponentHooks::componentPresave()
 */
final class InitialComponentStatusEvent extends Event {

  /**
   * Whether a subscriber switched the component on.
   */
  private bool $enabled = FALSE;

  /**
   * Constructs the event.
   *
   * @param \Drupal\Core\Config\Entity\ConfigEntityInterface $component
   *   The new Canvas component config entity. It is typed loosely, so this
   *   module has no hard dependency on Canvas.
   */
  public function __construct(
    private readonly ConfigEntityInterface $component,
  ) {}

  /**
   * Gets the new component.
   */
  public function getComponent(): ConfigEntityInterface {
    return $this->component;
  }

  /**
   * Gets the component's source plugin ID, such as "block".
   */
  public function getSource(): string {
    return (string) $this->component->get('source');
  }

  /**
   * Gets the component's ID within its source.
   *
   * For a block, this is the block plugin ID, such as
   * "block_content:<uuid>" for a content block.
   */
  public function getSourceLocalId(): string {
    return (string) $this->component->get('source_local_id');
  }

  /**
   * Switches the component on.
   */
  public function enable(): void {
    $this->enabled = TRUE;
    $this->stopPropagation();
  }

  /**
   * Whether a subscriber switched the component on.
   */
  public function isEnabled(): bool {
    return $this->enabled;
  }

}
