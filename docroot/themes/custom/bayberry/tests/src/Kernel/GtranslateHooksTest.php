<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\GtranslateHooks;
use Drupal\Component\Render\MarkupInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests handing the GTranslate block to the language-select component.
 */
#[CoversClass(GtranslateHooks::class)]
#[Group('bayberry')]
class GtranslateHooksTest extends BayberryKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block', 'gtranslate'];

  /**
   * Tests the variables passed to the component.
   */
  public function testPreprocessGtranslate(): void {
    // Only these keys: the module's default settings hold language_weights,
    // which its schema does not describe. A language that is off is "0".
    $this->config('gtranslate.settings')
      ->set('source_lang', 'en')
      ->set('languages', ['en' => 'en', 'es' => 'es', 'fr' => '0', 'pt-pt' => 'pt-pt'])
      ->save();

    $variables = ['gtranslate_html' => '<script>window.doGTranslate = () => {};</script>'];
    $this->hooks(GtranslateHooks::class)->preprocessGtranslate($variables);

    $this->assertSame('en', $variables['default_language']);
    $this->assertSame(['en', 'es', 'pt-pt'], $variables['enabled_languages']);
    $this->assertInstanceOf(MarkupInterface::class, $variables['widget']);
    $this->assertSame($variables['gtranslate_html'], (string) $variables['widget']);
    $this->assertContains('config:gtranslate.settings', $variables['#cache']['tags']);
  }

}
