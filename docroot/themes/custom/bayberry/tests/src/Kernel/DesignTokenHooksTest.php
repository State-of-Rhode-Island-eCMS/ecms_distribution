<?php

declare(strict_types=1);

namespace Drupal\Tests\bayberry\Kernel;

use Drupal\bayberry\DesignTokenResolver;
use Drupal\bayberry\Hook\DesignTokenHooks;
use Drupal\Core\Asset\AttachedAssets;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\ecms_brand\Asset\BrandStylesheet;
use Drupal\ecms_brand\Hook\BrandAssetHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Tests design token overrides delivered through bayberry/global.
 */
#[CoversClass(DesignTokenHooks::class)]
#[CoversClass(DesignTokenResolver::class)]
#[CoversClass(BrandStylesheet::class)]
#[CoversClass(BrandAssetHooks::class)]
#[Group('bayberry')]
class DesignTokenHooksTest extends BayberryKernelTestBase {

  /**
   * Reads the stylesheet using only the global library, as Canvas does.
   */
  private function css(): string {
    $library = $this->container->get('library.discovery')->getLibraryByName('bayberry', 'global');
    $files = array_filter(array_column($library['css'], 'data'), static fn ($uri) => str_contains($uri, '/ecms_brand/'));
    if (!$files) {
      return '';
    }
    $this->assertCount(1, $files);
    $uri = reset($files);
    $css = file_get_contents($uri);
    $this->assertSame(BrandStylesheet::directory() . '/tokens-' . hash('sha256', $css) . '.css', $uri);
    return $css;
  }

