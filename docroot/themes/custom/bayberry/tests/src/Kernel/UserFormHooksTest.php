<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\Hook\UserFormHooks;
use Drupal\Core\Routing\RouteMatchInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the title and tabs on the user account pages.
 */
#[CoversClass(UserFormHooks::class)]
#[Group('bayberry')]
class UserFormHooksTest extends BayberryKernelTestBase {

  /**
   * Tests that each form gets the template on its own page only.
   */
  public function testSuggestion(): void {
    $cases = [
      ['user_login_form', 'user.login', TRUE],
      ['openid_connect_login_form', 'user.login', TRUE],
      ['user_pass', 'user.pass', TRUE],
      ['user_register_form', 'user.register', TRUE],
      ['user_login_form', 'entity.node.canonical', FALSE],
      ['search_form', 'user.login', FALSE],
    ];
    foreach ($cases as [$form_id, $route, $expected]) {
      $suggestions = [];
      $this->hooksOn($route)->themeSuggestionsFormAlter($suggestions, ['element' => ['#form_id' => $form_id]]);
      $this->assertSame($expected ? ['form__user_account'] : [], $suggestions, "$form_id on $route");
    }
  }

  /**
   * Tests that the log in page gets a title band and the tabs.
   */
  public function testPreprocess(): void {
    $variables = ['element' => ['#form_id' => 'user_login_form']];
    $this->hooksOn('user.login')->preprocessForm($variables);

    $this->assertSame('bayberry:page-title', $variables['title']['#component']);
    $this->assertSame('Log in', $variables['title']['#props']['heading']);
    $this->assertArrayHasKey('tabs', $variables);
  }

  /**
   * Tests that other forms are left as they are.
   */
  public function testOtherForm(): void {
    $variables = ['element' => ['#form_id' => 'search_form']];
    $this->hooksOn('user.login')->preprocessForm($variables);
    $this->assertArrayNotHasKey('title', $variables);
    $this->assertArrayNotHasKey('tabs', $variables);
  }

  /**
   * Gets the hooks, as on a page with the given route.
   */
  protected function hooksOn(string $name): UserFormHooks {
    $this->container->get('router.builder')->rebuild();
    $route = $this->container->get('router.route_provider')->getRoutesByNames([$name])[$name] ?? NULL;
    $match = $this->createMock(RouteMatchInterface::class);
    $match->method('getRouteName')->willReturn($name);
    $match->method('getRouteObject')->willReturn($route);
    return new UserFormHooks(
      $match,
      $this->container->get('request_stack'),
      $this->container->get('title_resolver'),
      $this->container->get('plugin.manager.block'),
      $this->container->get('renderer'),
    );
  }

}
