<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\Core\File\FileSystemInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalling the parent removes generated CSS, never editor uploads.
 *
 * Each sub-module deletes the files it writes, but nothing owned the
 * directory itself until `apex.install`. The fixtures use real filename
 * shapes, including the legacy hashed `region-backgrounds.<hash>.css`.
 *
 * `public://not-apex/keep.txt` is the control: a delete aimed too wide
 * (`public://`) passes every other assertion and fails only there.
 *
 * Uninstall runs through the module installer, so what is measured is what a
 * real uninstall does.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexUninstallRemovesGeneratedDirectoryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_theme_settings',
    'apex_color',
    'apex_injector',
  ];

  /**
   * Writes a fixture file, creating its directory.
   *
   * @param string $uri
   *   The stream URI to write.
   */
  private function writeFixture(string $uri): void {
    $fileSystem = $this->container->get('file_system');
    // prepareDirectory() takes its argument by reference.
    $directory = dirname($uri);
    $fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY,
    );
    file_put_contents($uri, '/* fixture */');
    $this->assertFileExists(
      (string) $fileSystem->realpath($uri),
      $uri . ' fixture was not written',
    );
  }

  /**
   * Uninstalling apex removes generated CSS and the then-empty directory.
   */
  public function testParentUninstallRemovesGeneratedCssAndEmptyDirectory(): void {
    $fileSystem = $this->container->get('file_system');
    $this->writeFixture('public://apex/region-colors.css');
    // The legacy hashed shape, from before the filename became stable.
    $this->writeFixture('public://apex/region-backgrounds.0a1b2c3d.css');
    $this->writeFixture('public://not-apex/keep.txt');

    $directory = (string) $fileSystem->realpath('public://apex');
    $keep = (string) $fileSystem->realpath('public://not-apex/keep.txt');

    $this->container->get('module_installer')->uninstall(['apex']);

    $this->assertDirectoryDoesNotExist($directory);
    // The control: deleting public:// wholesale fails only here.
    $this->assertFileExists($keep, 'a file outside public://apex was deleted');
  }

  /**
   * Editor uploads under public://apex survive, and so does their parent.
   *
   * The apex_builder file fields upload to `apex/<bundle>/<date>`.
   */
  public function testParentUninstallKeepsEditorUploads(): void {
    $fileSystem = $this->container->get('file_system');
    $this->writeFixture('public://apex/region-colors.css');
    $this->writeFixture('public://apex/page/2026-10/x.jpg');

    $css = (string) $fileSystem->realpath('public://apex/region-colors.css');
    $upload = (string) $fileSystem->realpath(
      'public://apex/page/2026-10/x.jpg'
    );
    $directory = (string) $fileSystem->realpath('public://apex');

    $this->container->get('module_installer')->uninstall(['apex']);

    $this->assertFileDoesNotExist($css);
    $this->assertFileExists($upload, 'an editor upload was deleted');
    $this->assertDirectoryExists($directory);
  }

  /**
   * Uninstalling apex when the directory never existed does not error.
   */
  public function testParentUninstallWithoutDirectory(): void {
    $this->assertDirectoryDoesNotExist(
      (string) $this->container->get('file_system')->realpath('public://apex')
    );
    $this->container->get('module_installer')->uninstall(['apex']);
    $this->assertFalse(
      $this->container->get('module_handler')->moduleExists('apex')
    );
  }

  /**
   * Uninstalling one sub-module leaves the parent directory and siblings.
   */
  public function testSubModuleUninstallLeavesSiblingsAndParentDir(): void {
    $fileSystem = $this->container->get('file_system');
    $this->writeFixture('public://apex_injector/apex_theme/inline.css');
    $this->writeFixture('public://apex/region-colors.css');

    $injectorFile = (string) $fileSystem->realpath(
      'public://apex_injector/apex_theme/inline.css'
    );
    $sibling = (string) $fileSystem->realpath(
      'public://apex/region-colors.css'
    );
    $directory = (string) $fileSystem->realpath('public://apex');

    $this->container->get('module_installer')->uninstall(['apex_injector']);

    $this->assertFileDoesNotExist($injectorFile);
    $this->assertFileExists($sibling, "a sibling's file was removed");
    $this->assertDirectoryExists($directory);
  }

}
