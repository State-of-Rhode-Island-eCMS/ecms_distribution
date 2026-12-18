<?php

declare(strict_types=1);

namespace Drupal\ecms_fillout\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ecms_fillout\FilloutEmbed;
use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Drupal\media\MediaInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows a Fillout form media item.
 *
 * The block stores the media UUID, so a page template exported from one site
 * works on another site that has the same media item.
 */
#[Block(
  id: 'ecms_fillout_form',
  admin_label: new TranslatableMarkup('Fillout form'),
  category: new TranslatableMarkup('Forms'),
)]
class FilloutFormBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The media bundle this block lists.
   */
  public const MEDIA_TYPE = 'fillout';

  /**
   * Constructs a FilloutFormBlock.
   *
   * @param array $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entityRepository
   *   The entity repository.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(EntityRepositoryInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'media' => NULL,
      'height' => FilloutEmbed::DEFAULT_HEIGHT,
      'extra_room' => 0,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['media'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Fillout form'),
      '#description' => $this->t('Start typing the name of a Fillout form media item.'),
      '#target_type' => 'media',
      '#selection_handler' => 'default:media',
      '#selection_settings' => [
        'target_bundles' => [self::MEDIA_TYPE => self::MEDIA_TYPE],
      ],
      '#default_value' => $this->loadMedia(),
      '#required' => TRUE,
    ];
    $form['height'] = [
      '#type' => 'number',
      '#title' => $this->t('Height'),
      '#description' => $this->t('In pixels. With resizing on, the form sets its own height when it loads.'),
      '#min' => 0,
      '#max' => 5000,
      '#field_suffix' => 'px',
      '#default_value' => $this->configuration['height'],
    ];
    $form['extra_room'] = [
      '#type' => 'number',
      '#title' => $this->t('Extra space under the form'),
      '#description' => $this->t('In pixels. Stops long dropdowns from being cut off.'),
      '#min' => 0,
      '#max' => 2000,
      '#field_suffix' => 'px',
      '#default_value' => $this->configuration['extra_room'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $media_id = $form_state->getValue('media');
    $media = $media_id ? $this->entityRepository->getActive('media', $media_id) : NULL;
    $this->configuration['media'] = $media instanceof MediaInterface ? $media->uuid() : NULL;
    $this->configuration['height'] = (int) $form_state->getValue('height');
    $this->configuration['extra_room'] = (int) $form_state->getValue('extra_room');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $build = [];
    $cacheability = new CacheableMetadata();
    $media = $this->loadMedia();
    if ($media) {
      $cacheability->addCacheableDependency($media);
      $access = $media->access('view', NULL, TRUE);
      $cacheability->addCacheableDependency($access);
      $source = $media->getSource();
      $form_id = $source instanceof Fillout ? Fillout::normalizeId($source->getSourceFieldValue($media)) : NULL;
      if ($access->isAllowed() && $form_id !== NULL) {
        $build = FilloutEmbed::build(
          $form_id,
          (int) $this->configuration['height'],
          (int) $this->configuration['extra_room'],
          title: (string) $media->label(),
        );
      }
    }
    elseif ($this->configuration['media']) {
      // The media item may not exist yet, for example when a page template is
      // imported before its content. Creating it must clear this output.
      $cacheability->addCacheTags(['media_list']);
    }
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    if ($media = $this->loadMedia()) {
      $dependencies[$media->getConfigDependencyKey()][] = $media->getConfigDependencyName();
    }
    return $dependencies;
  }

  /**
   * Loads the configured media item.
   *
   * @return \Drupal\media\MediaInterface|null
   *   The media item, or NULL if none is set or it no longer exists.
   */
  protected function loadMedia(): ?MediaInterface {
    $uuid = $this->configuration['media'] ?? NULL;
    if (!$uuid) {
      return NULL;
    }
    $media = $this->entityRepository->loadEntityByUuid('media', $uuid);
    if ($media instanceof MediaInterface && $media->bundle() === self::MEDIA_TYPE) {
      return $this->entityRepository->getTranslationFromContext($media);
    }
    return NULL;
  }

}
