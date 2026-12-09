<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every module that emits a color picker attaches the library that styles it.
 *
 * The color control is a markup wrapper carrying
 * `'data-drupal-selector' => 'apex-color-picker'` plus the attachment
 * `apex/admin-color-picker`. A module emitting the first without the second
 * is styled only by whichever neighboring subscriber shares the form, so
 * nothing goes red until the neighbors are gone.
 *
 * Controls prove the scan is alive (an empty result and a broken search look
 * the same): the parent must be in the roster, a known module must be found
 * attaching, and a commented mention must not count as an emission.
 *
 * Scope is `modules/apex/**` only. Whether the stylesheet then wins the
 * cascade is `AdminCssAttachmentDriftTest`'s claim.
 *
 * @see \Drupal\Tests\apex\Unit\AdminCssAttachmentDriftTest
 * @see docs/requirements/css.md
 */
#[Group('apex')]
final class PickerLibraryAttachmentDriftTest extends TestCase {

  /**
   * The wrapper value the picker's CSS and JS both key off.
   */
  private const SELECTOR = 'apex-color-picker';

  /**
   * The library that styles and enhances that wrapper.
   */
  private const LIBRARY = 'apex/admin-color-picker';

  /**
   * An extension that definitely attaches, used as the positive control.
   *
   * `ThemeSettingsSubscriber::onThemeSettingsFormAlter()` attaches it.
   */
  private const KNOWN_ATTACHING = 'apex_table';

  /**
   * Every extension emitting a picker wrapper attaches the picker library.
   */
  public function testEveryPickerEmitterAttachesTheLibrary(): void {
    $orphans = [];

    foreach ($this->emittersByExtension() as $extension => $sites) {
      if ($this->attachesLibrary($extension)) {
        continue;
      }
      $orphans[] = $extension . '  (emits at ' . implode(', ', $sites) . ')';
    }

    sort($orphans);

    $this->assertSame([], $orphans, sprintf(
      "%d extension(s) emit a \"%s\" wrapper and never attach %s, so the "
      . "picker is styled only by whichever neighboring subscriber happens "
      . "to be on the same form. Attach the library beside the emission, as "
      . "apex_table does in buildTableSection().\n  %s",
      count($orphans),
      self::SELECTOR,
      self::LIBRARY,
      implode("\n  ", $orphans),
    ));
  }

  /**
   * The roster is real, so "no orphans" cannot mean "no emitters found".
   */
  public function testEnumerationFindsTheEmitters(): void {
    $emitters = $this->emittersByExtension();

    // Control: the parent is the durable emitter (the wrapper literal lives in
    // the shared ColorFieldBuilder), so "no orphans" cannot mean "no emitters
    // found". No count floor: sub-modules leave the roster as they convert.
    $this->assertArrayHasKey('apex', $emitters, sprintf(
      'The parent emits the picker wrapper from ColorFieldBuilder, which is '
      . 'where every converted caller now gets it. It is missing from the '
      . 'roster, so the enumeration is wrong -- and with it gone there is no '
      . 'known-positive left, which is the state this control exists to '
      . 'make impossible.',
    ));
  }

  /**
   * The attachment finder finds a known positive.
   */
  public function testInstrumentFindsKnownAttachment(): void {
    $this->assertTrue(
      $this->attachesLibrary(self::KNOWN_ATTACHING),
      self::KNOWN_ATTACHING . ' attaches ' . self::LIBRARY . ' in its theme '
      . 'settings subscriber. The finder cannot see it, so every "does not '
      . 'attach" result this test produces is a fact about the search rather '
      . 'than about the code.',
    );
  }

  /**
   * The attachment finder works for the PARENT, not only for a sub-module.
   *
   * Controls the `$parentOnly` branch of ::attachesLibrary(), which the
   * sub-module control (apex_table, the `is_dir()` branch) does not exercise.
   */
  public function testInstrumentFindsParentAttachment(): void {
    $this->assertTrue(
      $this->attachesLibrary('apex'),
      'The parent engine names ' . self::LIBRARY . ' in apex.libraries.yml and '
      . 'attaches it from the shared color field builder. The finder cannot '
      . 'see either, so every "does not attach" verdict about the parent is a '
      . 'fact about the search rather than about the code. This is the '
      . '$parentOnly branch of ::attachesLibrary(), which the apex_table '
      . 'control does not exercise.',
    );
  }

  /**
   * A commented mention of the selector is not counted as an emission.
   *
   * A raw-text scan would match the documentation above a correct emission.
   */
  public function testCommentedMentionIsNotAnEmission(): void {
    $source = <<<'PHP'
    <?php
    // The field below is a wrapper ('data-drupal-selector' => 'apex-color-picker').
    /* Also mentioned here: 'data-drupal-selector' => 'apex-color-picker'. */
    $build['#attributes']['class'][] = 'not-a-picker';
    PHP;

    $this->assertSame([], $this->emissionLines($source));

    $real = <<<'PHP'
    <?php
    $wrapper = ['data-drupal-selector' => 'apex-color-picker'];
    PHP;

    $this->assertSame([2], $this->emissionLines($real));
  }

  /**
   * A near-miss library name does not count as an attachment.
   *
   * Without this, `apex/admin-color-picker-x` would satisfy the search.
   */
  public function testFinderDoesNotMatchLongerLibraryName(): void {
    $this->assertSame(
      0,
      $this->libraryTokenCount("library'][] = 'apex/admin-color-picker-x';"),
    );
    $this->assertSame(
      1,
      $this->libraryTokenCount("library'][] = 'apex/admin-color-picker';"),
    );
  }

