<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\Validation\Constraint;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the EcmsFilloutId constraint.
 */
class FilloutIdConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    \assert($constraint instanceof FilloutIdConstraint);
    $text = $value instanceof FieldItemListInterface ? $value->value : $value;
    // The required check reports empty values.
    if ($text === NULL || $text === '') {
      return;
    }
    if (Fillout::normalizeId($text) === NULL) {
      $this->context->addViolation($constraint->message);
    }
  }

}
