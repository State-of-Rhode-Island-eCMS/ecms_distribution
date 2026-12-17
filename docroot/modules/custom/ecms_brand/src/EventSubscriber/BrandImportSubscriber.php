<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\ecms_brand\BrandValidator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rejects invalid staged choices before the importer writes any changes.
 */
final class BrandImportSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly BrandValidator $validator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ConfigEvents::IMPORT_VALIDATE => 'onValidate'];
  }

  /**
   * Leaves unrelated imports, theme installation and uninstallation alone.
   */
  public function onValidate(ConfigImporterEvent $event): void {
    $importer = $event->getConfigImporter();
    $changes = $importer->getStorageComparer();
    $source = $changes->getSourceStorage();
    $name = BrandValidator::CONFIG;
    // Bayberry holds the rules, and this check runs before the import installs
    // it. The status report covers the brand that such an import brings.
    if (in_array('bayberry', $importer->getExtensionChangelist('theme', 'install'), TRUE)) {
      return;
    }
    if (in_array($name, $changes->getChangelist('delete'), TRUE)) {
      if (isset($source->read('core.extension')['theme']['bayberry'])) {
        $importer->logError('Cannot delete bayberry.settings while Bayberry remains installed.');
      }
      return;
    }
    if (!in_array($name, $changes->getChangelist('create'), TRUE) && !in_array($name, $changes->getChangelist('update'), TRUE)) {
      return;
    }
    foreach ($this->validator->validate($source->read($name) ?: []) as $error) {
      $importer->logError($name . ' — ' . $error);
    }
  }

}
