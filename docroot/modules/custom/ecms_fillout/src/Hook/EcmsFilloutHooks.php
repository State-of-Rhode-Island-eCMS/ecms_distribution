<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Drupal\media\MediaInterface;

/**
 * Hook implementations for eCMS Fillout.
 */
final class EcmsFilloutHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'fillout_embed' => [
        // Not 'attributes': the block wrapper moves those onto its own div.
        'variables' => ['embed_attributes' => NULL],
      ],
    ];
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for media.
   *
   * Stores only the form ID when an editor pastes a link or embed code.
   */
  #[Hook('media_presave')]
  public function mediaPresave(MediaInterface $media): void {
    $source = $media->getSource();
    if (!$source instanceof Fillout) {
      return;
    }
    $field_name = $source->getConfiguration()['source_field'];
    $value = $media->get($field_name)->value;
    $form_id = Fillout::normalizeId($value);
    if ($form_id !== NULL && $form_id !== $value) {
      $media->set($field_name, $form_id);
    }
  }

}
