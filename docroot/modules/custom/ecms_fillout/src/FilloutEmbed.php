<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout;

use Drupal\Core\Template\Attribute;

/**
 * Builds the render array for a Fillout form embed.
 */
final class FilloutEmbed {

  /**
   * The default height in pixels.
   */
  public const DEFAULT_HEIGHT = 600;

  /**
   * Builds a Fillout embed.
   *
   * @param string $form_id
   *   The Fillout form ID.
   * @param int $height
   *   The height in pixels. With dynamic resize, Fillout replaces it with the
   *   form's height once the form loads.
   * @param int $extra_room
   *   Pixels to add under the form, so long dropdowns are not cut off.
   * @param bool $dynamic_resize
   *   Whether the iframe resizes to fit the form.
   * @param bool $inherit_parameters
   *   Whether the form receives the page's URL query parameters.
   * @param string $title
   *   The iframe's accessible name, usually the media item's name. Fillout
   *   titles the iframe with the form ID otherwise.
   *
   * @return array
   *   A render array.
   */
  public static function build(
    string $form_id,
    int $height = self::DEFAULT_HEIGHT,
    int $extra_room = 0,
    bool $dynamic_resize = TRUE,
    bool $inherit_parameters = TRUE,
    string $title = '',
  ): array {
    $attributes = new Attribute([
      'class' => ['fillout-embed'],
      'data-fillout-id' => $form_id,
      'data-fillout-embed-type' => 'standard',
      // Fillout's iframe is 100% of this div's height, so the div needs a
      // height. A min-height alone leaves the iframe at its default 150px.
      'style' => sprintf('width:100%%;height:%dpx', max(0, $height)),
    ]);
    if ($dynamic_resize) {
      $attributes->setAttribute('data-fillout-dynamic-resize', '');
    }
    if ($inherit_parameters) {
      $attributes->setAttribute('data-fillout-inherit-parameters', '');
    }
    // Fillout adds each data attribute outside data-fillout-* to the form URL
    // as a query parameter, so the title uses that prefix to stay out of it.
    // Fillout does not read this attribute; the title script does.
    $title = trim($title);
    if ($title !== '') {
      $attributes->setAttribute('data-fillout-ecms-title', $title);
    }
    // The extra space script adjusts the heights that dynamic resize sets.
    if ($dynamic_resize && $extra_room > 0) {
      $attributes->setAttribute('data-ecms-fillout-room', (string) $extra_room);
    }
    return [
      '#theme' => 'fillout_embed',
      '#embed_attributes' => $attributes,
      '#attached' => ['library' => ['ecms_fillout/embed']],
    ];
  }

}
