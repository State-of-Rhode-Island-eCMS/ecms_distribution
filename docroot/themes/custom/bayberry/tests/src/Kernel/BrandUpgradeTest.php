<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\Core\Config\ConfigImporterFactory;
use Drupal\Core\Config\StorageComparer;
use Drupal\ecms_brand\Plugin\ConfigAction\CheckBrandTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests upgrades and the prerequisites for changing an existing brand.
 */
#[CoversClass(CheckBrandTarget::class)]
#[Group('bayberry')]
class BrandUpgradeTest extends BayberryKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('ecms_brand', 'install');
  }

  /**
   * A four-choice site's checkpoint must survive a later recipe failure.
   */
  public function testUpgradeAndRollback(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $this->config('bayberry.settings')
      ->set('palette', 'governor')
      ->set('logo.path', 'public://agency.svg')
      ->clear('card_style')
      ->clear('icon_style')
      ->clear('footer_edge')
      ->save();
    ecms_brand_update_11401();
    $before = $this->config('bayberry.settings')->getRawData();
    $this->assertSame('governor', $before['palette']);
    $this->assertSame('public://agency.svg', $before['logo']['path']);
    $this->assertSame('accent', $before['card_style']);
    $this->assertSame('disc', $before['icon_style']);
    $this->assertSame('none', $before['footer_edge']);

    // Use the same validated checkpoint import as core's recipe command.
    $checkpoints = $this->container->get('config.storage.checkpoint');
    $checkpoint = $checkpoints->checkpoint('Before rebranding');
    $recipe = Yaml::decode(file_get_contents(dirname(__DIR__, 3) . '/recipes/bayberry_governor_inaugural/recipe.yml'));
    $actions = $this->container->get('plugin.manager.config_action');
    foreach ($recipe['config']['actions']['bayberry.settings'] as $action => $values) {
      $actions->applyAction($action, 'bayberry.settings', $values);
    }
    $this->assertSame('governor_inaugural', $this->config('bayberry.settings')->get('palette'));
    $checkpoints->setCheckpointToReadFrom($checkpoint);
    $comparer = new StorageComparer($checkpoints, $this->container->get('config.storage'));
    $comparer->reset();
    $this->container->get(ConfigImporterFactory::class)->get($comparer)->import();
    $this->assertEquals($before, $this->config('bayberry.settings')->getRawData());
  }

  /**
   * Preserve the old combined treatment, and any explicit site choices.
   */
  public function testExistingStyles(): void {
    $this->config('bayberry.settings')
      ->set('card_style', 'outline')
      ->set('footer_edge', 'wave')
      ->clear('icon_style')
      ->save();
    ecms_brand_update_11401();
    $this->assertSame('plain', $this->config('bayberry.settings')->get('icon_style'));
    $this->assertSame('wave', $this->config('bayberry.settings')->get('footer_edge'));
    $this->config('bayberry.settings')->set('icon_style', 'disc')->save();
    $before = $this->config('bayberry.settings')->getRawData();
    ecms_brand_update_11401();
    $this->assertSame($before, $this->config('bayberry.settings')->getRawData());
    $this->config('bayberry.settings')->delete();
    ecms_brand_update_11401();
    $this->assertTrue($this->config('bayberry.settings')->isNew());
  }

  /**
   * Reject missing or repurposed sections and unimportable checkpoints.
   */
  public function testBrandTarget(): void {
    $recipes = dirname(__DIR__, 3) . '/recipes';
    $name = 'canvas.page_variant.governor';
    $template = Yaml::decode(file_get_contents("$recipes/bayberry_governor_page_template/config/$name.yml"));
    $check = Yaml::decode(file_get_contents("$recipes/bayberry_governor_brand_check/recipe.yml"));
    $target = $check['config']['actions'][$name]['checkBayberryBrandTarget'];
    $action = $this->container->get('plugin.manager.config_action')->createInstance('checkBayberryBrandTarget');
    // Use the real stored tree without installing Canvas in the kernel test.
    $this->container->get('config.storage')->write($name, $template);
    $action->apply($name, $target);
    foreach (['uuid', 'component_id', 'anchor_id'] as $key) {
      try {
        $action->apply($name, [$key => 'missing'] + $target);
        $this->fail("Unexpected $key should stop the recipe.");
      }
      catch (ConfigActionException $e) {
        $this->assertStringContainsString($name, $e->getMessage());
      }
    }
    $this->assertSame($template, $this->container->get('config.storage')->read($name));
    $this->config('bayberry.settings')->clear('icon_style')->save();
    $this->expectException(ConfigActionException::class);
    $this->expectExceptionMessage('icon_style');
    $action->apply($name, $target);
  }

}
