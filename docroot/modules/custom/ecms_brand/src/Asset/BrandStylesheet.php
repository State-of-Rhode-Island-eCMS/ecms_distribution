<?php

declare(strict_types=1);

namespace Drupal\ecms_brand\Asset;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\Exception\FileWriteException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\AssetsStream;
use Psr\Log\LoggerInterface;

/**
 * Publishes immutable site stylesheets in Drupal's local asset storage.
 */
final class BrandStylesheet {

  public function __construct(
    private readonly FileSystemInterface $files,
    private readonly LoggerInterface $logger,
    private readonly CacheTagsInvalidatorInterface $cacheTags,
  ) {}

  /**
   * Directory under assets://, relative to the Drupal root.
   *
   * Canvas also fetches library paths directly in the browser. An assets://
   * URI works in Drupal's CSS renderer but results in a 404 on that request.
   */
  public static function directory(): string {
    return AssetsStream::basePath() . '/ecms_brand';
  }

  /**
   * Records the expected file so cron can repair a missing or failed write.
   */
  public function attach(array &$library, string $css): void {
    $path = $this->ensure($css);
    $library['ecms_brand'] = $path ?? FALSE;
    if ($path !== NULL) {
      // A rollback can select an old file and switch away again before cron.
      // Record its use at library discovery, even when no write was needed.
      $this->markInUse($path);
      $library['css']['theme']['/' . $path] = [];
    }
  }

  /**
   * Returns the stylesheet path, or NULL to keep the theme defaults.
   */
  public function ensure(string $css): ?string {
    if ($css === '') {
      return NULL;
    }
    $directory = self::directory();
    $uri = $directory . '/tokens-' . hash('sha256', $css) . '.css';
    if (is_file($uri)) {
      return $uri;
    }

    // Stage on the same filesystem. Two cold requests can safely publish
    // identical bytes to the same name without exposing a partial file.
    $temporary = $directory . '/.tokens-' . bin2hex(random_bytes(16)) . '.tmp';
    try {
      if (!$this->files->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
        throw new FileWriteException("Cannot prepare $directory.");
      }
      if (@file_put_contents($temporary, $css) !== strlen($css)) {
        throw new FileWriteException("Cannot write $uri.");
      }
      $this->files->move($temporary, $uri, FileExists::Replace);
      // Pages cached while the file was missing or could not be written lack
      // the overrides. Any library rebuild can repair it, not only cron.
      $this->cacheTags->invalidateTags(['config:design_token_list']);
      return $uri;
    }
    catch (FileException $e) {
      $this->logger->error('Cannot publish design tokens. @message', ['@message' => $e->getMessage()]);
      return NULL;
    }
    finally {
      if (is_file($temporary)) {
        $this->files->unlink($temporary);
      }
    }
  }

  /**
   * Records the last known use of a stylesheet without changing its content.
   */
  private function markInUse(string $path): void {
    if (!@touch($path)) {
      $this->logger->warning('Cannot refresh the retention timestamp for @path.', ['@path' => $path]);
    }
  }

  /**
   * Keeps the current file and recent versions referenced by cached pages.
   *
   * Renew the current file even when library discovery has stayed cached.
   */
  public function prune(?string $current, int $cutoff): void {
    if (!is_dir(self::directory())) {
      return;
    }
    foreach (new \DirectoryIterator(self::directory()) as $file) {
      if (!$file->isFile() || !preg_match('/^tokens-[a-f0-9]{64}\.css$/D', $file->getFilename())) {
        continue;
      }
      if ($file->getPathname() === $current) {
        $this->markInUse($current);
      }
      elseif ($file->getMTime() < $cutoff) {
        $this->files->delete($file->getPathname());
      }
    }
  }

}
