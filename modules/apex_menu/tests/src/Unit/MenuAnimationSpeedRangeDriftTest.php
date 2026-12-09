<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The schema's animation-speed Range matches the constants that own it.
 *
 * Four layers must agree: the form's `#min`/`#max`
 * (`ApexMenuBlock.php:596-597`) and the render-time clamp
 * (`ApexMenuDefaults::animationSpeed()`) read
 * `ApexMenuDefaults::ANIMATION_SPEED_MS`, and the schema Range must match.
 *
 * Nothing in this tree is `FullyValidatable`, so per `SOURCE-OF-TRUTH.md` the
 * constraint is the declared contract plus the import-time half, not a
 * per-save guard. An unenforced declaration drifts silently, hence the pin.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class MenuAnimationSpeedRangeDriftTest extends UnitTestCase {

  /**
   * Both speed keys declare a Range equal to their owning constants.
   */
  public function testTheSchemaRangesMatchTheOwningConstants(): void {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_menu.schema.yml';
    $this->assertFileExists($file);

    $schema = Yaml::decode((string) file_get_contents($file));

    // The key is `block.settings.apex_menu_block:*` -- BLOCK settings, and
    // YAML consumes the trailing colon the file shows, so the parsed key has
    // one where the file has two. Read off disk, not guessed: four schema keys
    // were guessed wrong across this week's drift tests and the controls
    // caught every one.
    $mapping = $schema['block.settings.apex_menu_block:*']['mapping'] ?? NULL;
    $this->assertIsArray(
      $mapping,
      'The block settings schema key moved; everything below reads through it.',
    );

    $checked = 0;
    foreach (ApexMenuDefaults::ANIMATION_SPEED_MS as $key => $bounds) {
      $range = $mapping[$key]['constraints']['Range'] ?? NULL;

      $this->assertIsArray(
        $range,
        sprintf('%s declares no Range, so any integer is schema-legal while '
          . 'the form and the clamp both hold it to %d-%d.',
          $key, $bounds['min'], $bounds['max']),
      );
      $this->assertSame($bounds['min'], $range['min'] ?? NULL, $key . ' min');
      $this->assertSame($bounds['max'], $range['max'] ?? NULL, $key . ' max');

      // The shipped default must sit inside its own declared bounds: a
      // contract that excludes the value the module ships is worse than none.
      $this->assertGreaterThanOrEqual($bounds['min'], $bounds['default']);
      $this->assertLessThanOrEqual($bounds['max'], $bounds['default']);
      $checked++;
    }

    // CONTROL for the loop: zero keys checked and zero mismatches found are
    // the same empty result.
    $this->assertSame(
      count(ApexMenuDefaults::ANIMATION_SPEED_MS),
      $checked,
      'Fewer keys were examined than the owner declares.',
    );
    $this->assertGreaterThan(0, $checked);
  }

}
