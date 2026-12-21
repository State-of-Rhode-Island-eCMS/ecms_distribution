<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\MediaSource;
use Drupal\media\MediaInterface;
use Drupal\media\MediaSourceBase;
use Drupal\media\MediaSourceFieldConstraintsInterface;

/**
 * A form hosted on Fillout.
 *
 * The source field stores the Fillout form ID. Editors can paste the ID, the
 * form's share link, or Fillout's embed code. The ID is kept.
 */
#[MediaSource(
  id: 'fillout',
  label: new TranslatableMarkup('Fillout form'),
  description: new TranslatableMarkup('A form hosted on Fillout.'),
  allowed_field_types: ['string'],
  default_thumbnail_filename: 'generic.png',
)]
class Fillout extends MediaSourceBase implements MediaSourceFieldConstraintsInterface {

  /**
   * The pattern of a Fillout form ID.
   */
  public const ID_PATTERN = '[A-Za-z0-9]{4,64}';

  /**
   * Gets the Fillout form ID from an ID, a share link or embed code.
   *
   * @param string|null $value
   *   The text an editor entered.
   *
   * @return string|null
   *   The form ID, or NULL if the text has none.
   */
  public static function normalizeId(?string $value): ?string {
    $value = trim((string) $value);
    $id = self::ID_PATTERN;
    $patterns = [
      // A bare ID.
      "/^($id)$/",
      // Embed code: <div data-fillout-id="ID" ...>.
      "/data-fillout-id\s*=\s*[\"']($id)[\"']/",
      // A share link or iframe src: https://forms.fillout.com/t/ID.
      "#https?://(?:[a-z0-9-]+\.)*fillout\.com/t/($id)(?=[/?\#\"'\s]|$)#i",
    ];
    foreach ($patterns as $pattern) {
      if (preg_match($pattern, $value, $matches)) {
        return $matches[1];
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getMetadataAttributes(): array {
    return [
      'form_id' => $this->t('Fillout form ID'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getMetadata(MediaInterface $media, $attribute_name): mixed {
    $form_id = self::normalizeId($this->getSourceFieldValue($media));
    return match ($attribute_name) {
      'form_id' => $form_id,
      'default_name' => $form_id ? $this->t('Fillout form @id', ['@id' => $form_id])->__toString() : parent::getMetadata($media, $attribute_name),
      default => parent::getMetadata($media, $attribute_name),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getSourceFieldConstraints(): array {
    return ['EcmsFilloutId' => []];
  }

}
