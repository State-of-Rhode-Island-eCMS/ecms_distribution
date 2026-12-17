<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * Installs Bayberry, so its hook classes are in the container.
 */
abstract class BayberryKernelTestBase extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'ecms_brand'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['bayberry']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
  }

  /**
   * Gets a hook class from the container, as Drupal calls it.
   *
   * @param class-string<T> $class
   *   The hook class.
   *
   * @return T
   *   The hook class, with its services.
   *
   * @template T of object
   */
  protected function hooks(string $class): object {
    return \Drupal::getContainer()->get($class);
  }

}
