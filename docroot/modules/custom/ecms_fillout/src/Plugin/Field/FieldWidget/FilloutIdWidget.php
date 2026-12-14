<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldWidget\StringTextfieldWidget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Drupal\media\Entity\MediaType;

/**
 * A text field that keeps only the Fillout form ID.
 *
 * Editors can paste a form ID, a share link or embed code. Embed code can be
 * longer than the field's storage, so the ID is taken out before validation.
 */
#[FieldWidget(
  id: 'fillout_id',
  label: new TranslatableMarkup('Fillout form ID, link or embed code'),
  field_types: ['string'],
)]
class FilloutIdWidget extends StringTextfieldWidget {

  /**
   * The longest text the widget accepts.
   */
  public const MAX_INPUT_LENGTH = 4096;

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
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    $element['value']['#maxlength'] = self::MAX_INPUT_LENGTH;
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      // Text without a form ID stays as entered, so validation reports it.
      $value['value'] = Fillout::normalizeId($value['value'] ?? NULL) ?? $value['value'];
    }
    return $values;
  }

}
