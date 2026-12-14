<?php

declare(strict_types=1);

namespace Drupal\bayberry;

use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Converts Office Hours field values for the office-hours component.
 *
 * Times are minutes after midnight. The component's office-hours.js reads
 * them in the same form and formats them the same way.
 *
 * @see components/office-hours
 */
class OfficeHours {

  use StringTranslationTrait;

  public function __construct(TranslationInterface $string_translation) {
    $this->stringTranslation = $string_translation;
  }

  /**
   * Converts a stored Office Hours time slot to minutes after midnight.
   *
   * @param int|string|null $start
   *   The start as stored, such as 800 for 8:00, or empty.
   * @param int|string|null $end
   *   The end as stored, such as 1730 for 17:30, or empty.
   * @param bool $all_day
   *   Whether the slot is the whole day.
   *
   * @return array{open: int, close: int}|null
   *   The slot, or NULL when it has no times (a closed exception day). A slot
   *   that runs past midnight closes after 1440, the minutes into the next
   *   day plus 1440, as office-hours.js expects.
   */
  public function slot(int|string|null $start, int|string|null $end, bool $all_day): ?array {
    if ($all_day) {
      return ['open' => 0, 'close' => 1440];
    }
    if ($start === NULL || $start === '' || $end === NULL || $end === '') {
      return NULL;
    }
    $open = intdiv((int) $start, 100) * 60 + (int) $start % 100;
    $close = intdiv((int) $end, 100) * 60 + (int) $end % 100;
    // An end no later than the start is on the next day, as the module reads
    // it: an end at midnight is stored as 0 (or 2400, which is 1440 already),
    // an equal start and end means 24 hours.
    if ($close <= $open) {
      $close += 1440;
    }
    return ['open' => $open, 'close' => $close];
  }

  /**
   * Writes the weekly hours as a sentence.
   *
   * Consecutive days with the same hours are grouped, Monday first, as in
   * "Open Monday to Friday, 8am to 5pm".
   *
   * @param list<array{day: int, open: int, close: int}> $week
   *   The weekly slots: day 0 is Sunday.
   *
   * @return string
   *   The sentence, or an empty string when there are no hours.
   */
  public function summary(array $week): string {
    $hours_by_day = [];
    foreach ($week as $slot) {
      $hours_by_day[$slot['day']][] = $slot['open'] === 0 && $slot['close'] === 1440
        ? (string) $this->t('24 hours')
        : (string) $this->t('@open to @close', [
          '@open' => $this->time($slot['open']),
          '@close' => $this->time($slot['close']),
        ]);
    }

    // Runs of days with the same hours, Monday to Sunday. A closed day ends a
    // run.
    $groups = [];
    $previous = NULL;
    foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
      $hours = isset($hours_by_day[$day]) ? $this->join($hours_by_day[$day]) : NULL;
      if ($hours !== NULL && $hours === $previous) {
        $groups[array_key_last($groups)]['days'][] = $day;
      }
      elseif ($hours !== NULL) {
        $groups[] = ['days' => [$day], 'hours' => $hours];
      }
      $previous = $hours;
    }

    $names = DateHelper::weekDays(TRUE);
    $parts = [];
    foreach ($groups as $group) {
      $first = (string) $names[reset($group['days'])];
      $last = (string) $names[end($group['days'])];
      $days = match (count($group['days'])) {
        1 => $first,
        2 => (string) $this->t('@first and @last', ['@first' => $first, '@last' => $last]),
        default => (string) $this->t('@first to @last', ['@first' => $first, '@last' => $last]),
      };
      $parts[] = $days . ', ' . $group['hours'];
    }

    return $parts ? (string) $this->t('Open @hours', ['@hours' => implode('; ', $parts)]) : '';
  }

  /**
   * Formats minutes after midnight as a time such as "8am" or "5:30pm".
   *
   * The component's office-hours.js formats times the same way.
   */
  public function time(int $minutes): string {
    $hour = intdiv($minutes, 60) % 24;
    $minute = $minutes % 60;
    $suffix = $hour < 12 ? 'am' : 'pm';
    $hour12 = $hour % 12 ?: 12;
    return $minute ? sprintf('%d:%02d%s', $hour12, $minute, $suffix) : $hour12 . $suffix;
  }

  /**
   * Joins a day's time ranges, as in "8am to 12pm and 1pm to 5pm".
   *
   * @param non-empty-list<string> $ranges
   *   The day's ranges, in order.
   */
  protected function join(array $ranges): string {
    $text = array_shift($ranges);
    foreach ($ranges as $range) {
      $text = (string) $this->t('@first and @last', ['@first' => $text, '@last' => $range]);
    }
    return $text;
  }

}
