<?php

declare(strict_types=1);

namespace Ecms\Tests\ExistingSite;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\OneTimeAuthentication;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * Checks what each eCMS role can reach and do on a Bayberry site.
 *
 * It runs against an installed site, with real HTTP requests. Each role gets
 * a new user, who signs in with a one-time login link, because sites with
 * single sign-on hide the password form. The tables give the expected access
 * per role: Y means the page returns 200, a dash means it returns 403. Any
 * other status fails the test. A row for a route or bundle that the site does
 * not have is skipped.
 *
 * To change what a role can do, change its recipe and its table row together.
 */
#[Group('ecms_roles')]
final class RoleAccessTest extends ExistingSiteBase {

  /**
   * The columns of the tables, in order.
   */
  private const ROLES = [
    'anonymous',
    'content_author',
    'content_publisher',
    'site_admin',
    'drupal_admin',
    'content_editor',
    'administrator',
  ];

  /**
   * Pages, keyed by path.
   */
  private const ROUTES = [
    '/admin/content'                                      => '- Y Y Y Y Y Y',
    '/admin/content/pages'                                => '- Y Y Y Y Y Y',
    '/admin/content/media'                                => '- Y Y Y Y - Y',
    '/admin/content/block'                                => '- - - Y Y - Y',
    '/admin/structure/taxonomy/manage/news_type/overview' => '- - - Y Y - Y',
    '/admin/people'                                       => '- - - - Y - Y',
    '/admin/appearance'                                   => '- - - - Y - Y',
    '/admin/modules'                                      => '- - - - Y - Y',
    '/admin/structure/menu'                               => '- - - - Y - Y',
    '/admin/config/people/autologout'                     => '- - - Y Y - Y',
    '/admin/config/services/google-tag'                   => '- - - - Y - Y',
    '/admin/config/system/seckit'                         => '- - - - Y - Y',
    '/admin/config/security/password-policy'              => '- - - - Y - Y',
    '/admin/config/search/metatag'                        => '- - - - Y - Y',
  ];

  /**
   * Creating content, keyed by entity type and bundle.
   *
   * Types with an add form are checked with a request to it. Canvas pages are
   * created in the Canvas app, so they are checked with Drupal's create
   * access.
   */
  private const CREATE = [
    'node:news'                  => '- Y Y Y Y Y Y',
    'canvas_page:canvas_page'    => '- Y Y Y Y Y Y',
    'media:image'                => '- Y Y Y Y Y Y',
    'media:fillout'              => '- Y Y Y Y - Y',
    'block_content:office_hours' => '- - - Y Y - Y',
    'taxonomy_term:news_type'    => '- - - Y Y - Y',
  ];

  /**
   * Editing and deleting content that another user owns.
   */
  private const OPERATIONS = [
    'node:news edit-form'                  => '- - Y Y Y Y Y',
    'node:news delete-form'                => '- - Y Y Y - Y',
    'canvas_page:canvas_page edit-form'    => '- Y Y Y Y Y Y',
    'canvas_page:canvas_page delete-form'  => '- - Y Y Y Y Y',
    'block_content:office_hours edit-form' => '- - - Y Y - Y',
  ];

  /**
   * Editing content that the role's own user owns.
   */
  private const OWN_OPERATIONS = [
    'node:news edit-form' => '- Y Y Y Y Y Y',
  ];

  /**
   * Whether the admin menu (core Navigation) shows on the Content page.
   */
  private const ADMIN_MENU = '- Y Y Y Y Y Y';

  /**
   * Provides each role.
   */
  public static function roles(): array {
    return array_combine(self::ROLES, array_map(fn ($role) => [$role], self::ROLES));
  }

