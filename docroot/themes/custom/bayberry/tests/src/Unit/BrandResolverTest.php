<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Unit;

use Drupal\bayberry\BrandResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the site's choices independently of Drupal configuration and hooks.
 */
#[CoversClass(BrandResolver::class)]
#[Group('bayberry')]
class BrandResolverTest extends UnitTestCase {

  /**
   * Tests that defaults and every available choice resolve as offered.
   */
  public function testChoices(): void {
    $resolver = new BrandResolver();
    $this->assertSame(BrandResolver::DEFAULTS, $resolver->resolve([]));
    $choices = $resolver->choices();
    $this->assertSame([], $resolver->validate(BrandResolver::DEFAULTS));
    $this->assertSame(array_keys(BrandResolver::DEFAULTS), array_keys($choices));
    $this->assertContains('governor', $choices['palette']);
    $this->assertContains('barlow_semi_condensed', $choices['font_display']);
    $this->assertNotContains('barlow_semi_condensed', $choices['font_body']);
    $this->assertArrayHasKey(BrandResolver::SCRIPT_FONT, $resolver->fonts());
    foreach ($choices as $key => $values) {
      $this->assertContains(BrandResolver::DEFAULTS[$key], $values);
      foreach ($values as $value) {
        $this->assertSame($value, $resolver->resolve([$key => $value])[$key]);
        $this->assertSame([], $resolver->validate([$key => $value] + BrandResolver::DEFAULTS));
      }
    }
  }

  /**
   * Reports every missing or invalid choice while ignoring core settings.
   */
  public function testValidation(): void {
    $resolver = new BrandResolver();
    $this->assertSame($resolver->choices(), $resolver->validate([]));
    $this->assertSame($resolver->choices(), $resolver->validate([
      'palette' => 'governer',
      'font_display' => 'allura',
      'font_body' => 'barlow_semi_condensed',
      'heading_case' => 'lowercase',
      'card_style' => 'shadow',
      'icon_style' => 'raised',
      'footer_edge' => 'zigzag',
    ]));
    $this->assertSame($resolver->choices(), $resolver->validate([
      'palette' => TRUE,
      'font_display' => ['system'],
      'font_body' => NULL,
      'heading_case' => 0,
      'card_style' => FALSE,
      'icon_style' => [],
      'footer_edge' => ['wave'],
    ]));
    $this->assertSame([], $resolver->validate([
      'palette' => 'governor',
      'font_display' => 'roboto_slab',
      'font_body' => 'work_sans',
      'heading_case' => 'uppercase',
      'card_style' => 'outline',
      'icon_style' => 'plain',
      'footer_edge' => 'wave',
      'logo' => ['use_default' => TRUE],
    ]));
  }

  /**
   * Tests missing, malformed and unrelated settings on the same resolver.
   */
  public function testFallbacks(): void {
    $resolver = new BrandResolver();
    $this->assertSame(BrandResolver::DEFAULTS, $resolver->resolve([
      'palette' => '../governor',
      'font_display' => 'allura',
      'font_body' => 'barlow_semi_condensed',
      'heading_case' => 'lowercase',
      'card_style' => '../outline',
      'icon_style' => '../disc',
      'footer_edge' => 'zigzag',
      'font_script' => 'system',
      'logo' => ['use_default' => TRUE],
    ]));
    $this->assertSame(BrandResolver::DEFAULTS, $resolver->resolve([
      'palette' => TRUE,
      'font_display' => ['work_sans'],
      'font_body' => NULL,
      'heading_case' => 0,
      'card_style' => FALSE,
      'icon_style' => [],
      'footer_edge' => ['wave'],
    ]));

    // A valid palette and body font survive a removed heading font.
    $brand = $resolver->resolve([
      'palette' => 'governor',
      'font_display' => 'removed',
      'font_body' => 'work_sans',
    ]);
    $this->assertSame([
      'palette' => 'governor',
      'font_display' => 'system',
      'font_body' => 'work_sans',
      'heading_case' => 'none',
      'card_style' => 'accent',
      'icon_style' => 'disc',
      'footer_edge' => 'none',
    ], $brand);
    $this->assertSame(BrandResolver::DEFAULTS, $resolver->resolve([]));
  }

}
