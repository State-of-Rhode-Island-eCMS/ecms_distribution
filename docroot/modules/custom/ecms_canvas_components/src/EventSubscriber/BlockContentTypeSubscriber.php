<?php

declare(strict_types=1);

namespace Drupal\ecms_canvas_components\EventSubscriber;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\ecms_canvas_components\Event\InitialComponentStatusEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Switches on the component of a content block whose type asks for it.
 *
 * A block type asks for it with a third-party setting. A recipe sets it in the
 * type's config file or with a config action:
 *
 * @code
 * block_content.type.office_hours:
 *   setThirdPartySetting:
 *     module: ecms_canvas_components
 *     key: enable_component
 *     value: true
 * @endcode
 */
final class BlockContentTypeSubscriber implements EventSubscriberInterface {

  /**
   * The block plugin ID prefix of content blocks.
   */
  private const PLUGIN_PREFIX = 'block_content:';

  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [InitialComponentStatusEvent::class => 'onInitialComponentStatus'];
  }

  /**
   * Switches on the component if the block's type has enable_component.
   */
  public function onInitialComponentStatus(InitialComponentStatusEvent $event): void {
    $local_id = $event->getSourceLocalId();
    if ($event->getSource() !== 'block' || !str_starts_with($local_id, self::PLUGIN_PREFIX)) {
      return;
    }
    $block = $this->entityRepository->loadEntityByUuid('block_content', substr($local_id, strlen(self::PLUGIN_PREFIX)));
    if (!$block instanceof BlockContentInterface) {
      return;
    }
    if ($block->get('type')->entity?->getThirdPartySetting('ecms_canvas_components', 'enable_component')) {
      $event->enable();
    }
  }

}
