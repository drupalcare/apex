<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Service\Injector;

use Drupal\apex_injector\Service\Injector\InjectorOptionsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the per-theme URI shape.
 *
 * Every file manager operation asks this service for a theme's own path. If
 * two distinct theme names resolved to the same URI, the per-theme isolation
 * tests would pass for the wrong reason.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_injector')]
#[CoversClass(InjectorOptionsProvider::class)]
final class InjectorOptionsProviderTest extends UnitTestCase {

  /**
   * The service under test.
   */
  private InjectorOptionsProvider $provider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->provider = new InjectorOptionsProvider();
  }

  /**
   * The shared root is unchanged: it is the uninstall hook's directory.
   */
  public function testDirectoryUriIsTheSharedRoot(): void {
    $this->assertSame('public://apex_injector', $this->provider->getDirectoryUri());
  }

  /**
   * A theme's directory nests under the shared root, named for the theme.
   */
  public function testThemeDirectoryUriNestsUnderTheRoot(): void {
    $this->assertSame(
      'public://apex_injector/apex_theme',
      $this->provider->getThemeDirectoryUri('apex_theme'),
    );
    $this->assertSame(
      'public://apex_injector/apex_corporate',
      $this->provider->getThemeDirectoryUri('apex_corporate'),
    );
  }

  /**
   * Each of the three file URIs differs between two themes.
   *
   * The three methods take the theme name, so distinct themes cannot share a
   * path.
   */
  public function testEveryFileUriDiffersBetweenTwoThemes(): void {
    $a = 'apex_theme';
    $b = 'apex_corporate';

    $this->assertNotSame(
      $this->provider->getCssInlineFileUri($a),
      $this->provider->getCssInlineFileUri($b),
    );
    $this->assertNotSame(
      $this->provider->getCssDynamicFileUri($a),
      $this->provider->getCssDynamicFileUri($b),
    );
    $this->assertNotSame(
      $this->provider->getJsDynamicFileUri($a),
      $this->provider->getJsDynamicFileUri($b),
    );
  }

  /**
   * The three per-theme filenames live inside the theme's own subdirectory.
   */
  public function testFileUrisKeepTheStableFilenamesUnderTheThemeDirectory(): void {
    $this->assertSame(
      'public://apex_injector/apex_theme/inline.css',
      $this->provider->getCssInlineFileUri('apex_theme'),
    );
    $this->assertSame(
      'public://apex_injector/apex_theme/dynamic.css',
      $this->provider->getCssDynamicFileUri('apex_theme'),
    );
    $this->assertSame(
      'public://apex_injector/apex_theme/dynamic.js',
      $this->provider->getJsDynamicFileUri('apex_theme'),
    );
  }

}
