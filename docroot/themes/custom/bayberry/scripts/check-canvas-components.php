<?php

/**
 * @file
 * Checks that Canvas accepted every Bayberry component.
 *
 * Run it with "drush php:script" and this file's path from the Drupal root.
 *
 * It fails when a component in components/ has no Canvas entry, is turned off,
 * or is stored in a way that does not pass config validation. The last case
 * is silent on a running site and only surfaces when a recipe next touches the
 * component, so check after adding or changing a component definition.
 */

declare(strict_types=1);

$storage = \Drupal::entityTypeManager()->getStorage('component');
$theme_path = \Drupal::service('extension.list.theme')->getPath('bayberry');
$problems = [];
$checked = 0;

foreach (glob($theme_path . '/components/*/*.component.yml') as $file) {
  $name = basename($file, '.component.yml');
  $definition = \Drupal::service('plugin.manager.sdc')->getDefinition("bayberry:$name");
  // Components marked noUi are for templates only and never reach Canvas.
  if (!empty($definition['noUi'])) {
    continue;
  }
  $checked++;
  $component = $storage->load("sdc.bayberry.$name");
  if (!$component) {
    $problems[] = "$name: Canvas has no entry for it. See /admin/appearance/component/status for the reason.";
    continue;
  }
  if (!$component->status()) {
    $problems[] = "$name: turned off in Canvas.";
  }
  foreach ($component->getTypedData()->validate() as $violation) {
    $problems[] = "$name: " . $violation->getPropertyPath() . ': ' . $violation->getMessage();
  }
}

if ($problems) {
  fwrite(STDERR, "Canvas component problems:\n - " . implode("\n - ", $problems) . "\n");
  exit(1);
}
print "Canvas accepted all $checked Bayberry components.\n";
