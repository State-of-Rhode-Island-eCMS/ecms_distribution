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

  /**
   * Tests that overriding one end of a fluid heading moves the line between.
   */
  public function testFluidHeadingFollowsAnOverride(): void {
    $override = function (string $id, string $path, int|float $value, string $unit = 'rem'): string {
      $this->container->get('entity_type.manager')->getStorage('design_token')->create([
        'id' => $id,
        'path' => $path,
        'type' => 'dimension',
        'scopes' => [':root' => ['value' => $value, 'unit' => $unit]],
      ])->save();
      $attachments = [];
      $this->hooks(DesignTokenHooks::class)->pageAttachmentsAlter($attachments);
      return (string) $attachments['#attached']['html_head'][0][0]['#value'];
    };

    // A size that isn't fluid needs no line.
    $this->assertStringNotContainsString('-fluid', $override('h3', 'text.h3', 2));

    // The default max is 4rem, so 640px sits halfway, at 56px. It was 52px
    // when the line still came from the default min.
    $css = $override('h1_min', 'text.h1-min', 3);
    $this->assertStringContainsString('--text-h1-min:3rem;', $css);
    $this->assertStringContainsString(':root{--text-h1-fluid:calc(2.5rem + 2.5vw);}', $css);
    $this->assertStringNotContainsString('--text-h2-fluid', $css);

    // With both ends overridden, the line joins the two new sizes.
    $css = $override('h1_max', 'text.h1-max', 80, 'px');
    $this->assertStringContainsString('--text-h1-fluid:calc(2rem + 5vw);', $css);

    // With only the max overridden, the default min (1.75rem) stays.
    $css = $override('h2_max', 'text.h2-max', 2.75);
    $this->assertStringContainsString('--text-h2-fluid:calc(1.25rem + 2.5vw);', $css);
  }

  /**
   * Tests a size with no unit, which core reads as px.
   */
  public function testFluidHeadingWithoutUnit(): void {
    $token = $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'h1_min',
      'path' => 'text.h1-min',
      'type' => 'dimension',
      'scopes' => [':root' => ['value' => 48]],
    ]);
    // A recipe or a config import saves the config as written. Any other save
    // fills in the unit.
    $token->setSyncing(TRUE)->save();

    $attachments = [];
    $this->hooks(DesignTokenHooks::class)->pageAttachmentsAlter($attachments);
    $css = (string) $attachments['#attached']['html_head'][0][0]['#value'];
    $this->assertStringContainsString('--text-h1-min:48px;', $css);
    $this->assertStringContainsString('--text-h1-fluid:calc(2.5rem + 2.5vw);', $css);
  }

  /**
   * Tests the line against the cases the build is tested with.
   */
  public function testFluidLineMatchesTheBuild(): void {
    $fixture = json_decode(file_get_contents(dirname(__DIR__, 2) . '/fixtures/fluid-type.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $size = static function (string $size): array {
      sscanf($size, '%f%s', $value, $unit);
      return ['value' => $value, 'unit' => $unit];
    };
    $this->assertNotEmpty($fixture['cases']);
    foreach ($fixture['cases'] as $case) {
      $this->assertSame($case['line'], DesignTokenHooks::fluidLine($size($case['min']), $size($case['max'])), $case['name']);
    }
  }

  /**
   * Tests that only declared tokens, at :root, are attached.
   */
  public function testUndeclaredOverridesAreDropped(): void {
    $declared = DesignTokenHooks::declared();
    $this->assertSame('dimension', $declared['spacing.section']);
    $this->assertSame('fontWeight', $declared['font-weight.extrabold']);
    $this->assertArrayNotHasKey('font.display', $declared);

    $storage = $this->container->get('entity_type.manager')->getStorage('design_token');
    // A font is the brand's choice, not a token.
    $storage->create([
      'id' => 'font_display',
      'path' => 'font.display',
      'type' => 'fontFamily',
      'scopes' => [':root' => ['Comic Sans MS']],
    ])->save();
    // A declared token, but for one part of the page.
    $storage->create([
      'id' => 'spacing_section',
      'path' => 'spacing.section',
      'type' => 'dimension',
      'scopes' => ['#need-help' => ['value' => 2, 'unit' => 'rem']],
    ])->save();
    // A fluid size with no value for any scope.
    $storage->create([
      'id' => 'h1_min',
      'path' => 'text.h1-min',
      'type' => 'dimension',
      'scopes' => [],
    ])->save();
    // A declared token with another type.
    $storage->create([
      'id' => 'prose_width',
      'path' => 'prose-width',
      'type' => 'fontWeight',
      'scopes' => [':root' => 900],
    ])->save();

    $attachments = [];
    $this->hooks(DesignTokenHooks::class)->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    $this->assertArrayNotHasKey('#attached', $attachments);
  }

}
