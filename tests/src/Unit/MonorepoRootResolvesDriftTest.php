<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A run inside the APEX monorepo must find its root, never skip.
 *
 * The trait skips every governance test when monorepoRoot() is NULL. That is
 * right for the drupal.org package and wrong inside the monorepo, where a NULL
 * would switch the tests off with the suite still green (120 skips measured
 * 2026-12-10, because modules/apex is a symlink and __DIR__ is resolved).
 * This test fails when the run is plainly inside the monorepo, by the
 * environment variable or the working directory, yet the trait answers NULL.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class MonorepoRootResolvesDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Inside the monorepo (env or cwd walk) the root must resolve.
   */
  public function testRootResolvesWhenRunInsideTheMonorepo(): void {
    $module = realpath(dirname(__DIR__, 3));
    $hints = [];
    $env = getenv('APEX_MONOREPO_ROOT');
    if (is_string($env) && $env !== '') {
      $hints[] = $env;
    }
    $dir = getcwd();
    while (is_string($dir) && $dir !== '' && $dir !== dirname($dir)) {
      $hints[] = $dir;
      $dir = dirname($dir);
    }
    $inside = NULL;
    foreach ($hints as $hint) {
      $manifest = $hint . '/composer.json';
      $package = is_file($manifest) ? json_decode((string) file_get_contents($manifest), TRUE) : NULL;
      if (is_array($package) && ($package['name'] ?? NULL) === 'drupalcare/apex' && realpath($hint . '/modules/apex') === $module) {
        $inside = $hint;
        break;
      }
    }
    if ($inside === NULL) {
      $this->assertNull(self::monorepoRoot(), 'Outside the monorepo the trait answers NULL (the drupal.org package skips).');
      return;
    }
    $this->assertSame(rtrim($inside, '/'), self::monorepoRoot(), 'The run is inside the monorepo, so the trait must resolve its root.');
  }

}
