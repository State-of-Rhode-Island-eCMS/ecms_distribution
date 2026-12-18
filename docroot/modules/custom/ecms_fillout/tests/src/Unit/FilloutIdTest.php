<?php

declare(strict_types=1);

namespace Drupal\Tests\ecms_fillout\Unit;

use Drupal\ecms_fillout\Plugin\media\Source\Fillout;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading a Fillout form ID from editor input.
 */
#[CoversClass(Fillout::class)]
#[Group('ecms_fillout')]
class FilloutIdTest extends UnitTestCase {

  /**
   * Editor input and the form ID it holds.
   */
  public static function providerNormalizeId(): array {
    return [
      'bare ID' => ['x436s91EDzus', 'x436s91EDzus'],
      'bare ID with spaces' => ["  eKR97iGRbYus\n", 'eKR97iGRbYus'],
      'share link' => ['https://forms.fillout.com/t/uzzqLFEAoAus', 'uzzqLFEAoAus'],
      'share link with query' => ['https://forms.fillout.com/t/mt7vka5a7bus?ref=site', 'mt7vka5a7bus'],
      'share link with slash' => ['https://forms.fillout.com/t/2fQS7Kjtasus/', '2fQS7Kjtasus'],
      'subdomain link' => ['https://ri.fillout.com/t/2fQS7Kjtasus', '2fQS7Kjtasus'],
      'standard embed code' => [
        '<div style="width:100%;height:500px;" data-fillout-id="x436s91EDzus" data-fillout-embed-type="standard" data-fillout-inherit-parameters data-fillout-dynamic-resize></div><script src="https://server.fillout.com/embed/v1/"></script>',
        'x436s91EDzus',
      ],
      'iframe embed code' => [
        '<iframe src="https://forms.fillout.com/t/eKR97iGRbYus" style="width:100%"></iframe>',
        'eKR97iGRbYus',
      ],
      'empty' => ['', NULL],
      'NULL' => [NULL, NULL],
      'other site' => ['https://example.com/t/x436s91EDzus', NULL],
      'look-alike domain' => ['https://forms.fillout.com.example.com/t/x436s91EDzus', NULL],
      'text with spaces' => ['not a form', NULL],
      'script injection' => ['x436"><script>alert(1)</script>', NULL],
      'too short' => ['abc', NULL],
    ];
  }

  /**
   * Tests Fillout::normalizeId().
   */
  #[DataProvider('providerNormalizeId')]
  public function testNormalizeId(?string $input, ?string $expected): void {
    $this->assertSame($expected, Fillout::normalizeId($input));
  }

}
