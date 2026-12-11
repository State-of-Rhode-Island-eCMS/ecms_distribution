<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_project_browser\Unit;

use Drupal\ecms_project_browser\Plugin\ProjectBrowserSource\EcmsRecipes;
use Drupal\project_browser\Plugin\ProjectBrowserSourceInterface;
use Drupal\project_browser\ProjectBrowser\Project;
use Drupal\project_browser\ProjectBrowser\ProjectsResultsPage;
use Drupal\project_browser\ProjectType;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the eCMS recipes Project Browser source.
 */
#[CoversClass(EcmsRecipes::class)]
#[Group('ecms_project_browser')]
class EcmsRecipesTest extends UnitTestCase {

  /**
   * Recipes returned by the mocked core recipes source, sorted by title.
   *
   * @var array<string, string>
   */
  private const INNER_RECIPES = [
    'administrator_role' => 'drupal/core',
    'bayberry_site' => 'rhodeislandecms/bayberry_site',
    'ecms_canvas_editing' => 'rhodeislandecms/ecms_canvas_editing',
    'ecms_sso' => 'rhodeislandecms/ecms_sso',
    'ecms_zeta' => 'rhodeislandecms/ecms_zeta',
    'other' => 'vendor/ecms_other',
    'standard' => 'drupal/core',
  ];

  /**
   * Creates the source with a mocked inner source.
   *
   * @param array $configuration
   *   The source configuration.
   * @param array|null $expected_inner_query
   *   The query the inner source must receive, or NULL to skip the check.
   */
  private function createSource(array $configuration = [], ?array $expected_inner_query = NULL): EcmsRecipes {
    $projects = [];
    foreach (self::INNER_RECIPES as $machine_name => $package_name) {
      $projects[] = new Project(
        logo: NULL,
        isCompatible: TRUE,
        machineName: $machine_name,
        body: [],
        title: $machine_name,
        packageName: $package_name,
        type: ProjectType::Recipe,
      );
    }

    $inner = $this->createMock(ProjectBrowserSourceInterface::class);
    $method = $inner->method('getProjects');
    if ($expected_inner_query !== NULL) {
      $method->with($expected_inner_query);
    }
    $method->willReturn(new ProjectsResultsPage(count($projects), $projects, 'Recipes', 'recipes'));

    $source = new EcmsRecipes($inner, $configuration, 'ecms_recipes', [
      'id' => 'ecms_recipes',
      'label' => 'eCMS recipes',
    ]);
    $source->setStringTranslation($this->getStringTranslationStub());
    return $source;
  }

  /**
   * Returns the machine names in a results page.
   */
  private function machineNames(ProjectsResultsPage $page): array {
    return array_map(static fn (Project $project): string => $project->machineName, $page->list);
  }

  /**
   * Tests that only eCMS recipes are listed.
   */
  public function testFiltersToEcmsRecipes(): void {
    $page = $this->createSource()->getProjects();

    $this->assertSame(['ecms_canvas_editing', 'ecms_sso', 'ecms_zeta'], $this->machineNames($page));
    $this->assertSame(3, $page->totalResults);
    $this->assertSame('ecms_recipes', $page->pluginId);
    $this->assertSame('eCMS recipes', $page->pluginLabel);
  }

  /**
   * Tests that paging applies after the filter.
   */
  public function testPagingAfterFilter(): void {
    $source = $this->createSource([], ['search' => 'e']);

    $first = $source->getProjects(['search' => 'e', 'page' => 0, 'limit' => 2]);
    $this->assertSame(['ecms_canvas_editing', 'ecms_sso'], $this->machineNames($first));
    $this->assertSame(3, $first->totalResults);

    $second = $source->getProjects(['search' => 'e', 'page' => 1, 'limit' => 2]);
    $this->assertSame(['ecms_zeta'], $this->machineNames($second));
    $this->assertSame(3, $second->totalResults);

    $third = $source->getProjects(['search' => 'e', 'page' => 2, 'limit' => 2]);
    $this->assertSame([], $this->machineNames($third));
  }

  /**
   * Tests the configured display order.
   */
  public function testOrder(): void {
    $source = $this->createSource([
      'order' => ['rhodeislandecms-ecms_sso-ecms_sso'],
    ]);

    $page = $source->getProjects();
    $this->assertSame(['ecms_sso', 'ecms_canvas_editing', 'ecms_zeta'], $this->machineNames($page));
  }

  /**
   * Tests the sort options.
   */
  public function testSortOptions(): void {
    $this->assertSame(['a_z', 'z_a'], array_keys($this->createSource()->getSortOptions()));
  }

}