  /**
   * Tests the page attachments with and without overrides.
   */
  public function testPageAttachmentsAlter(): void {
    $hooks = $this->hooks(DesignTokenHooks::class);

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertSame('', $this->css());

    $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'page_width',
      'path' => 'page-width',
      'type' => 'dimension',
      'scopes' => [
        ':root' => ['value' => 80, 'unit' => 'rem'],
      ],
    ])->save();

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    $this->assertArrayNotHasKey('#attached', $attachments);
    $css = $this->css();
    $this->assertStringContainsString(':root', $css);
    // The variable the page-width utility reads.
    $this->assertStringContainsString('--page-width', $css);
    $this->assertStringContainsString('80rem', $css);
    $this->assertStringNotContainsString('<', $css);
  }

  /**
   * Tests create, update and removal with warm library and CSS asset caches.
   */
  public function testChangeOverrides(): void {
    $assets = (new AttachedAssets())->setLibraries(['bayberry/global']);
    $resolver = $this->container->get('asset.resolver');
    $discovery = $this->container->get('library.discovery');
    $urls = function () use ($assets, $resolver, $discovery): array {
      $files = array_column($resolver->getCssAssets($assets, FALSE), 'data');
      $aggregates = array_column($resolver->getCssAssets($assets, TRUE), 'data');
      // Persist and reset in-memory definitions like the end of a request.
      $discovery->destruct();
      $discovery->reset();
      return [$files, $aggregates];
    };
    $initial = $urls();
    $name = 'core.design_token.page_width';
    $this->container->get('plugin.manager.config_action')->applyAction('create', $name, [
      'path' => 'page-width',
      'type' => 'dimension',
      'scopes' => [':root' => ['value' => 56, 'unit' => 'rem']],
    ]);
    $created = $urls();
    $this->assertSame(':root{--page-width:56rem;}', $this->css());
    $this->assertCount(count($initial[0]) + 1, $created[0]);
    $this->assertNotSame($initial[1], $created[1]);

    $cache = $this->container->get('cache.default');
    $cache->set('token_library', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['library_info']);
    $cache->set('token_page', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['config:design_token_list']);
    $this->config($name)->save();
    $this->assertNotFalse($cache->get('token_library'));
    $this->assertNotFalse($cache->get('token_page'));

    $this->config($name)->set('scopes.:root.value', 60)->save();
    $this->assertFalse($cache->get('token_library'));
    $this->assertFalse($cache->get('token_page'));
    $changed = $urls();
    $this->assertNotSame($created[0], $changed[0]);
    $this->assertNotSame($created[1], $changed[1]);
    $this->assertSame(':root{--page-width:60rem;}', $this->css());
    $this->config($name)->delete();
    $this->assertSame($initial, $urls());
    $this->assertSame('', $this->css());
  }

  /**
   * Tests a real config import, including core's omitted unit default.
   */
  public function testConfigImport(): void {
    $this->installConfig(['system']);
    $this->config('system.theme')->set('default', 'bayberry')->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('design_token');
    $token = $storage->create([
      'id' => 'spacing_section',
      'path' => 'spacing.section',
      'type' => 'dimension',
      'scopes' => [':root' => ['value' => 5, 'unit' => 'rem']],
    ]);
    $token->save();
    $sync = $this->container->get('config.storage.sync');
    $this->copyConfig($this->container->get('config.storage'), $sync);
    $name = $token->getConfigDependencyName();
    $data = $sync->read($name);
    $data['scopes'][':root'] = ['value' => 48];
    $sync->write($name, $data);
    $this->assertSame(':root{--spacing-section:5rem;}', $this->css());
    $this->configImporter()->import();
    $this->assertSame(':root{--spacing-section:48px;}', $this->css());
  }

  /**
   * Tests immutable filenames, recovery and retention of the current file.
   */
  public function testAssetLifecycle(): void {
    $files = $this->container->get(BrandStylesheet::class);
    $this->assertNull($files->ensure(''));
    $this->assertDirectoryDoesNotExist(BrandStylesheet::directory());
    $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'weight',
      'path' => 'font-weight.bold',
      'type' => 'fontWeight',
      'scopes' => [':root' => 900],
    ])->save();
    $css = $this->css();
    $current = $files->ensure($css);
    $this->assertSame(':root{--font-weight-bold:900;}', $css);
    $this->assertFileExists('assets://ecms_brand/' . basename($current));
    $this->container->get('file_system')->delete($current);
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertSame($css, $this->css());
    $old = $files->ensure(':root{--font-weight-bold:600;}');
    $recent = $files->ensure(':root{--font-weight-bold:800;}');
    $unrelated = BrandStylesheet::directory() . '/other.css';
    foreach ([$current, $old, $unrelated] as $path) {
      touch($path, 1);
    }
    clearstatcache();
    $this->assertSame($current, $files->ensure($css));
    $this->assertSame(1, filemtime($current));
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertFileDoesNotExist($old);
    $this->assertFileExists($current);
    $this->assertFileExists($recent);
    $this->assertFileExists($unrelated);

    // Cron renewed the current version even though discovery was cached.
    $this->config('core.design_token.weight')->set('scopes.:root', 700)->save();
    $this->assertNotSame($css, $this->css());
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertFileExists($current);
  }

  /**
   * Cron must keep a version reactivated and replaced between two runs.
   */
  public function testBriefRollbackBetweenCronRuns(): void {
    $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'weight',
      'path' => 'font-weight.bold',
      'type' => 'fontWeight',
      'scopes' => [':root' => 900],
    ])->save();
    $discovery = $this->container->get('library.discovery');
    $current = static fn () => $discovery->getLibraryByName('bayberry', 'global')['ecms_brand'];
    $first = $current();
    $config = $this->config('core.design_token.weight');
    $config->set('scopes.:root', 700)->save();
    $second = $current();
    $this->assertNotSame($first, $second);

    // The inactive version reaches its cleanup deadline before the next run.
    touch($first, 1);
    clearstatcache();
    $config->set('scopes.:root', 900)->save();
    $this->assertSame($first, $current());
    $config->set('scopes.:root', 700)->save();
    $this->assertSame($second, $current());
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertFileExists($first);
    $this->assertSame(':root{--font-weight-bold:900;}', file_get_contents($first));

    // Once unused for another interval it is eligible for cleanup again.
    touch($first, 1);
    clearstatcache();
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertFileDoesNotExist($first);
    $this->assertFileExists($second);
  }

  /**
   * A second site's asset storage and cleanup never affect the first site.
   */
  public function testSiteAssetDirectories(): void {
    $files = $this->container->get(BrandStylesheet::class);
    $css = ':root{--page-width:60rem;}';
    $first = $files->ensure($css);
    $this->setSetting('file_assets_path', dirname(BrandStylesheet::directory()) . '/second-site');
    $second = $files->ensure($css);
    $this->assertNotSame($first, $second);
    $this->assertSame(basename($first), basename($second));
    $this->assertSame($css, file_get_contents($second));
    $files->prune(NULL, time() + 1);
    $this->assertFileDoesNotExist($second);
    $this->assertFileExists($first);
  }

  /**
   * The shared theme still works if core lacks the experimental entity type.
   */
  public function testWithoutTokenApi(): void {
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('hasDefinition')->with('design_token')->willReturn(FALSE);
    $manager->expects($this->never())->method('getStorage');
    $hooks = new DesignTokenHooks($manager, $this->container->get(BrandStylesheet::class), $this->container->get('logger.factory'));
    $libraries = ['global' => ['css' => ['theme' => ['dist/bayberry.css' => []]]]];
    $before = $libraries;
    $hooks->libraryInfoAlter($libraries, 'bayberry');
    $this->assertSame($before, $libraries);
    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);
    $this->assertSame([], $attachments);
  }

  /**
   * A failed write must never advertise a broken URL or strand the defaults.
   */
  public function testWriteFailure(): void {
    $this->assertSame('', $this->css());
    $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'body',
      'path' => 'leading.body',
      'type' => 'number',
      'scopes' => [':root' => 1.75],
    ])->save();
    $directory = BrandStylesheet::directory();
    // Block creation of the directory without modifying filesystem permissions.
    touch($directory);
    $this->assertSame('', $this->css());
    $cache = $this->container->get('cache.default');
    $cache->set('token_page', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['config:design_token_list']);
    $this->container->get('file_system')->delete($directory);
    $this->hooks(BrandAssetHooks::class)->cron();
    $this->assertSame(':root{--leading-body:1.75;}', $this->css());
    $this->assertFalse($cache->get('token_page'));

    // Another library rebuild can repair the file before cron sees the failure.
    $this->container->get('file_system')->deleteRecursive($directory);
    touch($directory);
    $this->container->get('library.discovery')->clear();
    $this->assertSame('', $this->css());
    $cache->set('token_page', TRUE, CacheBackendInterface::CACHE_PERMANENT, ['config:design_token_list']);
    $this->container->get('file_system')->delete($directory);
    $this->container->get('library.discovery')->clear();
    $this->assertSame(':root{--leading-body:1.75;}', $this->css());
    $this->assertFalse($cache->get('token_page'));
  }

  /**
   * Invalid input must not reach core's typed plugins or affect other paths.
   */
  public function testDeterministicOverrides(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('design_token');
    $create = static fn (string $path, string $type, mixed $value) => $storage->create([
      'path' => $path,
      'type' => $type,
      'scopes' => [':root' => $value],
    ]);
    $tokens = [
      $create('leading.body', 'number', 1.5),
      $create('spacing.stack', 'dimension', ['value' => 0, 'unit' => 'rem']),
      $create('spacing.section', 'dimension', ['value' => 2, 'unit' => 'em']),
      $create('text.h1-min', 'dimension', ['value' => '3; color:red']),
      $create('text.h2-min', 'dimension', ['value' => -1]),
      $create('text.h2-max', 'dimension', ['unit' => 'rem']),
      $create('font-weight.bold', 'fontWeight', 1001),
      $create('leading.heading', 'number', INF),
      $create('page-width', 'dimension', ['value' => 72]),
      $create('page-width', 'dimension', ['value' => 85]),
      $storage->create([
        'path' => 'font-weight.medium',
        'type' => 'fontWeight',
        'scopes' => [':root' => 500, '.extra' => 900],
      ]),
    ];
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->exactly(16))->method('warning');
    $resolver = new DesignTokenResolver($logger);
    $expected = ':root{--spacing-stack:0rem;--leading-body:1.5;}';
    $this->assertSame($expected, $resolver->resolve($tokens));
    $this->assertSame($expected, $resolver->resolve(array_reverse($tokens)));
  }

  /**
   * Tests that overriding one end of a fluid heading moves the line between.
   */
  public function testFluidHeadingFollowsAnOverride(): void {
    $override = function (string $id, string $path, int|float $value, string $unit = 'rem'): string {
      $this->container->get('entity_type.manager')->getStorage('design_token')->create([
        'id' => $id,
        'path' => $path,
        'type' => 'dimension',
        'scopes' => [':root' => ['value' => $value, 'unit' => $unit]],
      ])->save();
      return $this->css();
    };

    // A size that isn't fluid needs no line.
    $this->assertStringNotContainsString('-fluid', $override('h3', 'text.h3', 2));

    // The default max is 4rem, so 640px sits halfway, at 56px. It was 52px
    // when the line still came from the default min.
    $css = $override('h1_min', 'text.h1-min', 3);
    $this->assertStringContainsString('--text-h1-min:3rem;', $css);
    $this->assertStringContainsString(':root{--text-h1-fluid:calc(2.5rem + 2.5vw);}', $css);
    $this->assertStringNotContainsString('--text-h2-fluid', $css);

    // With both ends overridden, the line joins the two new sizes.
    $css = $override('h1_max', 'text.h1-max', 80, 'px');
    $this->assertStringContainsString('--text-h1-fluid:calc(2rem + 5vw);', $css);

    // With only the max overridden, the default min (1.75rem) stays.
    $css = $override('h2_max', 'text.h2-max', 2.75);
    $this->assertStringContainsString('--text-h2-fluid:calc(1.25rem + 2.5vw);', $css);
  }

  /**
   * Tests a size with no unit, which core reads as px.
   */
  public function testFluidHeadingWithoutUnit(): void {
    $token = $this->container->get('entity_type.manager')->getStorage('design_token')->create([
      'id' => 'h1_min',
      'path' => 'text.h1-min',
      'type' => 'dimension',
      'scopes' => [':root' => ['value' => 48]],
    ]);
    // A recipe or a config import saves the config as written. Any other save
    // fills in the unit.
    $token->setSyncing(TRUE)->save();

    $css = $this->css();
    $this->assertStringContainsString('--text-h1-min:48px;', $css);
    $this->assertStringContainsString('--text-h1-fluid:calc(2.5rem + 2.5vw);', $css);
  }

  /**
   * Tests the line against the cases the build is tested with.
   */
  public function testFluidLineMatchesTheBuild(): void {
    $fixture = json_decode(file_get_contents(dirname(__DIR__, 2) . '/fixtures/fluid-type.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $size = static function (string $size): array {
      sscanf($size, '%f%s', $value, $unit);
      return ['value' => $value, 'unit' => $unit];
    };
    $this->assertNotEmpty($fixture['cases']);
    foreach ($fixture['cases'] as $case) {
      $this->assertSame($case['line'], DesignTokenResolver::fluidLine($size($case['min']), $size($case['max'])), $case['name']);
    }
  }

  /**
   * Tests that only declared tokens, at :root, are attached.
   */
  public function testUndeclaredOverridesAreDropped(): void {
    $declared = DesignTokenResolver::declared();
    $this->assertSame('dimension', $declared['spacing.section']);
    $this->assertSame('fontWeight', $declared['font-weight.extrabold']);
    $this->assertArrayNotHasKey('font.display', $declared);

    $storage = $this->container->get('entity_type.manager')->getStorage('design_token');
    // A font is the brand's choice, not a token.
    $storage->create([
      'id' => 'font_display',
      'path' => 'font.display',
      'type' => 'fontFamily',
      'scopes' => [':root' => ['Comic Sans MS']],
    ])->save();
    // A declared token, but for one part of the page.
    $storage->create([
      'id' => 'spacing_section',
      'path' => 'spacing.section',
      'type' => 'dimension',
      'scopes' => ['#need-help' => ['value' => 2, 'unit' => 'rem']],
    ])->save();
    // A fluid size with no value for any scope.
    $storage->create([
      'id' => 'h1_min',
      'path' => 'text.h1-min',
      'type' => 'dimension',
      'scopes' => [],
    ])->save();
    // A declared token with another type.
    $storage->create([
      'id' => 'prose_width',
      'path' => 'prose-width',
      'type' => 'fontWeight',
      'scopes' => [':root' => 900],
    ])->save();

    $attachments = [];
    $this->hooks(DesignTokenHooks::class)->pageAttachmentsAlter($attachments);
    $this->assertContains('config:design_token_list', $attachments['#cache']['tags']);
    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertSame('', $this->css());
  }

}
