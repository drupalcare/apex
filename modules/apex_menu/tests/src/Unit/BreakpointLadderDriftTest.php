<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the ladder copies that PHP cannot own.
 *
 * The five-step ladder is owned by
 * {@see \Drupal\apex\Service\Breakpoint\BreakpointLadder}. The YAML copies
 * below cannot read a PHP constant, so they are pinned (as
 * `apex_layout.schema.yml` does for its Range literals).
 *
 * The second test has the teeth: `MenuTypeManager::getBreakpointOptions()`
 * offers a radio per ladder step, and each works only because
 * `apex_menu.libraries.yml` carries a matching `type-{type}-bp-{n}` entry with
 * a real stylesheet. A new step without fifteen library entries and three CSS
 * files offers a breakpoint that paints nothing (the defect behind
 * `normalizeBreakpoint()`); the schema, libraries file and CSS directory are
 * each valid alone, so no other gate sees it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class BreakpointLadderDriftTest extends UnitTestCase {

  /**
   * The menu types that ship a per-breakpoint stylesheet.
   *
   * `basic` is absent on purpose: it has no responsive variant, which is why
   * the libraries file carries 15 entries and not 20.
   */
  private const RESPONSIVE_TYPES = ['standard', 'sidebar', 'mega'];

  /**
   * The module directory.
   */
  private function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The schema's Choice list is exactly the canonical ladder, in order.
   */
  public function testSchemaChoiceListMatchesTheLadder(): void {
    $file = $this->moduleDir() . '/config/schema/apex_menu.schema.yml';
    $this->assertFileExists($file);

    // The key is `block.settings.apex_menu_block:*`: block settings, with
    // core's `:*` wildcard for a plugin derivative. The file writes it
    // `...:*:` and YAML consumes the trailing colon as the terminator, so the
    // parsed key has one colon where the file shows two.
    $schema = Yaml::decode((string) file_get_contents($file));
    $choices = $schema['block.settings.apex_menu_block:*']['mapping']['menu__breakpoint']['constraints']['Choice']['choices'] ?? NULL;

    // Control: a renamed key would make $choices NULL and assert nothing.
    $this->assertIsArray(
      $choices,
      'menu__breakpoint no longer declares a Choice constraint at the path this '
      . 'test reads. Either the schema moved or the constraint was dropped — '
      . 'and dropping it removes the import-time half of the guard, which is '
      . 'the half that catches hand-edited YAML.',
    );

    $this->assertSame(
      BreakpointLadder::configKeys(),
      array_values($choices),
      'The schema Choice list has drifted from BreakpointLadder::configKeys(). '
      . 'YAML cannot read a PHP constant, so this list is a copy by necessity '
      . 'and this assertion is the only thing keeping it honest.',
    );
  }

  /**
   * Every ladder step has a library and a stylesheet, for every type.
   */
  public function testEveryLadderStepHasALibraryAndAStylesheetPerType(): void {
    $dir = $this->moduleDir();
    $file = $dir . '/apex_menu.libraries.yml';
    $this->assertFileExists($file);

    $libraries = Yaml::decode((string) file_get_contents($file));

    // Control: an empty file would satisfy every "missing" check.
    $this->assertNotEmpty($libraries, 'apex_menu.libraries.yml parsed empty.');

    $missingLibraries = [];
    $missingFiles = [];
    foreach (self::RESPONSIVE_TYPES as $type) {
      foreach (BreakpointLadder::configKeys() as $step) {
        $name = sprintf('type-%s-bp-%s', $type, $step);
        if (!isset($libraries[$name])) {
          $missingLibraries[] = $name;
          continue;
        }
        foreach (array_keys($libraries[$name]['css']['theme'] ?? []) as $css) {
          if (!is_string($css) || !file_exists($dir . '/' . $css)) {
            $missingFiles[] = $name . ' -> ' . (string) $css;
          }
        }
      }
    }

    $this->assertSame(
      [],
      $missingLibraries,
      "A ladder step has no menu stylesheet library. The settings form will\n"
      . "offer that breakpoint and the menu will not respond at it — silently,\n"
      . "with no error anywhere. Missing:\n" . implode("\n", $missingLibraries),
    );
    $this->assertSame(
      [],
      $missingFiles,
      "A breakpoint library points at a stylesheet that is not on disk:\n"
      . implode("\n", $missingFiles),
    );

    // Control: the loop must be capable of reporting a miss.
    $this->assertArrayNotHasKey(
      'type-standard-bp-999',
      $libraries,
      'A library exists for a step that is not on the ladder.',
    );
    $this->assertCount(
      count(self::RESPONSIVE_TYPES) * count(BreakpointLadder::PX),
      array_filter(
        array_keys($libraries),
        static fn (string $k): bool => str_contains($k, '-bp-'),
      ),
      'The number of per-breakpoint libraries is not types x ladder steps. An '
      . 'extra one is as wrong as a missing one: it is a stylesheet no form '
      . 'option can ever attach.',
    );
  }

}
