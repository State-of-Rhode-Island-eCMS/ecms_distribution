<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\OfficeHoursHooks;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests handing an Office Hours field to the office-hours component.
 */
#[CoversClass(OfficeHoursHooks::class)]
#[Group('bayberry')]
class OfficeHoursHooksTest extends BayberryKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'datetime',
    'entity_test',
    'office_hours',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->config('system.date')->set('timezone.default', 'America/New_York')->save();

    FieldStorageConfig::create([
      'field_name' => 'field_office_hours',
      'entity_type' => 'entity_test',
      'type' => 'office_hours',
      'cardinality' => -1,
      'settings' => ['all_day' => TRUE, 'exceptions' => TRUE, 'cardinality_per_day' => 2],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_office_hours',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();

    // Sunday 20 December 2026, noon in Providence.
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(strtotime('2026-12-20 12:00 America/New_York'));
    \Drupal::getContainer()->set('datetime.time', $time);
  }

  /**
   * Tests the component data built from the field.
   */
  public function testPreprocessField(): void {
    $weekly = static fn (int $day, ?int $start, ?int $end, bool $all_day = FALSE): array => [
      'day' => $day,
      'starthours' => $start,
      'endhours' => $end,
      'all_day' => $all_day,
      'comment' => '',
    ];
    // An exception day is stored as midnight in the editor's time zone.
    $exception = static fn (string $date, string $zone, ?int $start, ?int $end, string $comment): array => [
      'day' => (new \DateTimeImmutable($date, new \DateTimeZone($zone)))->getTimestamp(),
      'starthours' => $start,
      'endhours' => $end,
      'all_day' => FALSE,
      'comment' => $comment,
    ];
    $entity = EntityTest::create([
      'field_office_hours' => [
        $weekly(1, 800, 1700),
        $weekly(2, 800, 1700),
        $weekly(6, NULL, NULL, TRUE),
        // Five days before the request: left out.
        $exception('2026-12-15', 'America/New_York', NULL, NULL, 'Past'),
        // Yesterday: kept.
        $exception('2026-12-19', 'America/New_York', 900, 1200, 'Short day'),
        // Saved by editors at UTC-11 and UTC+12.
        $exception('2026-12-25', 'Etc/GMT+11', NULL, NULL, 'Christmas'),
        $exception('2027-01-01', 'Etc/GMT-12', NULL, NULL, 'New Year'),
      ],
    ]);

    $variables = [
      'field_type' => 'office_hours',
      'element' => ['#items' => $entity->get('field_office_hours')],
    ];
    $this->hooks(OfficeHoursHooks::class)->preprocessField($variables);

    $this->assertSame([
      'week' => [
        ['day' => 1, 'open' => 480, 'close' => 1020],
        ['day' => 2, 'open' => 480, 'close' => 1020],
        ['day' => 6, 'open' => 0, 'close' => 1440],
      ],
      'exceptions' => [
        ['date' => '2026-12-19', 'comment' => 'Short day', 'open' => 540, 'close' => 720],
        ['date' => '2026-12-25', 'comment' => 'Christmas', 'open' => NULL, 'close' => NULL],
        ['date' => '2027-01-01', 'comment' => 'New Year', 'open' => NULL, 'close' => NULL],
      ],
      'timezone' => 'America/New_York',
      'summary' => 'Open Monday and Tuesday, 8am to 5pm; Saturday, 24 hours',
    ], $variables['office_hours']);
    // A change of time zone must reach cached copies.
    $this->assertContains('config:system.date', $variables['#cache']['tags']);
  }

  /**
   * Tests that other fields are left alone.
   */
  public function testOtherField(): void {
    $variables = ['field_type' => 'string', 'element' => ['#items' => []]];
    $this->hooks(OfficeHoursHooks::class)->preprocessField($variables);
    $this->assertArrayNotHasKey('office_hours', $variables);
  }

}