  /**
   * Picker emission sites, grouped by the extension that owns them.
   *
   * @return array<string, list<string>>
   *   Extension machine name keyed to its `file:line` emission sites.
   */
  private function emittersByExtension(): array {
    $found = [];

    foreach ($this->sourceFiles($this->root()) as $path) {
      $lines = $this->emissionLines((string) file_get_contents($path));
      if ($lines === []) {
        continue;
      }
      $extension = $this->owningExtension($path);
      foreach ($lines as $line) {
        $found[$extension][] = $this->relative($path) . ':' . $line;
      }
    }

    ksort($found);

    return $found;
  }

  /**
   * Line numbers where PHP source emits a picker wrapper.
   *
   * Comments are stripped first, and by the tokenizer rather than by a
   * regular expression, so prose describing the selector is never graded as
   * code that emits it.
   *
   * @param string $source
   *   PHP source text.
   *
   * @return list<int>
   *   1-indexed line numbers, ascending.
   */
  private function emissionLines(string $source): array {
    $lines = [];
    $tokens = @token_get_all($source);

    foreach ($tokens as $index => $token) {
      if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
        continue;
      }
      if (trim($token[1], "'\"") !== self::SELECTOR) {
        continue;
      }
      if (!$this->isKeyedByDrupalSelector($tokens, $index)) {
        continue;
      }
      $lines[] = $token[2];
    }

    sort($lines);

    return $lines;
  }

  /**
   * Whether a string token is the value of a `data-drupal-selector` key.
   *
   * The wrapper is always written as an array pair, so the key is the nearest
   * preceding string literal. Matching the pair rather than the bare value
   * keeps the CSS/JS filenames and the library name out of the roster.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   The full token stream.
   * @param int $index
   *   Index of the value token.
   *
   * @return bool
   *   TRUE when the preceding string literal is `data-drupal-selector`.
   */
  private function isKeyedByDrupalSelector(array $tokens, int $index): bool {
    for ($i = $index - 1; $i >= 0 && $i > $index - 8; $i--) {
      $token = $tokens[$i];
      if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
        continue;
      }

      return trim($token[1], "'\"") === 'data-drupal-selector';
    }

    return FALSE;
  }

  /**
   * Whether an extension references the picker library in its own tree.
   *
   * A library is reached three ways and all three are text: `#attached` in
   * PHP, `attach_library()` in Twig, and a `dependencies:` line in a
   * `*.libraries.yml`.
   *
   * @param string $extension
   *   The extension machine name.
   *
   * @return bool
   *   TRUE when the library is named at least once.
   */
  private function attachesLibrary(string $extension): bool {
    $dir = $this->root() . '/modules/' . $extension;
    $parentOnly = FALSE;
    if (!is_dir($dir)) {
      // The parent engine owns everything outside modules/.
      $dir = $this->root();
      $parentOnly = TRUE;
    }

    foreach ($this->sourceFiles($dir, TRUE) as $path) {
      // Relative, not absolute: ::root() is itself `.../modules/apex`, so
      // every absolute path contains '/modules/'.
      if ($parentOnly && str_contains($this->relative($path), 'modules/')) {
        continue;
      }
      if ($this->libraryTokenCount((string) file_get_contents($path)) > 0) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * How many times the picker library appears as a whole token.
   *
   * @param string $haystack
   *   The text to search.
   *
   * @return int
   *   The number of whole-token occurrences.
   */
  private function libraryTokenCount(string $haystack): int {
    $pattern = '#(?<![\w./-])'
      . preg_quote(self::LIBRARY, '#')
      . '(?![\w-])#';

    return (int) preg_match_all($pattern, $haystack);
  }

  /**
   * The extension that owns a file, by the directory it lives in.
   *
   * @param string $path
   *   Absolute path inside the suite.
   *
   * @return string
   *   The sub-module machine name, or `apex` for the parent engine.
   */
  private function owningExtension(string $path): string {
    $relative = $this->relative($path);
    if (preg_match('#^modules/([a-z0-9_]+)/#', $relative, $m) === 1) {
      return $m[1];
    }

    return 'apex';
  }

  /**
   * Shipped source files under a directory.
   *
   * Excludes `tests/`, where a fixture may name the selector or the library
   * on purpose, and `node_modules/`, which is not ours.
   *
   * @param string $dir
   *   Absolute directory to walk.
   * @param bool $includeMarkupAndYaml
   *   When TRUE, also returns `.twig` and `.yml`, which can attach a library
   *   but never emit a render-array wrapper.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function sourceFiles(
    string $dir,
    bool $includeMarkupAndYaml = FALSE,
  ): array {
    $extensions = ['.php', '.module', '.inc'];
    if ($includeMarkupAndYaml) {
      $extensions[] = '.twig';
      $extensions[] = '.yml';
      $extensions[] = '.theme';
    }

    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $dir,
        \FilesystemIterator::SKIP_DOTS,
      ),
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/')) {
        continue;
      }
      if (str_contains($path, '/node_modules/')) {
        continue;
      }
      foreach ($extensions as $extension) {
        if (str_ends_with($path, $extension)) {
          $found[] = $path;
          break;
        }
      }
    }

    sort($found);

    return $found;
  }

  /**
   * A path relative to the suite root, for readable failure messages.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   The path with the suite root removed.
   */
  private function relative(string $path): string {
    return ltrim(str_replace($this->root(), '', $path), '/');
  }

  /**
   * The `modules/apex` root this test grades.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return dirname(__DIR__, 3);
  }

}
