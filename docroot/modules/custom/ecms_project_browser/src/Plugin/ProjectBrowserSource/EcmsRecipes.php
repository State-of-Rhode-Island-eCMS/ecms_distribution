<?php

declare(strict_types=1);

namespace Drupal\ecms_project_browser\Plugin\ProjectBrowserSource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\project_browser\Attribute\ProjectBrowserSource;
use Drupal\project_browser\Plugin\ProjectBrowserSourceBase;
use Drupal\project_browser\Plugin\ProjectBrowserSourceInterface;
use Drupal\project_browser\Plugin\ProjectBrowserSourceManager;
use Drupal\project_browser\ProjectBrowser\Project;
use Drupal\project_browser\ProjectBrowser\ProjectsResultsPage;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists only the eCMS recipes that are in the code base.
 *
 * The core "recipes" source also lists every core recipe, and it cannot be
 * extended. This source wraps it and keeps the recipes whose Composer package
 * name starts with self::PACKAGE_PREFIX.
 */
#[ProjectBrowserSource(
  id: 'ecms_recipes',
  label: new TranslatableMarkup('eCMS recipes'),
  description: new TranslatableMarkup('eCMS recipes available in the local code base'),
  local_task: [
    'weight' => 0,
  ],
)]
final class EcmsRecipes extends ProjectBrowserSourceBase {

  /**
   * The Composer package name prefix of eCMS catalog recipes.
   */
  public const PACKAGE_PREFIX = 'rhodeislandecms/ecms_';

  /**
   * The ID of the wrapped source plugin.
   */
  public const INNER_SOURCE = 'recipes';

  /**
   * Constructs an EcmsRecipes source.
   *
   * @param \Drupal\project_browser\Plugin\ProjectBrowserSourceInterface $inner
   *   The core recipes source.
   * @param mixed ...$arguments
   *   The plugin configuration, ID and definition.
   */
  public function __construct(
    private readonly ProjectBrowserSourceInterface $inner,
    mixed ...$arguments,
  ) {
    parent::__construct(...$arguments);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $manager = $container->get(ProjectBrowserSourceManager::class);
    // Pass an empty configuration. The display order is applied here.
    $inner = $manager->createInstance(self::INNER_SOURCE, []);
    return new static($inner, $configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'order' => [],
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function getFilterDefinitions(): array {
    return $this->inner->getFilterDefinitions();
  }

  /**
   * {@inheritdoc}
   */
  public function getSortOptions(): array {
    return [
      'a_z' => $this->t('A-Z'),
      'z_a' => $this->t('Z-A'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getProjects(array $query = []): ProjectsResultsPage {
    // Get every match from the inner source. Paging happens after the filter,
    // so the totals count only eCMS recipes.
    $inner_query = $query;
    unset($inner_query['page'], $inner_query['limit']);
    $results = $this->inner->getProjects($inner_query);

    $projects = array_values(array_filter(
      $results->list,
      static fn (Project $project): bool => str_starts_with($project->packageName, self::PACKAGE_PREFIX),
    ));
    $total = count($projects);

    $order = $this->getConfiguration()['order'];
    if ($order) {
      $positions = array_flip($order);
      usort($projects, static fn (Project $a, Project $b): int => ($positions[$a->id] ?? PHP_INT_MAX) <=> ($positions[$b->id] ?? PHP_INT_MAX));
    }

    if (array_key_exists('page', $query) && !empty($query['limit'])) {
      $projects = array_slice($projects, (int) $query['page'] * (int) $query['limit'], (int) $query['limit']);
    }

    return $this->createResultsPage($projects, $total, $results->error);
  }

}
