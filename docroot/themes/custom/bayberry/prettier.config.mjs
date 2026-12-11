/**
 * Prettier formats the theme's CSS, JavaScript, YAML and Markdown.
 *
 * Twig is not formatted: the Twig plugin for Prettier cannot parse Drupal's
 * `<div{{ attributes }}>` idiom (checked December 2026). `drush twig:compile`
 * checks Twig syntax instead.
 */
export default {
  printWidth: 100,
};
