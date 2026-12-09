<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Service\Injector;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex_injector\Service\Injector\InjectorFileManager;
use Drupal\apex_injector\Service\Injector\InjectorOptionsProvider;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Two themes' injected code must never collide on disk.
 *
 * The three files (`inline.css`, `dynamic.css`, `dynamic.js`) must live at a
 * per-theme path, or saving theme B's settings would overwrite theme A's
 * stored code while A's own enable flag still pointed at it. This class is
 * the one place that decides the real path for a read, a write or a delete,
 * so the isolation is proved at its source (the settings-form and render
 * layers are covered by Functional tests).
 *
 * `ApexCssFileManagerInterface` (the collaborator ::writeDynamicCssFile() and
 * ::writeDynamicJsFile() delegate to) is mocked: its own file mechanics are
 * covered by `ApexCssFileManagerRegistrationTest`. What this class alone
 * does is build a different URI per theme and hand it to that collaborator.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_injector')]
#[CoversClass(InjectorFileManager::class)]
final class InjectorFileManagerPerThemeIsolationTest extends UnitTestCase {

  /**
   * The manager under test.
   */
  private InjectorFileManager $manager;

  /**
   * A real temporary directory standing in for the public:// filesystem.
   *
   * ::readInlineCssFile() and its siblings call is_file() and
   * file_get_contents() directly on what FileSystemInterface::realpath()
   * returns, so a real directory is simpler than mocking those functions.
   */
  private string $fixtureRoot;

  /**
   * In-memory stand-in for the two files ApexCssFileManagerInterface owns.
   *
   * @var array<string, string>
   */
  private array $dynamicStore = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->fixtureRoot = sys_get_temp_dir() . '/apex_injector_test_'
      . bin2hex(random_bytes(8));
    mkdir($this->fixtureRoot, 0777, TRUE);
    $this->dynamicStore = [];

    $fileSystem = $this->createMock(FileSystemInterface::class);
    $fileSystem->method('realpath')->willReturnCallback(
      fn (string $uri): string => $this->mapUri($uri),
    );
    $fileSystem->method('prepareDirectory')->willReturnCallback(
      function (string &$directory): bool {
        $real = $this->mapUri($directory);
        return is_dir($real) || mkdir($real, 0777, TRUE);
      },
    );
    $fileSystem->method('delete')->willReturnCallback(
      function (string $uri): void {
        $real = $this->mapUri($uri);
        if (is_file($real)) {
          unlink($real);
        }
      },
    );
    $fileSystem->method('saveData')->willReturnCallback(
      function (string $data, string $destination): string {
        $real = $this->mapUri($destination);
        $this->ensureParentDirectory($real);
        file_put_contents($real, $data);
        return $destination;
      },
    );

    // Mirrors the real ApexCssFileManager closely enough: a written asset is
    // a real file on disk, looked up by the same base URI.
    $cssFileManager = $this->createMock(ApexCssFileManagerInterface::class);
    $cssFileManager->method('write')->willReturnCallback(
      function (string $uri, string $contents): string {
        $real = $this->mapUri($uri);
        $this->ensureParentDirectory($real);
        file_put_contents($real, $contents);
        $this->dynamicStore[$uri] = $contents;
        return $uri;
      },
    );
    $cssFileManager->method('getUri')->willReturnCallback(
      fn (string $uri): ?string => array_key_exists($uri, $this->dynamicStore) ? $uri : NULL,
    );
    $cssFileManager->method('delete')->willReturnCallback(
      function (string $uri): void {
        $real = $this->mapUri($uri);
        if (is_file($real)) {
          unlink($real);
        }
        unset($this->dynamicStore[$uri]);
      },
    );

    $this->manager = new InjectorFileManager(
      $fileSystem,
      $this->createMock(LoggerInterface::class),
      $cssFileManager,
      $this->createMock(LibraryDiscoveryCollector::class),
      new InjectorOptionsProvider(),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->removeRecursively($this->fixtureRoot);
    parent::tearDown();
  }

