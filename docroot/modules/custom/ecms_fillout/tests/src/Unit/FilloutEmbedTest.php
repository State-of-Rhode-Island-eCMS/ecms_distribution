<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_fillout\Unit;

use Drupal\ecms_fillout\FilloutEmbed;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Fillout embed markup.
 */
#[CoversClass(FilloutEmbed::class)]
#[Group('ecms_fillout')]
class FilloutEmbedTest extends UnitTestCase {

  /**
   * Tests an embed that resizes to fit the form.
   */
  public function testDynamicResize(): void {
    $attributes = FilloutEmbed::build('mt7vka5a7bus', 600, 340)['#embed_attributes']->toArray();
    // Fillout's iframe is 100% of the div's height, so the div has a height,
    // not only a min-height.
    $this->assertSame('width:100%;height:600px', $attributes['style']);
    $this->assertSame('mt7vka5a7bus', $attributes['data-fillout-id']);
    $this->assertSame('standard', $attributes['data-fillout-embed-type']);
    $this->assertArrayHasKey('data-fillout-dynamic-resize', $attributes);
    $this->assertArrayHasKey('data-fillout-inherit-parameters', $attributes);
    $this->assertSame('340', $attributes['data-ecms-fillout-room']);
    // Without a title, Fillout's form ID title stays.
    $this->assertArrayNotHasKey('data-fillout-ecms-title', $attributes);
  }

  /**
   * Tests an embed with a title for its iframe.
   */
  public function testTitle(): void {
    $attributes = FilloutEmbed::build('mt7vka5a7bus', title: ' Share an idea ')['#embed_attributes']->toArray();
    // Fillout sends data attributes outside data-fillout-* to the form as
    // query parameters, so the title keeps that prefix.
    $this->assertSame('Share an idea', $attributes['data-fillout-ecms-title']);
    $blank = FilloutEmbed::build('mt7vka5a7bus', title: '  ')['#embed_attributes']->toArray();
    $this->assertArrayNotHasKey('data-fillout-ecms-title', $blank);
  }

  /**
   * Tests an embed with a fixed height.
   */
  public function testFixedHeight(): void {
    $attributes = FilloutEmbed::build('mt7vka5a7bus', 450, 340, FALSE, FALSE)['#embed_attributes']->toArray();
    $this->assertSame('width:100%;height:450px', $attributes['style']);
    $this->assertArrayNotHasKey('data-fillout-dynamic-resize', $attributes);
    $this->assertArrayNotHasKey('data-fillout-inherit-parameters', $attributes);
    // Extra space adjusts the heights that resizing sets, so it has no use
    // here.
    $this->assertArrayNotHasKey('data-ecms-fillout-room', $attributes);
  }

}
