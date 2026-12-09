<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Schema;

use Drupal\apex_layout\Service\Layout\LayoutCssGenerator;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins LayoutCssGenerator's full-width key literals to apex_width's spelling.
 *
 * Apex_width owns those key names. This module reads five of them as literals
 * on purpose: apex_layout.info.yml declares only apex:apex and
 * apex:apex_theme_settings, so referencing ApexWidthDefaults in shipped code
 * would be an undeclared sibling dependency and a fatal if apex_width is
 * uninstalled. Reading an absent theme setting is harmless.
 *
 * The literals cannot notice when the owner renames a key: the consumer would
 * read NULL and quietly stop lifting the site-width cap. This test detects
 * that. The dependency is test-only, which is legitimate because tests never
 * ship and the PHPUnit bootstrap autoloads every module's namespace.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutCssGenerator::class)]
#[Group('apex_layout')]
final class FullwidthSettingKeyDriftTest extends UnitTestCase {

  /**
   * Each literal matches the key apex_width declares for that short name.
   */
  public function testEveryLiteralMatchesTheOwnersKey(): void {
    $owned = ApexWidthDefaults::fullwidthSettingKeys();

    foreach ($this->literals() as $short => $key) {
      $this->assertArrayHasKey(
        $short,
        $owned,
        "LayoutCssGenerator::FULLWIDTH_SETTINGS reads '{$short}', which "
        . 'apex_width no longer offers a full-width control for.',
      );
      $this->assertSame(
        $owned[$short],
        $key,
        "LayoutCssGenerator::FULLWIDTH_SETTINGS['{$short}'] is '{$key}' but "
        . "apex_width declares '{$owned[$short]}'. The literal reads an "
        . 'absent setting, so the container silently never goes full width.',
      );
    }
  }

  /**
   * The literals are a subset of the owner's keys, never a superset.
   */
  public function testTheLiteralsAreASubsetOfWhatTheOwnerDeclares(): void {
    $unknown = array_diff(
      $this->literals(),
      ApexWidthDefaults::fullwidthSettingKeys(),
    );

    $this->assertSame(
      [],
      $unknown,
      'These keys are read here but declared nowhere in apex_width: '
      . implode(', ', $unknown),
    );
  }

  /**
   * Reads the generator's private key map.
   *
   * Read by reflection because a retyped copy would go green against itself.
   *
   * @return array<string, string>
   *   Short container name => theme setting key.
   */
  private function literals(): array {
    $reflection = new \ReflectionClassConstant(
      LayoutCssGenerator::class,
      'FULLWIDTH_SETTINGS',
    );

    /** @var array<string, string> $value */
    $value = $reflection->getValue();

    return $value;
  }

}
