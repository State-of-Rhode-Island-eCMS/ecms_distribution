<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Unit;

use Drupal\bayberry\OfficeHours;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the conversion of Office Hours values for the office-hours component.
 */
#[CoversClass(OfficeHours::class)]
#[Group('bayberry')]
class OfficeHoursTest extends UnitTestCase {

  /**
   * The converter under test.
   */
  protected OfficeHours $officeHours;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $translation = $this->getStringTranslationStub();
    // DateHelper::weekDays() translates the day names through the container.
    $container = new ContainerBuilder();
    $container->set('string_translation', $translation);
    \Drupal::setContainer($container);
    $this->officeHours = new OfficeHours($translation);
  }

  /**
   * Tests converting a stored slot to minutes after midnight.
   */
  #[DataProvider('providerSlot')]
  public function testSlot(int|string|null $start, int|string|null $end, bool $all_day, ?array $expected): void {
    $this->assertSame($expected, $this->officeHours->slot($start, $end, $all_day));
  }

  /**
   * Data provider for testSlot().
   */
  public static function providerSlot(): array {
    return [
      'weekday' => [800, 1700, FALSE, ['open' => 480, 'close' => 1020]],
      'stored as strings' => ['0830', '1730', FALSE, ['open' => 510, 'close' => 1050]],
      'all day ignores the times' => [NULL, NULL, TRUE, ['open' => 0, 'close' => 1440]],
      'no start' => [NULL, 1700, FALSE, NULL],
      'empty end' => [800, '', FALSE, NULL],
      'ends at midnight, stored as 0' => [1800, 0, FALSE, ['open' => 1080, 'close' => 1440]],
      'ends at midnight, stored as 2400' => [1800, 2400, FALSE, ['open' => 1080, 'close' => 1440]],
      'runs past midnight' => [2200, 200, FALSE, ['open' => 1320, 'close' => 1560]],
      'equal start and end is 24 hours' => [900, 900, FALSE, ['open' => 540, 'close' => 1980]],
      'opens at midnight' => [0, 600, FALSE, ['open' => 0, 'close' => 360]],
    ];
  }

  /**
   * Tests formatting minutes after midnight as a time.
   */
  #[DataProvider('providerTime')]
  public function testTime(int $minutes, string $expected): void {
    $this->assertSame($expected, $this->officeHours->time($minutes));
  }

  /**
   * Data provider for testTime().
   */
  public static function providerTime(): array {
    return [
      'midnight' => [0, '12am'],
      'morning' => [480, '8am'],
      'half past' => [510, '8:30am'],
      'noon' => [720, '12pm'],
      'afternoon with minutes' => [1050, '5:30pm'],
      'midnight at the end of the day' => [1440, '12am'],
      'next day' => [1560, '2am'],
    ];
  }

  /**
   * Tests writing the weekly hours as a sentence.
   */
  #[DataProvider('providerSummary')]
  public function testSummary(array $week, string $expected): void {
    $this->assertSame($expected, $this->officeHours->summary($week));
  }

  /**
   * Data provider for testSummary().
   */
  public static function providerSummary(): array {
    $day = static fn (int $day, int $open = 480, int $close = 1020): array => [
      'day' => $day,
      'open' => $open,
      'close' => $close,
    ];
    return [
      'no hours' => [[], ''],
      'one day' => [[$day(3)], 'Open Wednesday, 8am to 5pm'],
      'two days' => [[$day(1), $day(2)], 'Open Monday and Tuesday, 8am to 5pm'],
      'Monday to Friday' => [
        [$day(1), $day(2), $day(3), $day(4), $day(5)],
        'Open Monday to Friday, 8am to 5pm',
      ],
      'a closed day splits the run' => [
        [$day(1), $day(2), $day(4), $day(5)],
        'Open Monday and Tuesday, 8am to 5pm; Thursday and Friday, 8am to 5pm',
      ],
      'different hours split the run' => [
        [$day(1), $day(2), $day(3), $day(4), $day(5, 480, 720)],
        'Open Monday to Thursday, 8am to 5pm; Friday, 8am to 12pm',
      ],
      'Sunday comes last' => [
        [$day(0, 600, 840), $day(6, 600, 840)],
        'Open Saturday and Sunday, 10am to 2pm',
      ],
      'two slots in a day' => [
        [$day(1, 480, 720), $day(1, 780, 1020)],
        'Open Monday, 8am to 12pm and 1pm to 5pm',
      ],
      'all day' => [[$day(6, 0, 1440)], 'Open Saturday, 24 hours'],
      'past midnight' => [[$day(5, 1320, 1560)], 'Open Friday, 10pm to 2am'],
    ];
  }

}