  /**
   * Tests the access of one role against the tables.
   */
  #[DataProvider('roles')]
  public function testRoleAccess(string $role): void {
    // Created before signing in, while no test user owns them.
    $samples = $this->createSamples();

    if ($role !== 'anonymous') {
      $account = $this->createUser([], NULL, FALSE, ['roles' => [$role]]);
      $this->logInWithLink($account);
      $current = $account;
    }
    else {
      $current = \Drupal::entityTypeManager()->getStorage('user')->load(0);
    }

    $mismatches = [];
    // A NULL result is a status other than 200 or 403, such as a 404 or 500.
    // It is always a mismatch.
    $check = function (string $label, bool $expected, ?bool $actual, string $detail = '') use (&$mismatches): void {
      if ($actual === NULL) {
        $mismatches[] = sprintf('%s: expected %s, got neither 200 nor 403%s', $label, $expected ? 'access' : 'no access', $detail);
      }
      elseif ($expected !== $actual) {
        $mismatches[] = sprintf('%s: expected %s, got %s%s', $label, $expected ? 'access' : 'no access', $actual ? 'access' : 'no access', $detail);
      }
    };

    foreach (self::ROUTES as $path => $row) {
      if (!$this->isRouted($path)) {
        continue;
      }
      [$allowed, $detail] = $this->request($path);
      $check($path, $this->expects($row, $role), $allowed, $detail);
    }

    foreach (self::CREATE as $key => $row) {
      [$entity_type_id, $bundle] = explode(':', $key);
      if (!$this->hasBundle($entity_type_id, $bundle)) {
        continue;
      }
      $definition = \Drupal::entityTypeManager()->getDefinition($entity_type_id);
      if ($definition->hasLinkTemplate('add-form')) {
        $path = Url::fromRoute("entity.$entity_type_id.add_form", [$definition->getBundleEntityType() => $bundle])->toString();
        [$allowed, $detail] = $this->request($path);
      }
      else {
        $handler = \Drupal::entityTypeManager()->getAccessControlHandler($entity_type_id);
        $handler->resetCache();
        [$allowed, $detail] = [$handler->createAccess($bundle, $current), ' (create access)'];
      }
      $check("create $key", $this->expects($row, $role), $allowed, $detail);
    }

    foreach (self::OPERATIONS as $key => $row) {
      [$type_bundle, $link] = explode(' ', $key);
      if (!isset($samples[$type_bundle])) {
        continue;
      }
      $path = $samples[$type_bundle]->toUrl($link)->toString();
      [$allowed, $detail] = $this->request($path);
      $check("$link of another user's $type_bundle", $this->expects($row, $role), $allowed, $detail);
    }

    foreach (self::OWN_OPERATIONS as $key => $row) {
      [$type_bundle, $link] = explode(' ', $key);
      [$entity_type_id, $bundle] = explode(':', $type_bundle);
      if (!$this->hasBundle($entity_type_id, $bundle)) {
        continue;
      }
      $own = $this->createSample($entity_type_id, $bundle, (int) $current->id());
      [$allowed, $detail] = $this->request($own->toUrl($link)->toString());
      $check("$link of their own $type_bundle", $this->expects($row, $role), $allowed, $detail);
    }

    $this->drupalGet('/admin/content');
    $has_menu = $this->getSession()->getPage()->find('css', '.admin-toolbar') !== NULL;
    $check('the admin menu on /admin/content', $this->expects(self::ADMIN_MENU, $role), $has_menu);

    $this->assertSame([], $mismatches, "Access of $role:\n" . implode("\n", $mismatches));
  }

  /**
   * Signs a user in with a one-time login link.
   */
  private function logInWithLink(UserInterface $account): void {
    $url = \Drupal::service(OneTimeAuthentication::class)->generateOneTimeLoginUrl($account, immediate: TRUE);
    $this->drupalGet($url);
    $this->assertSession()->statusCodeEquals(200);
    // A signed-in user's /user page goes to their own account page.
    $this->drupalGet('/user');
    $this->assertSession()->addressEquals('/user/' . $account->id());
  }

  /**
   * Requests a page and returns whether access was allowed.
   *
   * @return array{?bool, string}
   *   TRUE for 200, FALSE for 403 and NULL for any other status, and a note
   *   with the status.
   */
  private function request(string $path): array {
    $this->drupalGet($path);
    $status = $this->getSession()->getStatusCode();
    return [match ($status) { 200 => TRUE, 403 => FALSE, default => NULL }, " (status $status)"];
  }

  /**
   * Creates one entity of each tested bundle, owned by no test user.
   *
   * @return array<string, \Drupal\Core\Entity\EntityInterface>
   *   The entities, keyed by entity type and bundle.
   */
  private function createSamples(): array {
    $samples = [];
    foreach (array_keys(self::OPERATIONS) as $key) {
      $type_bundle = explode(' ', $key)[0];
      [$entity_type_id, $bundle] = explode(':', $type_bundle);
      if (isset($samples[$type_bundle]) || !$this->hasBundle($entity_type_id, $bundle)) {
        continue;
      }
      $samples[$type_bundle] = $this->createSample($entity_type_id, $bundle);
    }
    return $samples;
  }

  /**
   * Creates an entity, owned by user 1 unless another owner is given.
   *
   * No role test signs in as user 1.
   */
  private function createSample(string $entity_type_id, string $bundle, int $owner = 1): EntityInterface {
    $storage = \Drupal::entityTypeManager()->getStorage($entity_type_id);
    $definition = $storage->getEntityType();
    $values = [];
    if ($definition->hasKey('bundle')) {
      $values[$definition->getKey('bundle')] = $bundle;
    }
    if ($definition->hasKey('label')) {
      $values[$definition->getKey('label')] = $this->randomMachineName();
    }
    if ($entity_type_id === 'block_content') {
      $values['reusable'] = TRUE;
    }
    $entity = $storage->create($values);
    if ($entity instanceof EntityOwnerInterface) {
      $entity->setOwnerId($owner);
    }
    $entity->save();
    $this->markEntityForCleanup($entity);
    return $entity;
  }

  /**
   * Returns the expected access of a role from a table row.
   */
  private function expects(string $row, string $role): bool {
    $values = preg_split('/\s+/', trim($row));
    return $values[array_search($role, self::ROLES, TRUE)] === 'Y';
  }

  /**
   * Checks whether a path matches a route on this site.
   */
  private function isRouted(string $path): bool {
    try {
      return Url::fromUserInput($path)->isRouted();
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  /**
   * Checks whether the site has an entity type and bundle.
   */
  private function hasBundle(string $entity_type_id, string $bundle): bool {
    return \Drupal::entityTypeManager()->hasDefinition($entity_type_id)
      && isset(\Drupal::service('entity_type.bundle.info')->getBundleInfo($entity_type_id)[$bundle]);
  }

}
