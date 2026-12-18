<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\bayberry\OfficeHours;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Hands Office Hours fields to the office-hours component.
 */
class OfficeHoursHooks {

  /**
   * Converts the stored hours.
   */
  protected readonly OfficeHours $officeHours;

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly TimeInterface $time,
    TranslationInterface $string_translation,
  ) {
    $this->officeHours = new OfficeHours($string_translation);
  }

  /**
   * Implements hook_preprocess_HOOK() for field templates.
   *
   * Hands an Office Hours field to the office-hours component as data: the
   * weekly hours, the exception days, the time zone, and a sentence of the
   * weekly hours that shows when JavaScript is off.
   *
   * The time zone comes from the site's regional settings, so they are a cache
   * dependency: changing the time zone updates every cached copy.
   *
   * @see templates/field/field--office-hours.html.twig
   * @see components/office-hours
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    if (($variables['field_type'] ?? '') !== 'office_hours') {
      return;
    }

    $week = [];
    $exceptions = [];
    // Exception days before yesterday are left out. A cached copy keeps a few
    // past days, which does no harm: the browser matches exceptions by date.
    $yesterday = strtotime('yesterday midnight', $this->time->getRequestTime());
    foreach ($variables['element']['#items'] as $item) {
      $day = (int) $item->day;
      $slot = $this->officeHours->slot($item->starthours, $item->endhours, (bool) $item->all_day);
      if ($day >= 0 && $day <= 6) {
        if ($slot) {
          $week[] = ['day' => $day] + $slot;
        }
      }
      elseif ($item->isExceptionDay() && $day >= $yesterday) {
        // The module stores an exception day as midnight in PHP's time zone
        // when it was saved, which is the editor's own time zone. For any zone
        // from UTC-11 to UTC+12, rounding that instant to the nearest UTC
        // midnight gives back the date the editor picked, whoever renders it.
        $exceptions[] = [
          'date' => gmdate('Y-m-d', $day + 43200),
          'comment' => (string) $item->comment,
        ] + ($slot ?? ['open' => NULL, 'close' => NULL]);
      }
    }

    $date_config = $this->configFactory->get('system.date');
    $variables['office_hours'] = [
      'week' => $week,
      'exceptions' => $exceptions,
      'timezone' => $date_config->get('timezone.default') ?: date_default_timezone_get(),
      'summary' => $this->officeHours->summary($week),
    ];
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheableDependency($date_config)
      ->applyTo($variables);
  }

}
