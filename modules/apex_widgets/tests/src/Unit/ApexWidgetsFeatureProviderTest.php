<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\Feature\ApexWidgetsFeatureProvider;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The feature provider tells the registry the truth about apex_widgets.
 *
 * GetLibraries() is a second statement of what apex_widgets.libraries.yml
 * declares, so the two are compared rather than trusted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidgetsFeatureProvider::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class ApexWidgetsFeatureProviderTest extends TestCase {

  /**
   * The module name is the real machine name.
   */
  public function testModuleNameIsTheDirectoryName(): void {
    $this->assertSame(
      basename(dirname(__DIR__, 3)),
      (new ApexWidgetsFeatureProvider())->getModuleName(),
    );
  }

  /**
   * No theme setting is claimed; the widgets store none.
   */
  public function testClaimsNoSettingsKeys(): void {
    $this->assertSame([], (new ApexWidgetsFeatureProvider())->getSettingsKeys());
  }

  /**
   * Declared libraries equal the libraries.yml keys, in file order.
   */
  public function testLibrariesMatchTheLibrariesFile(): void {
    $file = dirname(__DIR__, 3) . '/apex_widgets.libraries.yml';
    $declared = [];
    if (is_file($file)) {
      $parsed = Yaml::decode((string) file_get_contents($file));
      foreach (array_keys(is_array($parsed) ? $parsed : []) as $name) {
        $declared[] = 'apex_widgets/' . $name;
      }
    }

    $this->assertSame(
      $declared,
      (new ApexWidgetsFeatureProvider())->getLibraries(),
    );
  }

}
