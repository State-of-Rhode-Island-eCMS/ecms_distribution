<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\Plugin\ConfigAction;

use Drupal\Core\Config\Action\Attribute\ConfigAction;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\Core\Config\Action\ConfigActionPluginInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ecms_brand\BrandValidator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Checks the rollback brand and template target before installing new tokens.
 */
#[ConfigAction(
  id: 'checkBayberryBrandTarget',
  admin_label: new TranslatableMarkup('Check Bayberry brand target'),
)]
final class CheckBrandTarget implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly BrandValidator $validator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($container->get('config.factory'), $container->get(BrandValidator::class));
  }

  /**
   * {@inheritdoc}
   */
  public function apply(string $configName, mixed $value): void {
    if (!str_starts_with($configName, 'canvas.page_variant.') || !is_array($value)) {
      throw new ConfigActionException('checkBayberryBrandTarget requires a page template and component details.');
    }
    // Drupal restores a recipe checkpoint through a validated config import.
    $settings = $this->configFactory->get(BrandValidator::CONFIG)->getRawData();
    $errors = $this->validator->validate($settings);
    if ($errors) {
      throw new ConfigActionException('Run database updates and repair the saved Bayberry brand before applying this recipe. ' . implode(' ', $errors));
    }

    // Use stored values, as the later setProperties action will. A missing
    // component would otherwise turn into a partial tree item with no UUID.
    $template = $this->configFactory->get($configName)->getRawData();
    $uuid = $value['uuid'] ?? NULL;
    $item = is_string($uuid) ? ($template['component_tree'][$uuid] ?? NULL) : NULL;
    if (!isset($item['uuid'], $item['component_id'], $item['inputs']['anchor_id'])
      || $item['uuid'] !== $uuid
      || $item['component_id'] !== ($value['component_id'] ?? NULL)
      || $item['inputs']['anchor_id'] !== ($value['anchor_id'] ?? NULL)) {
      throw new ConfigActionException("Review the target section in $configName. Its UUID, component or anchor does not match the brand recipe.");
    }
  }

}
