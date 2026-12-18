<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_fillout\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\ecms_fillout\Plugin\Field\FieldWidget\FilloutIdWidget;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Fillout media type from the ecms_fillout_media recipe.
 *
 * Kernel tests need a database. Run with SIMPLETEST_DB set, for example in
 * DDEV:
 *
 * @code
 * ddev exec 'SIMPLETEST_DB=mysql://db:db@db/db vendor/bin/phpunit \
 *   -c docroot/core docroot/modules/custom/ecms_fillout/tests/src/Kernel'
 * @endcode
 */
#[Group('ecms_fillout')]
#[RunTestsInSeparateProcesses]
class FilloutMediaTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    $recipe = Recipe::createFromDirectory($this->root . '/../recipes/ecms_fillout_media');
    RecipeRunner::processRecipe($recipe);
  }

  /**
   * Tests saving, showing and placing a Fillout form.
   */
  public function testFilloutMedia(): void {
    // User 1 bypasses access checks, so the test user must not be user 1.
    $this->createUser();
    $this->setUpCurrentUser([], ['view media']);

    // The recipe grants the Bayberry roles the media permissions.
    $role = $this->container->get('entity_type.manager')->getStorage('user_role')->load('content_author');
    $this->assertTrue($role->hasPermission('create fillout media'));
    $this->assertFalse($role->hasPermission('delete any fillout media'));

    // A share link is valid and only the ID is stored.
    $media = Media::create([
      'bundle' => 'fillout',
      'name' => 'Share an idea',
      'field_media_fillout_id' => 'https://forms.fillout.com/t/x436s91EDzus?ref=x',
    ]);
    $this->assertCount(0, $media->validate());
    $media->save();
    $this->assertSame('x436s91EDzus', $media->get('field_media_fillout_id')->value);

    // Text without a form ID is not valid.
    $bad = Media::create([
      'bundle' => 'fillout',
      'name' => 'Bad',
      'field_media_fillout_id' => 'https://example.com/form',
    ]);
    $violations = $bad->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('field_media_fillout_id', $violations[0]->getPropertyPath());

    // Embed code can be longer than the field's 255 characters. The form
    // widget accepts it and keeps only the ID, before validation.
    $embed_code = '<div style="width:100%;height:500px;" data-fillout-embed-type="standard" data-fillout-inherit-parameters data-fillout-dynamic-resize data-fillout-domain="forms.example.gov" data-fillout-button-text="Share your idea with the Office of the Governor" data-fillout-id="x436s91EDzus"></div><script src="https://server.fillout.com/embed/v1/"></script>';
    $this->assertGreaterThan(255, strlen($embed_code));
    $long = Media::create([
      'bundle' => 'fillout',
      'name' => 'Long embed code',
      'field_media_fillout_id' => $embed_code,
    ]);
    $this->assertGreaterThan(0, count($long->validate()), 'Embed code over 255 characters fails without the widget.');
    $form_display = $this->container->get('entity_display.repository')->getFormDisplay('media', 'fillout');
    $widget = $form_display->getRenderer('field_media_fillout_id');
    $this->assertInstanceOf(FilloutIdWidget::class, $widget);
    $form = $this->container->get('entity.form_builder')->getForm($long);
    $this->assertSame(FilloutIdWidget::MAX_INPUT_LENGTH, $form['field_media_fillout_id']['widget'][0]['value']['#maxlength']);
    $values = $widget->massageFormValues([['value' => $embed_code]], [], new FormState());
    $this->assertSame([['value' => 'x436s91EDzus']], $values);
    $long->set('field_media_fillout_id', $values);
    $this->assertCount(0, $long->validate());
    // Text without an ID is kept, so validation reports it.
    $this->assertSame([['value' => 'not a form']], $widget->massageFormValues([['value' => 'not a form']], [], new FormState()));

    // The default view display renders the embed and its library.
    $build = $this->container->get('entity_type.manager')->getViewBuilder('media')->view($media);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('data-fillout-id="x436s91EDzus"', $html);
    $this->assertStringContainsString('data-fillout-embed-type="standard"', $html);
    $this->assertStringContainsString('data-fillout-dynamic-resize', $html);
    $this->assertStringContainsString('data-fillout-inherit-parameters', $html);
    $this->assertStringContainsString('data-fillout-ecms-title="Share an idea"', $html);
    $this->assertContains('ecms_fillout/embed', $build['#attached']['library']);

    // A block for a media item that does not exist yet renders nothing. Its
    // output is cleared when any media item is created.
    $missing = $this->container->get('plugin.manager.block')->createInstance('ecms_fillout_form', [
      'media' => '8f1f6a3c-5d1e-4c2b-9b8a-0e7d6c5b4a39',
    ]);
    $missing_build = $missing->build();
    $this->assertArrayNotHasKey('#theme', $missing_build);
    $this->assertContains('media_list', $missing_build['#cache']['tags']);

    // The block shows the media item it references by UUID.
    $block = $this->container->get('plugin.manager.block')->createInstance('ecms_fillout_form', [
      'media' => $media->uuid(),
      'height' => 320,
      'extra_room' => 340,
    ]);
    $block_build = $block->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($block_build);
    $this->assertStringContainsString('data-fillout-id="x436s91EDzus"', $html);
    $this->assertStringContainsString('style="width:100%;height:320px"', $html);
    $this->assertStringContainsString('data-ecms-fillout-room="340"', $html);
    $this->assertStringContainsString('data-fillout-ecms-title="Share an idea"', $html);
    $this->assertContains('media:' . $media->id(), $block_build['#cache']['tags']);

    // Default block settings pass the strict config schema Canvas requires.
    $typed_config = $this->container->get('config.typed');
    $definition = $typed_config->createFromNameAndData('block.settings.ecms_fillout_form', $block->getConfiguration() + ['label_display' => '0']);
    $this->assertCount(0, $definition->validate());

    // An unpublished form is hidden from people who cannot see it.
    $media->setUnpublished()->save();
    $this->container->get('entity_type.manager')->getAccessControlHandler('media')->resetCache();
    $this->assertSame([], array_intersect_key($block->build(), ['#theme' => TRUE]));
  }

}
