<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_subtheme_helper\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Only SubthemeDetection reads the active theme or compares theme names.
 *
 * "Which sub-theme is in use" has one owner, SubthemeDetection, built on
 * apex.theme_detection. This test fails when any other PHP file of the module
 * (tests/ excepted: tests must name what they mock) does one of:
 * - names getActiveTheme, getActiveThemeName, getThemeHierarchy or
 *   ThemeManagerInterface (as a call, a type or a use statement);
 * - holds the string literal 'theme.manager';
 * - holds a string literal equal to a folder name under the monorepo's
 *   themes/ (apex_government, apex_theme, ...), except the value of a THEME
 *   class constant in src/Subtheme/, which binds a handler to its theme.
 *
 * Read with the PHP tokenizer, so a word in a comment or docblock is not a
 * use. The fixtures in tests/fixtures/drift/ carry a .fixture suffix so no
 * PHP glob, linter or autoloader picks them up; testControlGoesRed() shows
 * the scanner reports the bad one and testControlStaysGreen() that it passes
 * the clean one.
 *
 * Plan: plan-apex-subtheme-helper.html (2026-12-05), section 6, T1.
 */
#[Group('apex_subtheme_helper')]
final class NoDirectThemeComparisonDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The one file allowed to read the active theme and name themes.
   */
  private const OWNER = 'src/SubthemeDetection.php';

  /**
   * Identifiers that read the active theme or walk its hierarchy.
   */
  private const FORBIDDEN_NAMES = [
    'getActiveTheme',
    'getActiveThemeName',
    'getThemeHierarchy',
    'ThemeManagerInterface',
  ];

  /**
   * String literals that fetch the theme manager from the container.
   */
  private const FORBIDDEN_LITERALS = ['theme.manager'];

  /**
   * Folder (relative to the module) whose THEME constants may name a theme.
   */
  private const SUBTHEME_DIR = 'src/Subtheme/';

  /**
   * File suffixes scanned.
   */
  private const SUFFIXES = ['.php', '.module', '.inc', '.install'];

  /**
   * No module file but the owner reads the active theme or names a theme.
   */
  public function testModuleHasNoDirectThemeComparison(): void {
    $themes = $this->themeFolderNames();
    // Control: the theme list is real, so a theme literal can be caught.
    $this->assertContains('apex_government', $themes);
    $this->assertContains('apex_theme', $themes);

    $module = $this->moduleRoot();
    $scanned = [];
    $problems = [];
    foreach ($this->moduleFiles($module) as $relative) {
      if ($relative === self::OWNER) {
        continue;
      }
      $scanned[] = $relative;
      $source = (string) file_get_contents($module . '/' . $relative);
      foreach (self::scan($source, $relative, $themes) as $problem) {
        $problems[] = $problem;
      }
    }

    // Coverage: the scan saw the module's code, not an empty folder.
    $this->assertContains('src/Hook/RobotsHooks.php', $scanned, 'The scan must reach src/.');
    $this->assertFileExists($module . '/' . self::OWNER, 'The owner file named here must exist.');
    $this->assertSame([], $problems, "Only SubthemeDetection may read the active theme or name a theme:\n" . implode("\n", $problems));
  }

  /**
   * The bad fixture is reported: the scanner can go red.
   */
  public function testControlGoesRed(): void {
    $source = $this->fixture('bad-theme-comparison.php.fixture');
    $problems = self::scan($source, 'src/Hook/Bad.php', ['apex_saas', 'apex_theme']);

    $this->assertNotSame([], $problems);
    $this->assertStringContainsString('getActiveTheme', implode("\n", $problems));
    $this->assertStringContainsString("'apex_saas'", implode("\n", $problems));
    $this->assertStringContainsString('ThemeManagerInterface', implode("\n", $problems));
    $this->assertStringContainsString("'theme.manager'", implode("\n", $problems));

    // The THEME exception is scoped to src/Subtheme/: elsewhere it is red.
    $clean = $this->fixture('clean.php.fixture');
    $this->assertNotSame([], self::scan($clean, 'src/Hook/Clean.php', ['apex_saas']));
  }

  /**
   * The clean fixture is not reported: words in comments and THEME pass.
   */
  public function testControlStaysGreen(): void {
    $source = $this->fixture('clean.php.fixture');
    $this->assertSame([], self::scan($source, 'src/Subtheme/Clean.php', ['apex_saas', 'apex_theme']));
  }

  /**
   * Scans one PHP source for direct theme reads and theme-name literals.
   *
   * @param string $source
   *   The PHP source.
   * @param string $relative
   *   The file path relative to the module, used in messages and to apply
   *   the src/Subtheme/ THEME exception.
   * @param list<string> $themes
   *   Theme folder names that may not appear as literals.
   *
   * @return list<string>
   *   One line per finding; empty when clean.
   */
  public static function scan(string $source, string $relative, array $themes): array {
    $tokens = array_values(array_filter(
      token_get_all($source),
      static fn (array|string $t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE),
    ));
    $inSubthemeDir = str_starts_with($relative, self::SUBTHEME_DIR);
    $problems = [];

    foreach ($tokens as $i => $token) {
      if (!is_array($token)) {
        continue;
      }
      [$id, $text, $line] = $token;

      if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], TRUE)) {
        $parts = explode('\\', $text);
        $name = end($parts);
        if (in_array($name, self::FORBIDDEN_NAMES, TRUE)) {
          $problems[] = sprintf('%s:%d uses %s', $relative, $line, $name);
        }
        continue;
      }

      if ($id !== T_CONSTANT_ENCAPSED_STRING) {
        continue;
      }
      $value = substr($text, 1, -1);
      if (in_array($value, self::FORBIDDEN_LITERALS, TRUE)) {
        $problems[] = sprintf("%s:%d holds the literal '%s'", $relative, $line, $value);
        continue;
      }
      if (!in_array($value, $themes, TRUE)) {
        continue;
      }
      if ($inSubthemeDir && self::isThemeConstantValue($tokens, $i)) {
        continue;
      }
      $problems[] = sprintf("%s:%d compares or names the theme '%s'", $relative, $line, $value);
    }

    return $problems;
  }

  /**
   * Whether the literal at $i is the value of a THEME class constant.
   *
   * Matches `const THEME = '...'` and the typed `const string THEME = '...'`,
   * with or without a visibility keyword before `const`.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Tokens without whitespace and comments.
   * @param int $i
   *   Index of the literal.
   */
  private static function isThemeConstantValue(array $tokens, int $i): bool {
    $equals = $tokens[$i - 1] ?? NULL;
    $name = $tokens[$i - 2] ?? NULL;
    if ($equals !== '=' || !is_array($name) || $name[0] !== T_STRING || $name[1] !== 'THEME') {
      return FALSE;
    }
    $before = $tokens[$i - 3] ?? NULL;
    if (is_array($before) && $before[0] === T_CONST) {
      return TRUE;
    }
    $typed = $tokens[$i - 4] ?? NULL;
    return is_array($before) && $before[0] === T_STRING && is_array($typed) && $typed[0] === T_CONST;
  }

  /**
   * Returns the module directory.
   */
  private function moduleRoot(): string {
    // tests/src/Unit -> tests/src -> tests -> the module.
    return dirname(__DIR__, 3);
  }

  /**
   * Lists the module's PHP files outside tests/, relative to the module.
   *
   * @return list<string>
   *   Relative paths, sorted.
   */
  private function moduleFiles(string $module): array {
    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($module, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $relative = substr($file->getPathname(), strlen($module) + 1);
      if (str_starts_with($relative, 'tests/') || str_contains($relative, '/node_modules/') || str_contains($relative, '/vendor/')) {
        continue;
      }
      foreach (self::SUFFIXES as $suffix) {
        if (str_ends_with($relative, $suffix)) {
          $files[] = $relative;
          break;
        }
      }
    }
    sort($files);
    return $files;
  }

  /**
   * Lists the folder names under the monorepo's themes/.
   *
   * @return list<string>
   *   Folder names.
   */
  private function themeFolderNames(): array {
    $root = self::requireMonorepoRoot();
    $dirs = array_filter(glob($root . '/themes/*') ?: [], 'is_dir');
    return array_values(array_map('basename', $dirs));
  }

  /**
   * Reads a fixture of this test.
   */
  private function fixture(string $name): string {
    $path = dirname(__DIR__, 2) . '/fixtures/drift/' . $name;
    $this->assertFileExists($path);
    return (string) file_get_contents($path);
  }

}
