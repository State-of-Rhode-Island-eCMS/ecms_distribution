<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\NewsHooks;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests handing News items and the News filter to Bayberry's components.
 */
#[CoversClass(NewsHooks::class)]
#[Group('bayberry')]
class NewsHooksTest extends BayberryKernelTestBase {

  use EntityReferenceFieldCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'taxonomy',
    'views',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    NodeType::create(['type' => 'news', 'name' => 'News'])->save();
    Vocabulary::create(['vid' => 'news_type', 'name' => 'News type'])->save();
    $this->createEntityReferenceField('node', 'news', 'field_news_type', 'Type', 'taxonomy_term', 'default', ['target_bundles' => ['news_type' => 'news_type']]);
    FieldStorageConfig::create([
      'field_name' => 'field_news_summary',
      'entity_type' => 'node',
      'type' => 'string_long',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_news_summary',
      'entity_type' => 'node',
      'bundle' => 'news',
    ])->save();
  }

  /**
   * Tests the teaser data and the type's cache tag.
   */
  public function testPreprocessNode(): void {
    $type = Term::create(['vid' => 'news_type', 'name' => 'Press release']);
    $type->save();
    $node = Node::create([
      'type' => 'news',
      'title' => 'The Governor signs a bill',
      'field_news_type' => $type,
      'field_news_summary' => 'A short summary.',
    ]);

    $variables = ['node' => $node, 'view_mode' => 'teaser', 'url' => '/news/bill'];
    $this->hooks(NewsHooks::class)->preprocessNode($variables);
    $this->assertSame([
      'title' => 'The Governor signs a bill',
      'url' => '/news/bill',
      // The News recipe adds field_news_date. Without it the date is empty.
      'date' => NULL,
      'type' => 'Press release',
      'summary' => 'A short summary.',
    ], $variables['news_teaser']);
    $this->assertContains('taxonomy_term:' . $type->id(), $variables['#cache']['tags']);

    // Other view modes and bundles are left alone.
    $variables = ['node' => $node, 'view_mode' => 'full', 'url' => '/news/bill'];
    $this->hooks(NewsHooks::class)->preprocessNode($variables);
    $this->assertArrayNotHasKey('news_teaser', $variables);
  }

  /**
   * Tests the label and cache tag of the News list's Type filter.
   */
  public function testFormViewsExposedFormAlter(): void {
    $hooks = $this->hooks(NewsHooks::class);
    $form_state = new FormState();
    $form_state->set('view', $this->view('news'));

    $form = ['type' => ['#options' => ['All' => '- Any -', 1 => 'Press release']]];
    $hooks->formViewsExposedFormAlter($form, $form_state);
    $this->assertSame('All types', (string) $form['type']['#options']['All']);
    $this->assertContains('taxonomy_term_list:news_type', $form['#cache']['tags']);

    // Another view's form is left alone.
    $form_state->set('view', $this->view('other'));
    $form = ['type' => ['#options' => ['All' => '- Any -']]];
    $hooks->formViewsExposedFormAlter($form, $form_state);
    $this->assertSame(['type' => ['#options' => ['All' => '- Any -']]], $form);
  }

  /**
   * Creates a view with the given ID.
   */
  protected function view(string $id): ViewExecutable {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn($id);
    return $view;
  }

}
