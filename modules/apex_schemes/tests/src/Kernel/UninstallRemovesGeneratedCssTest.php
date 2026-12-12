<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\Core\File\FileSystemInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalling takes this module's stylesheets and nothing else.
 *
 * Cleanup must match the names the writers produce: predefined schemes are
 * written to
 * `public://apex/schemes/{category}-{id}--{mode}--{ground}--{hash}.css` and
 * custom ones to `public://apex/custom-{id}--{mode}--{ground}.css`, so a glob
 * of `public://apex/apex-*.css` leaves every generated file behind.
 *
 * The fixtures use the real filename shapes from the two writers
 * (YamlColorSchemeProvider::CSS_OUTPUT_DIR and ColorScheme::getCssUri()); an
 * `apex-something.css` fixture would pass against the old code.
 *
 * `region-colors.css` is the control: `public://apex/` is shared, so a cleanup
 * that removed the directory would pass every deletion assertion while
 * destroying another module's file.
 *
 * hook_uninstall() is invoked through the module installer, so what is
 * measured is what a real uninstall does.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class UninstallRemovesGeneratedCssTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * The files a real site accumulates, in the shapes its writers produce.
   *
   * @var array<string, string>
   */
  private const FIXTURES = [
    // A generated predefined scheme, from YamlColorSchemeProvider.
    'predefined' => 'public://apex/schemes/ecommerce-tech-retailer--light--neutral--154f5ac1.css',
    // A second one, so a fix that deletes only the first is caught.
    'predefined_dark' => 'public://apex/schemes/classic-charcoal-gray--dark--neutral--0a1b2c3d.css',
    // A custom scheme, from ColorScheme::getCssUri().
    'custom' => 'public://apex/custom-my-brand--light--neutral.css',
    // The flat shape written before mode and ground joined the name.
    'custom_legacy' => 'public://apex/custom-old-brand.css',
    // An AI upload, in the directory the managed-file widget creates.
    'ai_upload' => 'public://apex_scheme_ai/inspiration.png',
    // THE CONTROL: not this module's file, and it must survive.
    'other_module' => 'public://apex/region-colors.css',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex_schemes']);

    $fileSystem = $this->container->get('file_system');
    foreach (self::FIXTURES as $key => $uri) {
      if (!is_string($key)) {
        continue;
      }
      $directory = dirname($uri);
      $fileSystem->prepareDirectory(
        $directory,
        FileSystemInterface::CREATE_DIRECTORY,
      );
      file_put_contents($uri, '/* fixture */');
      $this->assertFileExists(
        (string) $fileSystem->realpath($uri),
        $key . ' fixture was not written',
      );
    }
  }

  /**
   * A real uninstall removes what this module wrote, and only that.
   */
  public function testUninstallRemovesEveryGeneratedStylesheet(): void {
    $fileSystem = $this->container->get('file_system');

    // Resolved first: realpath() answers FALSE for a path that no longer
    // exists.
    $paths = [];
    foreach (self::FIXTURES as $key => $uri) {
      $paths[$key] = (string) $fileSystem->realpath($uri);
    }
    $schemesDir = (string) $fileSystem->realpath('public://apex/schemes');
    // The garbage collector's record must not outlive the module either.
    $this->container->get('state')->set('apex_schemes.unused_stylesheets', ['public://apex/schemes/x.css' => 1]);

    $this->container->get('module_installer')->uninstall(['apex_schemes']);

    $this->assertNull(
      $this->container->get('state')->get('apex_schemes.unused_stylesheets'),
      'The unused-stylesheet record survived the uninstall.',
    );

    $removed = [
      'predefined',
      'predefined_dark',
      'custom',
      'custom_legacy',
      'ai_upload',
    ];
    foreach ($removed as $key) {
      $this->assertFileDoesNotExist(
        $paths[$key],
        $key . ' survived the uninstall',
      );
    }

    // The directory itself, not only its contents: it is this module's alone.
    $this->assertDirectoryDoesNotExist($schemesDir);

    // The control: deleting public://apex/ wholesale fails only here.
    $this->assertFileExists(
      $paths['other_module'],
      "the shared apex/ directory lost a file that is not this module's",
    );
  }

}
