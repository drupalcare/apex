<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every optional config file apex_search ships is owned by apex_search.
 *
 * Without `dependencies.enforced.module: [apex_search]`, uninstalling the
 * module leaves the /search view, the index and the DB server behind. The
 * search_api stack is optional, so this reads the YAML instead of installing
 * it. Suite convention: every other optional file already carries the key.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class ShippedConfigEnforcedDependencyDriftTest extends TestCase {

  /**
   * Each optional file enforces the module, and the glob is not empty.
   */
  public function testEveryOptionalFileEnforcesTheModule(): void {
    $files = glob(dirname(__DIR__, 3) . '/config/optional/*.yml');
    self::assertIsArray($files);
    // Control: the search must find the three shipped files, or a wrong path
    // would pass vacuously.
    self::assertCount(3, $files, 'config/optional should hold the view, index and server.');

    foreach ($files as $file) {
      $data = Yaml::parseFile($file);
      self::assertIsArray($data);
      self::assertContains(
        'apex_search',
        $data['dependencies']['enforced']['module'] ?? [],
        basename($file) . ' must enforce apex_search.',
      );
    }
  }

}
