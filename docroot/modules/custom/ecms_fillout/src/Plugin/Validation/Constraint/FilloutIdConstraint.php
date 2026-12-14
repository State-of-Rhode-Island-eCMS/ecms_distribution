<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks that a value holds a Fillout form ID.
 */
#[Constraint(
  id: 'EcmsFilloutId',
  label: new TranslatableMarkup('Fillout form ID', [], ['context' => 'Validation']),
  type: ['string'],
)]
class FilloutIdConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'Enter a Fillout form ID, the form share link (https://forms.fillout.com/t/…), or the Fillout embed code.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
