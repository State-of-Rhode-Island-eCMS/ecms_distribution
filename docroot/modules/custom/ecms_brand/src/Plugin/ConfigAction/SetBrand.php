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
 * Applies complete or partial Bayberry brand choices in one validated save.
 */
#[ConfigAction(
  id: 'setBayberryBrand',
  admin_label: new TranslatableMarkup('Set Bayberry brand choices'),
)]
final class SetBrand implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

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
    if ($configName !== BrandValidator::CONFIG || !is_array($value) || array_is_list($value)) {
      throw new ConfigActionException('setBayberryBrand requires a mapping of choices for bayberry.settings.');
    }
    $config = $this->configFactory->getEditable($configName);
    if ($config->isNew()) {
      throw new ConfigActionException('Install Bayberry before applying setBayberryBrand.');
    }
    $candidate = array_replace($config->getRawData(), $value);
    $errors = $this->validator->validate($candidate, array_keys($value));
    if ($errors) {
      throw new ConfigActionException($configName . ' — ' . implode(' ', $errors));
    }
    if ($candidate !== $config->getRawData()) {
      $config->setData($candidate)->save();
    }
  }

}
