<?php

declare(strict_types=1);

namespace Ecms\Tests\ExistingSite;

use Drupal\user\OneTimeAuthentication;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * Checks which meta tags each role sees on the News edit form.
 *
 * The ecms_metatag recipe grants editors only Basic tags > Title and
 * Description. Drupal_Admin is an admin role and sees every tag. The test is
 * skipped on a site without News.
 */
#[Group('ecms_roles')]
final class MetaTagFormTest extends ExistingSiteBase {

  /**
   * The roles, and whether they see every tag.
   */
  public static function roles(): array {
    return [
      'content_author' => ['content_author', FALSE],
      'content_publisher' => ['content_publisher', FALSE],
      'site_admin' => ['site_admin', FALSE],
      'content_editor' => ['content_editor', FALSE],
      'drupal_admin' => ['drupal_admin', TRUE],
    ];
  }

  /**
   * Checks the meta tags that a role sees on the add form for News.
   */
  #[DataProvider('roles')]
  public function testMetaTagFields(string $role, bool $sees_all): void {
    $field = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', 'news')['field_meta_tags_news'] ?? NULL;
    if ($field === NULL) {
      $this->markTestSkipped('The site has no News content type with meta tags.');
    }

    $account = $this->createUser([], NULL, FALSE, ['roles' => [$role]]);
    $url = \Drupal::service(OneTimeAuthentication::class)->generateOneTimeLoginUrl($account, immediate: TRUE);
    $this->drupalGet($url);
    $this->drupalGet('/node/add/news');
    $this->assertSession()->statusCodeEquals(200);

    $page = $this->getSession()->getPage();
    $shown = fn (string $group, string $tag): bool => $page->findField("field_meta_tags_news[0][$group][$tag]") !== NULL;

    $this->assertTrue($shown('basic', 'title'), "$role sees the title tag.");
    $this->assertTrue($shown('basic', 'description'), "$role sees the description tag.");
    $this->assertSame($sees_all, $shown('basic', 'keywords'), "$role sees the keywords tag: " . var_export($sees_all, TRUE) . '.');
    $this->assertSame($sees_all, $shown('advanced', 'canonical_url'), "$role sees the canonical URL tag: " . var_export($sees_all, TRUE) . '.');
  }

}
