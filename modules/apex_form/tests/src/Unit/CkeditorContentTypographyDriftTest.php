<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins how the front-end editor's text takes the page's typography.
 *
 * CKEditor's content stylesheet is un-layered and sets `.ck-content`'s font
 * family, size and line height from `--ck-content-*` variables declared on
 * `:root`, which beat every `@layer apex.*` rule. apex_form sets those three
 * variables to `initial` on the editor, so the declarations fail at computed
 * value time and the text inherits the page's own values. Three facts keep
 * that working:
 *
 * - (a) The three variables are set to exactly `initial`, once each, on
 *   `.apex-page .ck.ck-editor` and nowhere else. Any real value there would
 *   be a second copy of a typography fact apex_typography and apex_font own
 *   (rules 31 and 34).
 * - (b) CKEditor still paints `.ck-content` from those three variables, in
 *   the build this checkout's core ships. An upgrade that renames them would
 *   leave the integration inert.
 * - (c) The integration never restates the font on the editable itself.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class CkeditorContentTypographyDriftTest extends TestCase {

  /**
   * The integration stylesheet, relative to the module.
   */
  private const INTEGRATION = '/css/components/apex-form-ckeditor5.css';

  /**
   * CKEditor 5's content stylesheet: Drupal 11's DLL, Drupal 12's UMD CSS.
   */
  private const CKEDITOR_BUILDS = [
    '/assets/vendor/ckeditor5/ckeditor5-dll/ckeditor5-dll.js',
    '/assets/vendor/ckeditor5/ckeditor5.css',
  ];

  /**
   * The editor selector the three variables belong to.
   */
  private const SELECTOR = '.apex-page .ck.ck-editor';

  /**
   * The `.ck-content` property each variable feeds.
   */
  private const VARIABLES = [
    '--ck-content-font-family' => 'font-family',
    '--ck-content-font-size' => 'font-size',
    '--ck-content-line-height' => 'line-height',
  ];

  /**
   * Fact (a): each variable is `initial`, once, on the editor only.
   */
  public function testTheContentVariablesAreInitialOnTheEditor(): void {
    $found = [];
    foreach ($this->rules($this->integration()) as [$selector, $body]) {
      preg_match_all('/(--ck-content-(?:font-family|font-size|line-height))\s*:\s*([^;]+);/', $body, $matches, PREG_SET_ORDER);
      foreach ($matches as [, $name, $value]) {
        $this->assertSame(self::SELECTOR, trim($selector), sprintf(
          '%s is set on `%s`; it belongs on `%s` only (the floating UI has '
          . 'no `.ck-content`).',
          $name,
          trim($selector),
          self::SELECTOR,
        ));
        $this->assertSame('initial', trim($value), sprintf(
          '%s is `%s`. Only `initial` lets the editor inherit the page\'s own '
          . 'value; anything else is a second copy of a typography fact.',
          $name,
          trim($value),
        ));
        $found[] = $name;
      }
    }

    sort($found);
    $expected = array_keys(self::VARIABLES);
    sort($expected);
    $this->assertSame($expected, $found, 'Each of the three content variables must be set exactly once.');
  }

  /**
   * Fact (b): CKEditor paints `.ck-content` from the three variables.
   */
  public function testCkeditorStillReadsTheContentVariables(): void {
    $build = $this->ckeditorBuild();
    // Its own `:root` values, which the integration must defeat. Drupal 11's
    // build writes `:root{`, Drupal 12's `:root,:host{`.
    foreach (array_keys(self::VARIABLES) as $variable) {
      $this->assertMatchesRegularExpression('/:root(?:,:host)?\{[^{}]*' . preg_quote($variable, '/') . ':/', $build, sprintf(
        'CKEditor no longer declares %s on :root. If it was renamed, set its '
        . 'successor to `initial` instead.',
        $variable,
      ));
    }

    $reads = 0;
    preg_match_all('/(?:^|[}\s,])\.ck-content\{([^{}]*)\}/', $build, $bodies);
    foreach ($bodies[1] as $body) {
      foreach (self::VARIABLES as $variable => $property) {
        if (preg_match('/(?:^|;)\s*' . preg_quote($property, '/') . '\s*:\s*var\(' . preg_quote($variable, '/') . '\)/', $body)) {
          $reads++;
        }
      }
    }
    $this->assertGreaterThanOrEqual(count(self::VARIABLES), $reads, 'CKEditor\'s `.ck-content` rule no longer reads all three --ck-content-* variables; the integration would be inert.');
  }

  /**
   * Fact (c): the integration never sets the font on the editable itself.
   */
  public function testTheFontIsNeverRestatedOnTheContent(): void {
    $rules = $this->rules($this->integration());
    // Control: the scan must see the stylesheet's rules.
    $this->assertGreaterThan(10, count($rules));

    foreach ($rules as [$selector, $body]) {
      if (!str_contains($selector, '.ck-content') && !str_contains($selector, 'ck-editor__editable')) {
        continue;
      }
      $this->assertDoesNotMatchRegularExpression(
        '/(?:^|[;{\s])(?:font|font-family|font-size|line-height)\s*:/',
        $body,
        sprintf('`%s` restates the text font; the page owns it (rules 31, 34).', trim($selector)),
      );
    }
  }

  /**
   * Splits a comment-free stylesheet into innermost rules.
   *
   * @param string $css
   *   A stylesheet without comments.
   *
   * @return list<array{0: string, 1: string}>
   *   Selector and body pairs.
   */
  private function rules(string $css): array {
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);
    return array_map(static fn (array $m): array => [$m[1], $m[2]], $matches);
  }

  /**
   * Reads the integration stylesheet without comments.
   *
   * @return string
   *   The stylesheet.
   */
  private function integration(): string {
    $css = $this->read(dirname(__DIR__, 3) . self::INTEGRATION);
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
  }

  /**
   * Reads CKEditor's content styles from this checkout's core.
   *
   * @return string
   *   The build that carries them.
   */
  private function ckeditorBuild(): string {
    $file = (new \ReflectionClass(\Drupal::class))->getFileName();
    $this->assertIsString($file);
    // core/lib/Drupal.php.
    $core = dirname($file, 2);
    foreach (self::CKEDITOR_BUILDS as $relative) {
      if (file_exists($core . $relative)) {
        return $this->read($core . $relative);
      }
    }
    $this->fail('Neither CKEditor 5 build was found under ' . $core . '.');
  }

  /**
   * Reads a file, failing loudly when it is missing.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    return $contents;
  }

}
