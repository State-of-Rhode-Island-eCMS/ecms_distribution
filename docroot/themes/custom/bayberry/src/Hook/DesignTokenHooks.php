<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\bayberry\DesignTokenResolver;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\ecms_brand\Asset\BrandStylesheet;

/**
 * Delivers the same site overrides to pages and Canvas component previews.
 */
final class DesignTokenHooks {

  /**
   * Resolves CSS in declaration order for a stable asset filename.
   */
  private readonly DesignTokenResolver $resolver;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly BrandStylesheet $stylesheet,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->resolver = new DesignTokenResolver($loggerFactory->get('bayberry'));
  }

  /**
   * Canvas component previews load global libraries without page attachments.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'bayberry' || !isset($libraries['global']) || !$this->entityTypeManager->hasDefinition('design_token')) {
      return;
    }
    $tokens = $this->entityTypeManager->getStorage('design_token')->loadMultiple();
    $css = $this->resolver->resolve($tokens);
    if ($css !== '') {
      $this->stylesheet->attach($libraries['global'], $css);
    }
  }

  /**
   * Even a page with no overrides must expire when the first one is added.
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if ($this->entityTypeManager->hasDefinition('design_token')) {
      $attachments['#cache']['tags'] = Cache::mergeTags(
        $attachments['#cache']['tags'] ?? [],
        $this->entityTypeManager->getDefinition('design_token')->getListCacheTags(),
      );
    }
  }

}
