<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests that the Office hours display keeps pages cacheable.
 *
 * The theme does not use the Office Hours formatter's markup, but the
 * formatter still runs and adds cache metadata. With a status line, or with
 * show_closed set to "current" or "next", it sets a short max-age once the
 * field has an exception day. For anonymous users with the Internal Page Cache
 * on, it sets 0 and adds its own status-update script. The block is in the page
 * template, so that would reach every page. "all", "open" and "none" keep the
 * cache permanent.
 *
 * @see \Drupal\office_hours\OfficeHoursCacheHelper::getCacheMaxAge()
 * @see \Drupal\office_hours\Plugin\Field\FieldFormatter\OfficeHoursFormatterBase::attachCacheData()
 */
#[Group('bayberry')]
class OfficeHoursDisplayTest extends UnitTestCase {

  /**
   * The Office hours view display, as the ecms_office_hours recipe ships it.
   *
   * The path is from the repository root, the parent of the Drupal root.
   */
  private const DISPLAY = '/../recipes/ecms_office_hours/config/core.entity_view_display.block_content.office_hours.default.yml';

  /**
   * Tests the formatter settings that decide the cache max-age.
   */
  public function testFormatterKeepsCachePermanent(): void {
    $display = Yaml::parseFile($this->root . self::DISPLAY);
    $settings = $display['content']['field_office_hours']['settings'];

    $this->assertContains($settings['show_closed'], ['all', 'open', 'none'], 'show_closed "current" or "next" gives pages a short cache max-age.');
    $this->assertSame('', $settings['current_status']['position'], 'A status line gives pages a short cache max-age.');
  }

}
