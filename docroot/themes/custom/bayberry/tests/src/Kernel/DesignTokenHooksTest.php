<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\DesignTokenHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests attaching design token overrides to the page.
 */
#[CoversClass(DesignTokenHooks::class)]
#[Group('bayberry')]
class DesignTokenHooksTest extends BayberryKernelTestBase {

  /**
   * Tests the page attachments with and without overrides.
   */
  public function testPageAttachmentsAlter(): void {
    $hooks = $this->hooks(DesignTokenHooks::class);

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    $this->assertArrayNotHasKey('#attached', $attachments);

    $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'bayberry_need_help_h2_max',
      'path' => 'text.h2-max',
      'type' => 'dimension',
      'scopes' => [
        '#need-help' => ['value' => 1.5, 'unit' => 'rem'],
      ],
    ])->save();

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    [$style, $key] = $attachments['#attached']['html_head'][0];
    $this->assertSame('bayberry_design_tokens', $key);
    $this->assertSame('style', $style['#tag']);
    $this->assertSame(['id' => 'bayberry-design-tokens'], $style['#attributes']);
    $css = (string) $style['#value'];
    $this->assertStringContainsString('#need-help', $css);
    // The variable the text-h2 utility reads.
    $this->assertStringContainsString('--text-h2-max', $css);
    $this->assertStringContainsString('1.5rem', $css);
    $this->assertStringNotContainsString('<', $css);
  }

}
