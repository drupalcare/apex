<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The block's integer settings have one set of bounds, and they hold.
 *
 * WHY THIS EXISTS. The form bounded the first-link size to 6-200 and the menu
 * level/depth to 1-9 / 0-9, but the schema declared bare integers and the
 * values were only cast, so a config import could store anything
 * (DEFECTS.md apex_menu #4, verified 2026-09-27). ApexMenuDefaults::
 * INTEGER_RANGES now owns the numbers; this pins the schema to it.
 */
#[Group('apex_menu')]
final class MenuIntegerRangeDriftTest extends UnitTestCase {

  /**
   * Every key declares a Range equal to its owning constant.
   */
  public function testTheSchemaRangesMatchTheOwningConstants(): void {
    $schema = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/config/schema/apex_menu.schema.yml',
    ));
    $mapping = $schema['block.settings.apex_menu_block:*']['mapping'] ?? NULL;
    $this->assertIsArray($mapping, 'The block settings schema key moved.');

    $checked = 0;
    foreach (ApexMenuDefaults::INTEGER_RANGES as $key => $bounds) {
      $range = $mapping[$key]['constraints']['Range'] ?? NULL;
      $this->assertIsArray($range, $key . ' declares no Range.');
      $this->assertSame($bounds['min'], $range['min'] ?? NULL, $key . ' min');
      $this->assertSame($bounds['max'], $range['max'] ?? NULL, $key . ' max');
      $this->assertGreaterThanOrEqual($bounds['min'], $bounds['default']);
      $this->assertLessThanOrEqual($bounds['max'], $bounds['default']);
      $checked++;
    }

    // Control: zero keys checked and zero mismatches look the same.
    $this->assertSame(count(ApexMenuDefaults::INTEGER_RANGES), $checked);
    $this->assertGreaterThan(0, $checked);
  }

  /**
   * Out-of-range and non-numeric values are brought back inside.
   */
  public function testClampHoldsTheBounds(): void {
    $this->assertSame(200, ApexMenuDefaults::clampInteger('menu__first_link_width', 5000));
    $this->assertSame(6, ApexMenuDefaults::clampInteger('menu__first_link_width', -3));
    $this->assertSame(1, ApexMenuDefaults::clampInteger('menu__level', 0));
    $this->assertSame(4, ApexMenuDefaults::clampInteger('menu__depth', '4'));
    $this->assertSame(0, ApexMenuDefaults::clampInteger('menu__depth', 'x'));
  }

}