  /**
   * Maps a `public://apex_injector/...` URI onto the real temp directory.
   *
   * @param string $uri
   *   The stream URI or directory URI to map.
   *
   * @return string
   *   The real filesystem path standing in for it.
   */
  private function mapUri(string $uri): string {
    return $this->fixtureRoot . substr($uri, strlen('public://apex_injector'));
  }

  /**
   * Creates the directory a real file path lives in, if it is missing.
   *
   * @param string $realPath
   *   The real filesystem path a file is about to be written to.
   */
  private function ensureParentDirectory(string $realPath): void {
    $directory = dirname($realPath);
    if (!is_dir($directory)) {
      mkdir($directory, 0777, TRUE);
    }
  }

  /**
   * Deletes a directory tree, used only to clean up after the test.
   *
   * @param string $path
   *   The directory to remove.
   */
  private function removeRecursively(string $path): void {
    if (!is_dir($path)) {
      return;
    }
    $items = scandir($path);
    if ($items === FALSE) {
      return;
    }
    foreach ($items as $item) {
      if ($item === '.' || $item === '..') {
        continue;
      }
      $child = $path . '/' . $item;
      is_dir($child) ? $this->removeRecursively($child) : unlink($child);
    }
    rmdir($path);
  }

  /**
   * Two themes' inline CSS files are readable independently after both write.
   *
   * With a single shared path, theme A's read would return theme B's content.
   */
  public function testInlineCssIsIsolatedPerTheme(): void {
    $this->manager->writeInlineCssFile('theme_a', '.a{color:red}');
    $this->manager->writeInlineCssFile('theme_b', '.b{color:blue}');

    $this->assertSame('.a{color:red}', $this->manager->readInlineCssFile('theme_a'));
    $this->assertSame('.b{color:blue}', $this->manager->readInlineCssFile('theme_b'));
  }

  /**
   * Deleting one theme's inline CSS leaves the other theme's untouched.
   */
  public function testDeletingOneThemesInlineCssDoesNotTouchAnother(): void {
    $this->manager->writeInlineCssFile('theme_a', '.a{color:red}');
    $this->manager->writeInlineCssFile('theme_b', '.b{color:blue}');

    $this->manager->deleteInlineCssFile('theme_a');

    $this->assertFalse($this->manager->inlineCssFileExists('theme_a'));
    $this->assertTrue($this->manager->inlineCssFileExists('theme_b'));
    $this->assertSame('.b{color:blue}', $this->manager->readInlineCssFile('theme_b'));
  }

  /**
   * The dynamic CSS leg is isolated too, via the per-theme URI it is handed.
   */
  public function testDynamicCssIsIsolatedPerTheme(): void {
    $this->manager->writeDynamicCssFile('theme_a', '.a{color:red}');
    $this->manager->writeDynamicCssFile('theme_b', '.b{color:blue}');

    $this->assertSame('.a{color:red}', $this->manager->readDynamicCssFile('theme_a'));
    $this->assertSame('.b{color:blue}', $this->manager->readDynamicCssFile('theme_b'));
    $this->assertNotSame(
      $this->manager->getDynamicCssAssetUri('theme_a'),
      $this->manager->getDynamicCssAssetUri('theme_b'),
    );
  }

  /**
   * The dynamic JS leg is isolated too.
   */
  public function testDynamicJsIsIsolatedPerTheme(): void {
    $this->manager->writeDynamicJsFile('theme_a', 'window.a = 1;');
    $this->manager->writeDynamicJsFile('theme_b', 'window.b = 1;');

    $this->assertSame('window.a = 1;', $this->manager->readDynamicJsFile('theme_a'));
    $this->assertSame('window.b = 1;', $this->manager->readDynamicJsFile('theme_b'));
  }

  /**
   * A theme with nothing written reads empty, even after a sibling writes.
   *
   * The fresh-install control: an unrelated theme's save must not make an
   * unconfigured theme "have" injected code.
   */
  public function testAnUnconfiguredThemeStaysEmptyAfterASiblingWrites(): void {
    $this->manager->writeInlineCssFile('theme_a', '.a{color:red}');

    $this->assertSame('', $this->manager->readInlineCssFile('theme_never_touched'));
    $this->assertFalse($this->manager->inlineCssFileExists('theme_never_touched'));
  }

}
