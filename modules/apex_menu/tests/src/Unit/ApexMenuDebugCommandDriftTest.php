<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the debug field's advertised console commands to the JS that defines.
 *
 * The "Enable Debug Mode" checkbox names console commands in its description,
 * and a "#description" cannot read a JavaScript global, so the names are
 * written twice: where the debug library assigns them to "window" and in the
 * field that tells the site builder to type them. The copy that cannot be
 * deleted gets a drift test.
 *
 * A stale description gets two things wrong: a name that does not exist, and
 * a name whose shape is wrong (advertised as callable when it is an object, or
 * vice versa). PHPCS reads the string as a string and the JS files are never
 * parsed alongside it, so no other gate sees this.
 *
 * Each debug JS file also prints its own command list to the console on load;
 * those banners are the same fact a third time, so both surfaces are pinned.
 *
 * @group apex_menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class ApexMenuDebugCommandDriftTest extends TestCase {

  /**
   * The apex_menu module directory.
   */
  private string $moduleDir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->moduleDir = dirname(__DIR__, 3);
  }

  /**
   * Every command the description advertises is defined by the debug library.
   */
  public function testAdvertisedCommandsExistWithTheRightShape(): void {
    $advertised = $this->advertisedCommands();
    $this->assertNotEmpty(
      $advertised,
      'The debug field description advertises no console command at all. '
      . 'Either the description or this test has drifted.'
    );

    $globals = $this->debugLibraryGlobals();

    foreach ($advertised as $use) {
      ['name' => $name, 'shape' => $shape] = $use;

      $this->assertArrayHasKey($name, $globals, sprintf(
        'The debug field description tells the site builder to type "%s", '
        . 'but no debug JS file assigns window.%s. This is the apexReport() '
        . 'defect: a control whose help text promises what the code does not '
        . 'deliver.',
        $name,
        $name
      ));

      $this->assertSame($shape, $globals[$name], sprintf(
        'The description advertises "%s" as a %s, but the debug library '
        . 'defines it as a %s. Typing it would %s.',
        $name,
        $shape,
        $globals[$name],
        $shape === 'function'
          ? 'throw "' . $name . ' is not a function"'
          : 'not reach the method that was advertised'
      ));
    }
  }

  /**
   * No debug file's console banner names a command it does not define.
   *
   * The banners are what a developer actually reads: the file prints its own
   * command list on load, so a name in there is typed straight into a console.
   */
  public function testBannersDoNotAdvertiseCommandsTheyDoNotDefine(): void {
    $globals = $this->debugLibraryGlobals();
    $advertised = $this->bannerCommands();

    $this->assertNotEmpty(
      $advertised,
      'No debug file prints a command banner any more, or the parser stopped '
      . 'matching. Either way this test is no longer measuring anything.'
    );

    foreach ($advertised as $use) {
      ['name' => $name, 'method' => $method, 'file' => $file] = $use;

      $this->assertArrayHasKey($name, $globals, sprintf(
        '%s prints "%s" in its own console banner, but no debug JS file '
        . 'assigns window.%s.',
        basename($file),
        $name,
        $name
      ));

      if ($method === NULL) {
        $this->assertSame('function', $globals[$name], sprintf(
          '%s advertises "%s()" as callable, but it is defined as an object.',
          basename($file),
          $name
        ));
        continue;
      }

      $this->assertContains($method, $this->definedMethods($name), sprintf(
        '%s tells the developer to type "%s.%s()", but window.%s defines no '
        . 'such method. This is the checkFocusableItems() defect: a banner '
        . 'promising a command the code never delivers.',
        basename($file),
        $name,
        $method,
        $name
      ));
    }
  }

  /**
   * Both banner parsers are shown finding, and not finding, a known name.
   *
   * The assertion above is a negative claim about every banner line, and an
   * empty parse would satisfy it silently. So each parser is shown a positive
   * it must find and, for the method parser, a name it must not find:
   * "checkFocusableItems" was once advertised but never defined, so a parser
   * reporting it defined is matching something other than the object's keys.
   */
  public function testBannerParsersFindKnownPositives(): void {
    $advertised = $this->bannerCommands();
    $names = array_map(
      static fn (array $use): string => $use['name'] . '.' . ($use['method'] ?? ''),
      $advertised
    );

    $this->assertContains(
      'apexKeyboardDebug.checkMenuState',
      $names,
      'The banner parser must find the command list printed at the foot of '
      . 'js/debug/apex-keyboard-debug.js.'
    );
    $this->assertContains(
      'apexMenuReport.',
      $names,
      'The banner parser must also find a bare "apexMenuReport()" written '
      . 'mid-sentence in a %c-formatted banner, which is how '
      . 'js/debug/apex-menu-debugger.js advertises it.'
    );

    $methods = $this->definedMethods('apexKeyboardDebug');
    $this->assertContains(
      'checkKeyboardEvent',
      $methods,
      'The method parser must see the arrow functions assigned to '
      . 'window.apexKeyboardDebug.'
    );
    $this->assertNotContains(
      'checkFocusableItems',
      $methods,
      'The method parser reports a method that does not exist, so it is not '
      . 'reading the object literal it claims to read.'
    );
  }

  /**
   * Reads the command names each debug file prints in its own console banner.
   *
   * @return list<array{name: string, method: string|null, file: string}>
   *   One entry per advertised command. "method" is NULL when the banner
   *   writes the global as a bare call.
   */
  private function bannerCommands(): array {
    $commands = [];

    foreach ($this->debugJsFiles() as $file) {
      preg_match_all(
        "/console\.(?:log|info|warn)\(\s*(['\"])(.*?)\\1/s",
        $this->read($file),
        $banners,
        PREG_SET_ORDER
      );

      foreach ($banners as $banner) {
        preg_match_all(
          '/\b(apex[A-Za-z0-9_]*)(?:\.([A-Za-z0-9_]+))?\(\)/',
          $banner[2],
          $uses,
          PREG_SET_ORDER
        );
        foreach ($uses as $use) {
          $commands[] = [
            'name' => $use[1],
            'method' => ($use[2] ?? '') === '' ? NULL : $use[2],
            'file' => $file,
          ];
        }
      }
    }

    return $commands;
  }

  /**
   * Reads the method names defined on a "window.apex*" object literal.
   *
   * Only the literal's own top-level keys count -- a name nested inside one of
   * its methods is not something a developer can type.
   *
   * @param string $global
   *   The global's name, without the "window." prefix.
   *
   * @return list<string>
   *   Method names, in the order written.
   */
  private function definedMethods(string $global): array {
    foreach ($this->debugJsFiles() as $file) {
      $source = $this->read($file);
      $start = strpos($source, 'window.' . $global . ' = {');
      if ($start === FALSE) {
        continue;
      }

      // The literal ends at the first "};" starting in the same column as the
      // assignment, which is how every debug file in this module writes it.
      $indent = strrpos(substr($source, 0, $start), "\n");
      $column = $indent === FALSE ? 0 : $start - $indent - 1;
      $end = strpos($source, "\n" . str_repeat(' ', $column) . '};', $start);
      $body = substr(
        $source,
        $start,
        $end === FALSE ? NULL : $end - $start
      );

      preg_match_all(
        '/\n' . str_repeat(' ', $column + 2) . '([A-Za-z0-9_]+):/',
        $body,
        $methods
      );

      return $methods[1];
    }

    return [];
  }

  /**
   * Both parsers find a known positive.
   *
   * If either regex stops matching, this fails instead of passing on an empty
   * set.
   */
  public function testBothParsersFindKnownPositives(): void {
    $globals = $this->debugLibraryGlobals();

    $this->assertSame(
      'function',
      $globals['apexMenuReport'] ?? NULL,
      'window.apexMenuReport is assigned an arrow function in '
      . 'js/debug/apex-menu-debugger.js. The globals parser must see it.'
    );
    $this->assertSame(
      'object',
      $globals['apexDebug'] ?? NULL,
      'window.apexDebug is assigned an object literal in the same file. '
      . 'The globals parser must tell the two shapes apart -- that '
      . 'distinction is the whole point of this test.'
    );

    $this->assertContains(
      ['name' => 'apexMenuReport', 'shape' => 'function'],
      $this->advertisedCommands(),
      'The description parser must find the command names in the '
      . '"#description" of menu__debug_enabled_on.'
    );
  }

  /**
   * Reads the console commands named in the debug field's description.
   *
   * Placeholders are resolved first, because the description names each
   * command through an "@" placeholder rather than inline.
   *
   * @return list<array{name: string, shape: string}>
   *   One entry per use, in the order written. "shape" is "function" when the
   *   command is written with parentheses and "object" when a method is read
   *   off it.
   */
  private function advertisedCommands(): array {
    $source = $this->read(
      $this->moduleDir . '/src/Plugin/Block/ApexMenuBlock.php'
    );

    $start = strpos($source, "\$form['developer']['menu__debug_enabled_on']");
    $this->assertNotFalse(
      $start,
      'The debug field was renamed or moved; this test can no longer find it.'
    );
    $field = substr($source, $start, 2000);

    // Narrow to the "#description" value; a "#title" or code comment is prose
    // about the commands, not a promise to the site builder.
    $descriptionStart = strpos($field, "'#description'");
    $this->assertNotFalse(
      $descriptionStart,
      'The debug field no longer carries a "#description".'
    );
    $descriptionEnd = strpos($field, "\n    ];", $descriptionStart);
    $field = substr(
      $field,
      $descriptionStart,
      $descriptionEnd === FALSE ? NULL : $descriptionEnd - $descriptionStart
    );

    // Resolve the "@placeholder" => 'value' pairs onto the description.
    preg_match_all(
      "/'(@[A-Za-z0-9_]+)'\s*=>\s*'([^']+)'/",
      $field,
      $pairs,
      PREG_SET_ORDER
    );
    $text = $field;
    foreach ($pairs as $pair) {
      $text = str_replace($pair[1], $pair[2], $text);
    }

    // "apexThing.method()" is an object read; "apexThing()" is a call. Every
    // use is kept, because a description writing one global both ways makes a
    // wrong claim and letting either form win would hide it.
    $commands = [];
    preg_match_all(
      '/\b(apex[A-Za-z0-9_]*)(\.[A-Za-z0-9_]+\(\)|\(\))/',
      $text,
      $uses,
      PREG_SET_ORDER
    );
    foreach ($uses as $use) {
      $commands[] = [
        'name' => $use[1],
        'shape' => str_starts_with($use[2], '.') ? 'object' : 'function',
      ];
    }

    return $commands;
  }

  /**
   * Reads the "window.apex*" globals the debug library defines.
   *
   * @return array<string, string>
   *   Global name keyed to "function" or "object".
   */
  private function debugLibraryGlobals(): array {
    $globals = [];

    foreach ($this->debugJsFiles() as $file) {
      preg_match_all(
        '/window\.(apex[A-Za-z0-9_]*)\s*=\s*(.)/',
        $this->read($file),
        $assignments,
        PREG_SET_ORDER
      );
      foreach ($assignments as $assignment) {
        // "{" opens an object literal; "(" opens an arrow function's
        // parameter list; "n" starts "new Something()", also an object.
        $globals[$assignment[1]] = match ($assignment[2]) {
          '{', 'n' => 'object',
          default => 'function',
        };
      }
    }

    return $globals;
  }

  /**
   * Lists the JS files the debug library loads.
   *
   * Derived from the library definition rather than a glob, so a file added
   * to js/debug/ but never loaded cannot satisfy a description that names it.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function debugJsFiles(): array {
    $yaml = $this->read($this->moduleDir . '/apex_menu.libraries.yml');

    $start = strpos($yaml, "\ndebug:\n");
    $this->assertNotFalse(
      $start,
      'The "debug" library was renamed in apex_menu.libraries.yml.'
    );

    // Everything up to the next top-level key belongs to this library.
    $block = substr($yaml, $start + 1);
    if (preg_match('/\n(?=\S)/', substr($block, 8), $end, PREG_OFFSET_CAPTURE)) {
      $block = substr($block, 0, $end[0][1] + 8);
    }

    preg_match_all('/^\s+(js\/\S+\.js):/m', $block, $files);
    $paths = array_map(
      fn (string $relative): string => $this->moduleDir . '/' . $relative,
      $files[1]
    );

    // menu-core is a declared dependency and defines a global the debug
    // description may legitimately name, so it counts as loaded too.
    $paths[] = $this->moduleDir . '/js/menu/apex-menu-state-manager.js';

    $this->assertNotEmpty($paths, 'The debug library declares no JS files.');

    return $paths;
  }

  /**
   * Reads a file that must exist.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);

    return $contents;
  }

}
