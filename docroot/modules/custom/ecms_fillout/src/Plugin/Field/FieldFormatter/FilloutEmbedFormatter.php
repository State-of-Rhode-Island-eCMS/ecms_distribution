<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ecms_fillout\FilloutEmbed;
use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Drupal\media\Entity\MediaType;

/**
 * Shows the Fillout form for a Fillout media source field.
 */
#[FieldFormatter(
  id: 'fillout_embed',
  label: new TranslatableMarkup('Fillout embed'),
  field_types: ['string'],
)]
class FilloutEmbedFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'height' => FilloutEmbed::DEFAULT_HEIGHT,
      'extra_room' => 0,
      'dynamic_resize' => TRUE,
      'inherit_parameters' => TRUE,
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    if ($field_definition->getTargetEntityTypeId() !== 'media') {
      return FALSE;
    }
    $bundle = $field_definition->getTargetBundle();
    $media_type = $bundle ? MediaType::load($bundle) : NULL;
    return $media_type && $media_type->getSource() instanceof Fillout;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $elements['height'] = [
      '#type' => 'number',
      '#title' => $this->t('Height'),
      '#description' => $this->t('In pixels. With resizing on, the form sets its own height when it loads.'),
      '#min' => 0,
      '#field_suffix' => 'px',
      '#default_value' => $this->getSetting('height'),
    ];
    $elements['extra_room'] = [
      '#type' => 'number',
      '#title' => $this->t('Extra space under the form'),
      '#description' => $this->t('In pixels. Stops long dropdowns from being cut off. Needs resizing on.'),
      '#min' => 0,
      '#field_suffix' => 'px',
      '#default_value' => $this->getSetting('extra_room'),
    ];
    $elements['dynamic_resize'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Resize to fit the form'),
      '#default_value' => $this->getSetting('dynamic_resize'),
    ];
    $elements['inherit_parameters'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Pass page URL parameters to the form'),
      '#default_value' => $this->getSetting('inherit_parameters'),
    ];
    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = [
      $this->t('Height: @height px', ['@height' => $this->getSetting('height')]),
    ];
    if ($this->getSetting('extra_room')) {
      $summary[] = $this->t('Extra space: @room px', ['@room' => $this->getSetting('extra_room')]);
    }
    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    foreach ($items as $delta => $item) {
      $form_id = Fillout::normalizeId($item->value);
      if ($form_id === NULL) {
        continue;
      }
      $elements[$delta] = FilloutEmbed::build(
        $form_id,
        (int) $this->getSetting('height'),
        (int) $this->getSetting('extra_room'),
        (bool) $this->getSetting('dynamic_resize'),
        (bool) $this->getSetting('inherit_parameters'),
        title: (string) $items->getEntity()->label(),
      );
    }
    return $elements;
  }

}
