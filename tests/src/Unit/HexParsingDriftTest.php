<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Hex colors are parsed by core `Color`, not by hand (Plan H, H10).
 *
 * Core's `Drupal\Component\Utility\Color` owns hex validity
 * (`validateHex()`) and hex-to-RGB (`hexToRgb()`). A hand-rolled `hexdec()`
 * or `ctype_xdigit()` call turns input such as 'transparent' into garbage
 * plus a PHP deprecation, where core throws and the caller can fail safe.
 *
 * The scan has two parts, both over non-test PHP under `modules/apex`:
 * - `hexdec(` and `ctype_xdigit(` may appear only in ::HEXDEC_ALLOWLIST.
 * - A hex character class (`[0-9a-fA-F]` and its spellings) may appear only
 *   in ::CLASS_ALLOWLIST, with the line count pinned per file and a reason.
 *   Each entry is a stored-form contract, an alpha form core rejects, a
 *   client-side pattern, a schema constraint, or a comment.
 *
 * A new site fails the test; adding it to the allowlist needs a reason.
 *
 * Limits: this catches `hexdec(`, `ctype_xdigit(` and the hex character
 * classes in non-test source. It does not catch `base_convert`, `sscanf`,
 * `hex2bin`, `[[:xdigit:]]` or a split class such as `[0-9][a-f]`, and it says
 * nothing about a length-rule divergence between sites (3/6-digit core rule
 * versus the strict stored six-digit rule). That is HexRuleTableTest's job.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
class HexParsingDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Files that may call hexdec() or ctype_xdigit(), with the count of calls.
   *
   * @var array<string, array{int, string}>
   */
  private const HEXDEC_ALLOWLIST = [
    'src/Service/Security/SvgSanitizer.php' => [
      1,
      'Decodes a CSS unicode escape code point, not a color.',
    ],
    'modules/apex_patterns/src/Service/Tree/SampleMediaProvider.php' => [
      1,
      'Sets the RFC 4122 variant nibble of a name-based UUID, not a color.',
    ],
    'modules/apex_font/src/Service/Font/FontFacePreloadResolver.php' => [
      3,
      'Reads @font-face unicode-range code points (U+0000-00FF), not a color.',
    ],
  ];

  /**
   * Files that may carry a hex character class, with the line count.
   *
   * @var array<string, array{int, string}>
   */
  private const CLASS_ALLOWLIST = [
    'src/Service/Form/FieldValueReporter.php' => [
      2,
      'Docblock describing the schema pattern.',
    ],
    'src/Service/Form/Color/ColorFieldBuilder.php' => [
      1,
      'Client-side HTML pattern attribute.',
    ],
    'src/Service/Security/SvgSanitizer.php' => [
      2,
      'Alpha hex (4/8 digit) and CSS escape; core rejects alpha.',
    ],
    'src/Service/Security/CssColorSanitizer.php' => [
      1,
      'Eight-digit alpha hex; core rejects alpha.',
    ],
    'src/Service/Color/HexColorInterface.php' => [
      1,
      'Docblock naming the stored form.',
    ],
    'src/Service/Color/HexColor.php' => [
      2,
      'The APEX stored-form patterns; core has no stored form.',
    ],
    'modules/apex_schemes/src/Service/SchemeEngine/SchemeTemplateParser.php' => [
      1,
      'Stored #RRGGBB contract in static code.',
    ],
    'modules/apex_schemes/src/Service/SchemeEngine/SchemeStyleRulesValidator.php' => [
      1,
      'Hover grounds may carry alpha (3-8 digits).',
    ],
    'modules/apex_schemes/src/Service/ColorScheme/SchemePaletteDeriver.php' => [
      1,
      'Stored lowercase #RRGGBB contract.',
    ],
    'modules/apex_schemes/src/SchemeSeed.php' => [
      1,
      'Stored #RRGGBB contract in a value object.',
    ],
    'modules/apex_region_backgrounds/src/Hook/ApexRegionBackgroundsConfigSchema.php' => [
      2,
      'Config schema Regex constraint.',
    ],
    'modules/apex_preloader/src/EventSubscriber/ThemeSettingsSubscriber.php' => [
      1,
      'Comment describing the schema Regex.',
    ],
  ];

  /**
   * Scans source text for hand-rolled hex parsing.
   *
   * @return array{hexdec: int, class: int}
   *   Count of hexdec()/ctype_xdigit() calls and of lines with a hex class.
   */
  private static function scan(string $source): array {
    $calls = preg_match_all('/\b(?:hexdec|ctype_xdigit)\s*\(/', $source);
    $class = 0;
    foreach (explode("\n", $source) as $line) {
      if (preg_match('/\[(?:0-9a-fA-F|0-9a-f|a-fA-F0-9|a-f0-9|0-9A-Fa-f|A-Fa-f0-9)\]/', $line) === 1) {
        $class++;
      }
    }
    return ['hexdec' => (int) $calls, 'class' => $class];
  }

  /**
   * Walks the module tree and returns per-file scan results.
   *
   * @return array<string, array{hexdec: int, class: int}>
   *   Only files with a finding, keyed by path relative to modules/apex.
   */
  private static function findings(): array {
    $root = dirname(__DIR__, 3);
    $iterator = self::sourceTreeWalker($root, static function (\SplFileInfo $file) use ($root): bool {
      $relative = substr($file->getPathname(), strlen($root) + 1);
      if ($file->isDir()) {
        return !in_array($file->getFilename(), ['node_modules', 'vendor', 'tests'], TRUE)
          && !str_starts_with($relative, '.');
      }
      return in_array($file->getExtension(), ['php', 'module', 'install'], TRUE);
    });
    $found = [];
    foreach ($iterator as $file) {
      $relative = substr($file->getPathname(), strlen($root) + 1);
      $result = self::scan((string) file_get_contents($file->getPathname()));
      if ($result['hexdec'] > 0 || $result['class'] > 0) {
        $found[$relative] = $result;
      }
    }
    ksort($found);
    return $found;
  }

  /**
   * The scanner flags both shapes it exists to catch (positive control).
   */
  public function testScannerFlagsKnownPositives(): void {
    $hexdec = self::scan('$r = hexdec(substr($hex, 0, 2)) / 255;');
    self::assertSame(1, $hexdec['hexdec']);
    $xdigit = self::scan('if (!ctype_xdigit($hex)) {}');
    self::assertSame(1, $xdigit['hexdec']);
    $class = self::scan("preg_match('/^#[0-9a-f]{6}\$/', \$v);");
    self::assertSame(1, $class['class']);
    $clean = self::scan('return Color::hexToRgb($hex);');
    self::assertSame(['hexdec' => 0, 'class' => 0], $clean);
  }

  /**
   * Only the named files call hexdec() or ctype_xdigit().
   */
  public function testNoHandRolledHexdec(): void {
    $actual = [];
    foreach (self::findings() as $path => $result) {
      if ($result['hexdec'] > 0) {
        $actual[$path] = $result['hexdec'];
      }
    }
    $allowed = array_map(static fn (array $entry): int => $entry[0], self::HEXDEC_ALLOWLIST);
    ksort($allowed);
    self::assertSame(
      $allowed,
      $actual,
      'hexdec()/ctype_xdigit() outside the allowlist: delegate to Drupal\Component\Utility\Color.',
    );
  }

  /**
   * Only the named files carry a hex character class, at the pinned count.
   */
  public function testHexCharacterClassesAreAllowlisted(): void {
    $actual = [];
    foreach (self::findings() as $path => $result) {
      if ($result['class'] > 0) {
        $actual[$path] = $result['class'];
      }
    }
    $allowed = array_map(static fn (array $entry): int => $entry[0], self::CLASS_ALLOWLIST);
    ksort($allowed);
    self::assertSame(
      $allowed,
      $actual,
      'A hex character class moved or appeared: use core Color, or allowlist it with a reason.',
    );
  }

  /**
   * Every allowlist entry exists and carries a reason.
   */
  public function testAllowlistEntriesAreReal(): void {
    $root = dirname(__DIR__, 3);
    foreach ([...self::HEXDEC_ALLOWLIST, ...self::CLASS_ALLOWLIST] as $path => [$count, $reason]) {
      self::assertFileExists($root . '/' . $path);
      self::assertGreaterThan(0, $count);
      self::assertNotSame('', $reason);
    }
    foreach (array_keys(self::HEXDEC_ALLOWLIST) as $path) {
      self::assertFileExists($root . '/' . $path);
    }
  }

}
