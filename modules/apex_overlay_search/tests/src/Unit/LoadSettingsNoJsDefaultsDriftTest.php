<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * LoadSettings() carries no second copy of the PHP defaults.
 *
 * `ApexOverlaySearchHooks::getOverlaySearchSettings()` owns all fifteen keys
 * and always sends every one (see `ApexOverlaySearchDefaults`). A JS `defaults`
 * literal spread under the payload would be an unpinned copy that hides a
 * renamed or dropped PHP key. The payload is absent only when `#overlay-search`
 * is, sharing the `page.overlay_search` gate
 * (`ApexOverlaySearchHooks::preprocessPage()`), so nothing reads it then.
 *
 * @group apex_overlay_search
 */
#[Group('apex_overlay_search')]
final class LoadSettingsNoJsDefaultsDriftTest extends TestCase {

  /**
   * The behavior script under test.
   */
  private const JS = __DIR__ . '/../../../js/overlay-search.js';

  /**
   * The loadSettings() method assigns straight from the payload.
   *
   * Asserts a `const defaults = { … }` literal is gone, not merely that a
   * correct assignment exists, so a fallback object cannot sit beside it.
   */
  public function testLoadSettingsHasNoLocalDefaultsObject(): void {
    $body = self::methodBody(self::source(), 'loadSettings(settings) {');

    self::assertNotNull($body, 'loadSettings() was not found — re-aim this test.');
    $body = (string) $body;

    self::assertStringNotContainsString(
      'const defaults',
      $body,
      'loadSettings() declares a local defaults object again — that is the '
      . 'second, unpinned copy of ApexOverlaySearchDefaults this test exists '
      . 'to prevent. PHP always sends every key; nothing here needs a '
      . 'client-side fallback for a key that cannot be missing.',
    );

    // Any setting name hard-coded as a literal in loadSettings() is the same
    // defect in a different shape.
    self::assertDoesNotMatchRegularExpression(
      '/animationDuration\s*:\s*300/',
      $body,
      'A literal PHP default (300ms) reappeared inside loadSettings().',
    );

    self::assertMatchesRegularExpression(
      '/settings\s*\?\.\s*apexOverlaySearch\s*\|\|\s*\{\}/',
      $body,
      'loadSettings() must assign straight from settings.apexOverlaySearch.',
    );
  }

  /**
   * The assertions catch the exact shape that shipped before the fix.
   *
   * The positive control: fed the old loadSettings() body, the "no local
   * defaults object" assertion must fail.
   */
  public function testTheAssertionCatchesTheOldShape(): void {
    $oldBody = "loadSettings(settings) {\n"
      . "  const defaults = {\n"
      . "    useDefaultTrigger: true,\n"
      . "    animationDuration: 300,\n"
      . "  };\n"
      . "  Drupal.apex.overlaySearch.settings = {\n"
      . "    ...defaults,\n"
      . "    ...(settings?.apexOverlaySearch || {}),\n"
      . "  };\n"
      . "}\n";

    self::assertStringContainsString('const defaults', $oldBody);
  }

  /**
   * The script, read once and proved non-trivial.
   *
   * @return string
   *   The file contents.
   */
  private static function source(): string {
    self::assertFileExists(self::JS, 'The overlay behavior script has moved.');
    $js = (string) file_get_contents(self::JS);

    self::assertGreaterThan(
      5000,
      strlen($js),
      'The behavior script read as suspiciously small, so this test is '
      . 'grading a file it did not really load.',
    );

    return $js;
  }

  /**
   * A method body, from its signature to the matching closing brace.
   *
   * @param string $js
   *   The script source.
   * @param string $signature
   *   The literal signature text, e.g. `loadSettings(settings) {`.
   *
   * @return string|null
   *   The body including its braces, or NULL when the signature is absent.
   */
  private static function methodBody(string $js, string $signature): ?string {
    $start = strpos($js, $signature);
    if ($start === FALSE) {
      return NULL;
    }

    $open = strpos($js, '{', $start);
    if ($open === FALSE) {
      return NULL;
    }

    $depth = 0;
    $len = strlen($js);
    for ($i = $open; $i < $len; $i++) {
      if ($js[$i] === '{') {
        $depth++;
      }
      elseif ($js[$i] === '}') {
        $depth--;
        if ($depth === 0) {
          return substr($js, $open, $i - $open + 1);
        }
      }
    }

    return NULL;
  }

}
