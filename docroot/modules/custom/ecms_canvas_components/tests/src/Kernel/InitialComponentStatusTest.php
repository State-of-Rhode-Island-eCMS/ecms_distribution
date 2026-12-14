<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_canvas_components\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\canvas\Entity\Component;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\ecms_canvas_components\Event\InitialComponentStatusEvent;
use Drupal\ecms_canvas_components\EventSubscriber\BlockContentTypeSubscriber;
use Drupal\ecms_canvas_components\Hook\ComponentHooks;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests switching on the Canvas components of flagged content block types.
 */
#[CoversClass(ComponentHooks::class)]
#[CoversClass(BlockContentTypeSubscriber::class)]
#[CoversClass(InitialComponentStatusEvent::class)]
#[Group('ecms_canvas_components')]
#[RunTestsInSeparateProcesses]
final class InitialComponentStatusTest extends CanvasKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Installed after Canvas, as on a site: block_content's block deriver
    // queries its table, which must exist before Canvas discovers blocks.
    $this->container->get(ModuleInstallerInterface::class)->install(['ecms_canvas_components']);

    $flagged = BlockContentType::create(['id' => 'office_hours', 'label' => 'Office hours']);
    $flagged->setThirdPartySetting('ecms_canvas_components', 'enable_component', TRUE);
    $flagged->save();
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic'])->save();
  }

  /**
   * Tests the component status of new blocks, flagged and not.
   */
  public function testNewBlockComponents(): void {
    $flagged = $this->createBlock('office_hours');
    $this->assertTrue($this->component($flagged)->status(), 'A flagged type switches the component on.');

    $plain = $this->createBlock('basic');
    $this->assertFalse($this->component($plain)->status(), 'Canvas switches other content block components off.');
  }

  /**
   * Tests that a component switched off later stays off.
   */
  public function testExistingComponentKeepsItsStatus(): void {
    $block = $this->createBlock('office_hours');
    $this->component($block)->disable()->save();

    $block->set('info', 'Renamed')->save();
    $this->container->get('plugin.manager.block')->clearCachedDefinitions();
    $this->assertFalse($this->component($block)->status());
  }

  /**
   * Tests that a config import keeps the imported status.
   */
  public function testImportKeepsImportedStatus(): void {
    $block = $this->createBlock('office_hours');
    $component = $this->component($block);
    $name = $component->getConfigDependencyName();
    $data = ['status' => FALSE] + $this->config($name)->getRawData();
    $component->delete();

    // As a config import creates a component that the site does not have yet.
    $import = $this->container->get('config.factory')->getEditable($name)->setData($data);
    $this->container->get('entity_type.manager')->getStorage('component')->importCreate($name, $import, $import);
    $this->assertFalse($this->component($block)->status(), 'The imported status is kept.');
  }

  /**
   * Creates a reusable content block of the given type.
   */
  private function createBlock(string $type): BlockContent {
    $block = BlockContent::create(['type' => $type, 'info' => $type, 'reusable' => TRUE]);
    $block->save();
    return $block;
  }

  /**
   * Loads the Canvas component of a content block.
   */
  private function component(BlockContent $block): Component {
    $component = Component::load('block.block_content.' . $block->uuid());
    $this->assertNotNull($component);
    return $component;
  }

}
