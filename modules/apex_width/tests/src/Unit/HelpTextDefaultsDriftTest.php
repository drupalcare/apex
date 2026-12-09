<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * No help text in apex_width hand-types a default number.
 *
 * A text check on the rendered form cannot tell a derived "Default: 1400px"
 * from a hand-typed one while the constant is 1400, so this reads the source.
 * At HEAD 30d8c437 four texts hand-typed their default, and one of them
 * ("Default: 32px") was wrong: the constant is 24.
 *
 * Two rules, each with a control that must go red:
 * - no line carries "default", up to three non-word characters, then a digit
 *   ("Default: 32px", "Default 32px", "Defaults to 32px" via "to ");
 * - every `'@default' =>` argument takes its value from ApexWidthDefaults or
 *   from a variable (WidthFormBuilder's runtime-resolved width), and carries
 *   no string or number literal.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
final class HelpTextDefaultsDriftTest extends UnitTestCase {

  /**
   * A default followed by a number, in any of the usual wordings.
   */
  private const NUMBER_PATTERN = '/default\W{0,3}\d|defaults? to\W{0,3}\d/i';

  /**
   * The value side of an `'@default' =>` placeholder argument.
   */
  private const ARGUMENT_PATTERN = '/[\'"]@default[\'"]\s*=>\s*(.*)$/';

  /**
   * No PHP file under src/ hand-types a default.
   */
  public function testNoHelpTextHandTypesADefault(): void {
    $src = dirname(__DIR__, 3) . '/src';
    // Control: the scan reaches the subscriber that renders the texts.
    $this->assertFileExists($src . '/EventSubscriber/ThemeSettingsSubscriber.php');

    $this->assertSame(
      [],
      self::findOffenders($src),
      'Derive the default from ApexWidthDefaults.',
    );
  }

  /**
   * Each fixture shape is caught; the derived shapes are not.
   *
   * @param string $line
   *   A line of PHP source.
   * @param bool $offends
   *   Whether the scan must flag it.
   */
  #[DataProvider('fixtureProvider')]
  public function testTheScanCatchesEachShape(string $line, bool $offends): void {
    $this->assertSame($offends, self::lineOffends($line), $line);
  }

  /**
   * Control fixtures: hand-typed shapes (red) and derived shapes (green).
   *
   * @return array<string, array{string, bool}>
   *   Line and whether it offends, keyed by shape.
   */
  public static function fixtureProvider(): array {
    return [
      'colon' => ["\$this->t('Default: 32px')", TRUE],
      'no colon' => ["\$this->t('Default 32px')", TRUE],
      'defaults to' => ["\$this->t('Defaults to 32px')", TRUE],
      'literal placeholder' => ["['@default' => '32px']", TRUE],
      'numeric placeholder' => ["['@default' => 32 . 'px']", TRUE],
      'constant mixed with literal' => ["['@default' => ApexWidthDefaults::X . 'px']", TRUE],
      'derived constant' => ["['@default' => ApexWidthDefaults::X . ApexWidthDefaults::UNIT]", FALSE],
      'runtime variable' => ["['@default' => \$defaultValue . \$defaultUnit]", FALSE],
      'constant name' => ['DEFAULT_VALUE = 1400.0;', FALSE],
    ];
  }

  /**
   * Lists every offending line under a directory.
   *
   * Public and static so the same rules can be run against another tree, such
   * as a checkout of an earlier commit.
   *
   * @param string $dir
   *   The directory to scan for PHP files.
   *
   * @return list<string>
   *   "file:line" for each offending line.
   */
  public static function findOffenders(string $dir): array {
    $files = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
    );

    $offenders = [];
    foreach ($files as $file) {
      if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
        continue;
      }
      $lines = file($file->getPathname()) ?: [];
      foreach ($lines as $index => $line) {
        if (self::lineOffends($line)) {
          $offenders[] = $file->getFilename() . ':' . ($index + 1);
        }
      }
    }
    sort($offenders);

    return $offenders;
  }

  /**
   * Whether one line hand-types a default.
   *
   * @param string $line
   *   A line of PHP source.
   *
   * @return bool
   *   TRUE when the line breaks either rule.
   */
  private static function lineOffends(string $line): bool {
    if (preg_match(self::NUMBER_PATTERN, $line) === 1) {
      return TRUE;
    }

    if (preg_match(self::ARGUMENT_PATTERN, $line, $match) !== 1) {
      return FALSE;
    }
    // Only the first array element: stop at the closing bracket or comma.
    $argument = (string) preg_replace('/[\],].*$/', '', $match[1]);
    if (preg_match('/[\'"\d]/', preg_replace('/[A-Za-z_]\w*/', '', $argument) ?? '') === 1) {
      return TRUE;
    }

    return !str_contains($argument, 'ApexWidthDefaults::')
      && !str_contains($argument, '$');
  }

}
