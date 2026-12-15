<?php

declare(strict_types=1);

namespace Drupal\bayberry\Hook;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Gives the user account pages a title and tabs.
 *
 * The Canvas page template prints the page content alone. Canvas does not
 * offer the Page title or Primary tabs blocks, so the log in, password reset
 * and registration pages would have no h1 and no links between them. On those
 * pages the theme wraps the form in a page title band and the primary tabs.
 *
 * @see templates/form/form--user-account.html.twig
 */
class UserFormHooks {

  /**
   * The forms this wraps, keyed by form ID, with the route each belongs to.
   */
  protected const array FORMS = [
    'user_login_form' => 'user.login',
    // With the eCMS SSO recipe, the Azure AD button replaces the log in form.
    'openid_connect_login_form' => 'user.login',
    'user_pass' => 'user.pass',
    'user_register_form' => 'user.register',
  ];

  public function __construct(
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly RequestStack $requestStack,
    protected readonly TitleResolverInterface $titleResolver,
    protected readonly BlockManagerInterface $blockManager,
    protected readonly RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for form templates.
   */
  #[Hook('theme_suggestions_form_alter')]
  public function themeSuggestionsFormAlter(array &$suggestions, array $variables): void {
    if ($this->isAccountPage($variables['element'] ?? [])) {
      $suggestions[] = 'form__user_account';
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for form templates.
   *
   * Adds the page title and the primary tabs. Only on the form's own page: a
   * log in form in a block elsewhere is left as it is.
   */
  #[Hook('preprocess_form')]
  public function preprocessForm(array &$variables): void {
    if (!$this->isAccountPage($variables['element'] ?? [])) {
      return;
    }

    $title = $this->titleResolver->getTitle($this->requestStack->getCurrentRequest(), $this->routeMatch->getRouteObject());
    if (is_array($title)) {
      $title = $this->renderer->renderInIsolation($title);
    }
    $variables['title'] = [
      '#type' => 'component',
      '#component' => 'bayberry:page-title',
      '#props' => ['heading' => strip_tags((string) $title)],
      '#cache' => ['contexts' => ['route']],
    ];
    $variables['tabs'] = $this->blockManager
      ->createInstance('local_tasks_block', ['primary' => TRUE, 'secondary' => FALSE])
      ->build();
  }

  /**
   * Checks that a form is one this wraps, shown on its own page.
   */
  protected function isAccountPage(array $element): bool {
    $route = self::FORMS[$element['#form_id'] ?? ''] ?? NULL;
    return $route !== NULL && $route === $this->routeMatch->getRouteName();
  }

}
