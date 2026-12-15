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
      'id' => 'page_width',
      'path' => 'page-width',
      'type' => 'dimension',
      'scopes' => [
        ':root' => ['value' => 80, 'unit' => 'rem'],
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
    $this->assertStringContainsString(':root', $css);
    // The variable the page-width utility reads.
    $this->assertStringContainsString('--page-width', $css);
    $this->assertStringContainsString('80rem', $css);
    $this->assertStringNotContainsString('<', $css);
  }

}
