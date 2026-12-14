<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Hands News items and the News list's filter to Bayberry's components.
 */
class NewsHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly EntityRepositoryInterface $entityRepository,
    TranslationInterface $string_translation,
  ) {
    $this->stringTranslation = $string_translation;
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
      'type' => $type ? $this->entityRepository->getTranslationFromContext($type)->label() : NULL,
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

}
