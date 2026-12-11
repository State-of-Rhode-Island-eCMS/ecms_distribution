<?php

/**
 * @file
 * PHPUnit bootstrap for the distribution.
 *
 * Core's bootstrap maps each extension name to one directory. When a module
 * exists in docroot/modules/custom and in a profile, it picks the profile
 * copy. Drupal itself loads the docroot/modules/custom copy, so register those
 * directories first.
 */

declare(strict_types=1);

require __DIR__ . '/../docroot/core/tests/bootstrap.php';

/** @var \Composer\Autoload\ClassLoader $loader */
$loader = require __DIR__ . '/../vendor/autoload.php';

foreach (glob(__DIR__ . '/../docroot/modules/custom/*/*.info.yml') as $info_file) {
  $dir = dirname($info_file);
  $name = basename($info_file, '.info.yml');
  if (is_dir("$dir/src")) {
    $loader->addPsr4("Drupal\\$name\\", realpath("$dir/src"), TRUE);
  }
  if (is_dir("$dir/tests/src")) {
    $loader->addPsr4("Drupal\\Tests\\$name\\", realpath("$dir/tests/src"), TRUE);
  }
}
