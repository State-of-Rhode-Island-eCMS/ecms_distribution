<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\PathMatcherInterface;

/**
 * Sets page-level variables.
 */
class PageHooks {

  public function __construct(
    protected readonly PathMatcherInterface $pathMatcher,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ModuleHandlerInterface $moduleHandler,
    protected readonly BlockManagerInterface $blockManager,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for html templates.
   *
   * The front page's browser tab shows the site name alone, as in "Governor
   * Helena Foulkes", not "Home | Governor Helena Foulkes". The title is
   * replaced whole: Metatag, when installed, puts its whole title in a single
   * key, so removing only the page title's key would leave the tab blank.
   *
   * Every page also gets the Official Bar, last in page_top, after the admin
   * toolbar. It is added here, outside the Canvas page template, so every
   * page has it and editors can't remove it. A theme can't implement
   * hook_page_top().
   *
   * With GTranslate installed, the bar also holds its block, which renders as
   * the language select, as in the ecms theme's top bar.
   *
   * @see components/official-bar
   * @see templates/block/gtranslate.html.twig
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $bar = [
      '#type' => 'component',
      '#component' => 'bayberry:official-bar',
      '#weight' => 100,
    ];
    // A component slot can't be an empty array.
    if ($this->moduleHandler->moduleExists('gtranslate')) {
      $bar['#slots']['language'] = $this->blockManager->createInstance('gtranslate_block')->build();
    }
    $variables['page_top']['bayberry_official_bar'] = $bar;
    if ($this->pathMatcher->isFrontPage()) {
      $variables['head_title'] = ['name' => $this->configFactory->get('system.site')->get('name')];
    }
  }

}
