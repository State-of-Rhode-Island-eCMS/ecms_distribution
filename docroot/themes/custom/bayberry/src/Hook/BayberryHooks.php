<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for the Bayberry theme.
 */
class BayberryHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches site-level design token overrides as CSS custom properties.
   *
   * The theme's stylesheet already carries every token's default value, built
   * from bayberry.tokens.yml. Core's Design Tokens API (core issue 3531854,
   * patched into 11.4) lets a site override a token through a design_token
   * config entity, but leaves attaching the resulting CSS to the theme. Without
   * the patch the entity type does not exist and this does nothing.
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    $entity_type_manager = \Drupal::entityTypeManager();
    if (!$entity_type_manager->hasDefinition('design_token')) {
      return;
    }

    $entity_type = $entity_type_manager->getDefinition('design_token');
    $attachments['#cache']['tags'] = Cache::mergeTags(
      $attachments['#cache']['tags'] ?? [],
      $entity_type->getListCacheTags(),
    );

    $tokens = $entity_type_manager->getStorage('design_token')->loadMultiple();
    if (!$tokens) {
      return;
    }

    // The class is resolved from the entity type so this file has no hard
    // reference to code that only exists with the core patch.
    $css = $entity_type->getClass()::toCss($tokens);
    // Scopes and values are validated config, and neither a CSS selector nor a
    // token value needs "<". Removing it keeps the style element from being
    // closed early whatever the config holds.
    $css = str_replace('<', '', $css);
    if ($css === '') {
      return;
    }

    $attachments['#attached']['html_head'][] = [
      [
        '#tag' => 'style',
        '#value' => Markup::create($css),
        '#attributes' => ['id' => 'bayberry-design-tokens'],
        // After the theme stylesheet's place in the head is irrelevant: the
        // built defaults sit in a cascade layer, and unlayered rules win.
        '#weight' => 100,
      ],
      'bayberry_design_tokens',
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for field templates.
   *
   * Hands an Office Hours field to the office-hours component as data: the
   * weekly hours, the exception days, the time zone, and a sentence of the
   * weekly hours that shows when JavaScript is off.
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
    $yesterday = strtotime('yesterday midnight');
    foreach ($variables['element']['#items'] as $item) {
      $day = (int) $item->day;
      $slot = $this->officeHoursSlot($item->starthours, $item->endhours, (bool) $item->all_day);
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

    $variables['office_hours'] = [
      'week' => $week,
      'exceptions' => $exceptions,
      'timezone' => \Drupal::config('system.date')->get('timezone.default') ?: date_default_timezone_get(),
      'summary' => $this->officeHoursSummary($week),
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for html templates.
   *
   * The front page's browser tab shows the site name alone, as in "Governor
   * Helena Foulkes", not "Home | Governor Helena Foulkes". The title is
   * replaced whole: Metatag, when installed, puts its whole title in a single
   * key, so removing only the page title's key would leave the tab blank.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (\Drupal::service('path.matcher')->isFrontPage()) {
      $variables['head_title'] = ['name' => \Drupal::config('system.site')->get('name')];
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for menu templates.
   *
   * In the main menu, flags the link for the section the current page is in,
   * by path: on /get-involved/share-an-idea, the link to /get-involved. Pages
   * below a section are not in the menu, so Drupal's active trail can't find
   * the section. Drupal itself marks a link to the current page.
   *
   * @see components/main-navigation
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? NULL) !== 'main' || empty($variables['items'])) {
      return;
    }

    $variables['#cache']['contexts'][] = 'url.path';
    $alias_manager = \Drupal::service('path_alias.manager');
    $current = $alias_manager->getAliasByPath(\Drupal::service('path.current')->getPath());
    foreach ($variables['items'] as &$item) {
      $url = $item['url'] ?? NULL;
      // A route with an empty path would match every page: <front>, and
      // <nolink> for a heading-only item.
      if (!$url instanceof Url || !$url->isRouted() || $url->getInternalPath() === '') {
        continue;
      }
      $section = $alias_manager->getAliasByPath('/' . $url->getInternalPath());
      $item['in_section'] = str_starts_with($current, rtrim($section, '/') . '/');
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for node templates.
   *
   * Hands a News item in the teaser view mode to the news-teaser component.
   * The type is a term, so its cache tags are added: renaming a type then
   * updates every cached teaser that shows it.
   *
   * @see templates/content/node--news--teaser.html.twig
   * @see components/news-teaser
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    /** @var \Drupal\node\NodeInterface $node */
    $node = $variables['node'];
    if ($node->bundle() !== 'news' || $variables['view_mode'] !== 'teaser') {
      return;
    }

    $type = $node->hasField('field_news_type') ? $node->get('field_news_type')->entity : NULL;
    $variables['news_teaser'] = [
      'title' => $node->label(),
      'url' => $variables['url'],
      'date' => $node->hasField('field_news_date') ? $node->get('field_news_date')->value : NULL,
      'type' => $type ? \Drupal::service('entity.repository')->getTranslationFromContext($type)->label() : NULL,
      'summary' => $node->hasField('field_news_summary') ? $node->get('field_news_summary')->value : NULL,
    ];
    if ($type) {
      CacheableMetadata::createFromRenderArray($variables)
        ->addCacheableDependency($type)
        ->applyTo($variables);
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   *
   * In the News list's Type dropdown, the empty choice reads "All types"
   * instead of Views' "- Any -". Core's term filter adds no cache tag for the
   * terms it lists, so the News type list tag is added here: a type that is
   * added or renamed then shows in the dropdown at once.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if ($view?->id() !== 'news' || !isset($form['type'])) {
      return;
    }
    $form['#cache']['tags'] = Cache::mergeTags($form['#cache']['tags'] ?? [], ['taxonomy_term_list:news_type']);
    if (isset($form['type']['#options']['All'])) {
      $form['type']['#options']['All'] = $this->t('All types');
    }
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
  private function officeHoursSlot(int|string|null $start, int|string|null $end, bool $all_day): ?array {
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
   *   The weekly slots, as built by preprocessField().
   *
   * @return string
   *   The sentence, or an empty string when there are no hours.
   */
  private function officeHoursSummary(array $week): string {
    $hours_by_day = [];
    foreach ($week as $slot) {
      $hours_by_day[$slot['day']][] = $slot['open'] === 0 && $slot['close'] === 1440
        ? (string) $this->t('24 hours')
        : (string) $this->t('@open to @close', [
          '@open' => $this->officeHoursTime($slot['open']),
          '@close' => $this->officeHoursTime($slot['close']),
        ]);
    }

    // Runs of days with the same hours, Monday to Sunday. A closed day ends a
    // run.
    $groups = [];
    $previous = NULL;
    foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
      $hours = isset($hours_by_day[$day]) ? implode(' ' . $this->t('and') . ' ', $hours_by_day[$day]) : NULL;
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
   * Implements hook_preprocess_HOOK() for the GTranslate block.
   *
   * Passes the GTranslate settings to the language-select component: the
   * site's language and the languages it offers. Also passes the module's
   * widget markup, which holds the script that does the translating.
   *
   * @see templates/block/gtranslate.html.twig
   * @see components/language-select
   */
  #[Hook('preprocess_gtranslate')]
  public function preprocessGtranslate(array &$variables): void {
    $config = \Drupal::config('gtranslate.settings');
    $variables['default_language'] = (string) ($config->get('source_lang') ?: 'en');
    $variables['enabled_languages'] = array_values(array_map('strval', array_keys(array_filter($config->get('languages') ?? []))));
    // The module's template prints gtranslate_html with |raw. A string handed
    // to a component is escaped, so mark the widget's script as safe here.
    $variables['widget'] = Markup::create((string) ($variables['gtranslate_html'] ?? ''));
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheableDependency($config)
      ->applyTo($variables);
  }

  /**
   * Formats minutes after midnight as a time such as "8am" or "5:30pm".
   *
   * The component's office-hours.js formats times the same way.
   */
  private function officeHoursTime(int $minutes): string {
    $hour = intdiv($minutes, 60) % 24;
    $minute = $minutes % 60;
    $suffix = $hour < 12 ? 'am' : 'pm';
    $hour12 = $hour % 12 ?: 12;
    return $minute ? sprintf('%d:%02d%s', $hour12, $minute, $suffix) : $hour12 . $suffix;
  }

}
