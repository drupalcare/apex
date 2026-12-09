<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The overlay must not restate the layout apex_theme owns for its region.
 *
 * `overlay_search` is a general-purpose region. apex_theme owns its layout in
 * `css/layout/apex-layout.css` (`.apex-grid { display: grid;
 * grid-template-columns: 1fr; grid-auto-flow: row; inline-size: 100% }`).
 * A module `display: flex` on `.apex-overlay-search__inner` wins over it and
 * makes each block content-sized, so the search box is as wide as its form's
 * `size` attribute (388px for `size="30"`, 157px for `size="15"`).
 *
 * The assertion is about `display`, not flex: the module declares no display
 * on the region container and lets `.apex-grid` decide, keeping only its own
 * chrome (centering cap, padding, minimum height).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
final class OverlayRegionLayoutOwnershipDriftTest extends TestCase {

  /**
   * The stylesheet under test.
   */
  private const CSS = __DIR__ . '/../../../css/overlay-search.css';

  /**
   * The selector whose rule body must not set a display.
   */
  private const SELECTOR = '.apex-overlay-search .apex-overlay-search__inner';

  /**
   * The region container declares no display, so the theme's grid governs.
   */
  public function testTheInnerContainerDoesNotDeclareADisplay(): void {
    $body = self::ruleBody(self::cssSource(), self::SELECTOR);

    self::assertNotNull(
      $body,
      sprintf(
        'The rule for `%s` was not found at all. Either it was renamed — in '
        . 'which case re-aim this test — or it was deleted, which would leave '
        . 'the overlay with no centering cap. An absent rule and a compliant '
        . 'one are not the same result.',
        self::SELECTOR,
      ),
    );

    self::assertDoesNotMatchRegularExpression(
      '/(^|[;{\s])display\s*:/i',
      (string) $body,
      sprintf(
        "`%s` declares a `display`, which overrides the layout apex_theme owns "
        . "for this region (`.apex-grid` in css/layout/apex-layout.css).\n\n"
        . "That is what made every block in the region content-sized, so the "
        . "search box came out as wide as its form's `size` attribute — 388px "
        . "for apex_search (size=30) against 157px for core Search (size=15), "
        . "measured on dd.local. The region takes ANY block and they must all "
        . "render the same.\n\nRule body was: %s",
        self::SELECTOR,
        (string) $body,
      ),
    );
  }

  /**
   * The chrome the module legitimately owns is still declared.
   *
   * Without this the test above passes on an empty rule.
   */
  public function testTheModuleStillOwnsItsOwnChrome(): void {
    $body = (string) self::ruleBody(self::cssSource(), self::SELECTOR);

    foreach (['max-inline-size', 'margin-inline', 'min-block-size'] as $own) {
      self::assertStringContainsString(
        $own,
        $body,
        sprintf(
          '`%s` no longer declares `%s`. That is the overlay panel\'s own '
          . 'chrome — the 1100px centering cap and the minimum height — and it '
          . 'is not the theme\'s to supply. Removing the display declaration '
          . 'must not take the chrome with it.',
          self::SELECTOR,
          $own,
        ),
      );
    }
  }

  /**
   * The scanner finds a display when one is genuinely there.
   *
   * The positive control: a rule that does declare a display must be caught.
   */
  public function testTheScannerCatchesADisplayItShouldReject(): void {
    $planted = self::SELECTOR . " {\n  position: relative;\n"
      . "  display: flex;\n  max-inline-size: 1100px;\n}\n";

    $body = self::ruleBody($planted, self::SELECTOR);

    self::assertNotNull($body, 'The matcher could not read a rule it was handed.');
    self::assertMatchesRegularExpression(
      '/(^|[;{\s])display\s*:/i',
      (string) $body,
      'The matcher missed a `display: flex` planted directly in front of it, '
      . 'so a clean result from it means nothing.',
    );
  }

  /**
   * The scanner does NOT fire on a different selector's display.
   *
   * The negative control: the stylesheet legitimately sets `display` on other
   * selectors (form, form-item, trigger), so a matcher flagging any `display`
   * would be useless.
   */
  public function testTheScannerIgnoresADisplayOnAnotherSelector(): void {
    $planted = self::SELECTOR . " {\n  max-inline-size: 1100px;\n}\n"
      . ".apex-overlay-search__inner form {\n  display: flex;\n}\n";

    $body = self::ruleBody($planted, self::SELECTOR);

    self::assertNotNull($body, 'The matcher could not read a rule it was handed.');
    self::assertDoesNotMatchRegularExpression(
      '/(^|[;{\s])display\s*:/i',
      (string) $body,
      'The matcher read a neighboring rule\'s `display` as this rule\'s, so '
      . 'it would go red on a compliant stylesheet.',
    );
  }

  /**
   * The stylesheet, read once and proved non-empty.
   *
   * @return string
   *   The file contents.
   */
  private static function cssSource(): string {
    $path = self::CSS;
    self::assertFileExists($path, 'The overlay stylesheet has moved.');
    $css = (string) file_get_contents($path);

    // A truncated or unreadable file would make every assertion above pass.
    self::assertGreaterThan(
      2000,
      strlen($css),
      'The overlay stylesheet read as fewer than 2,000 bytes, so this test is '
      . 'grading a file it did not really load.',
    );

    return $css;
  }

  /**
   * The declaration block for one exact selector.
   *
   * Matched on the selector standing alone before its brace, so a longer
   * selector that merely contains this one as a prefix is not picked up.
   *
   * @param string $css
   *   The stylesheet source.
   * @param string $selector
   *   The exact selector to find.
   *
   * @return string|null
   *   The rule body, or NULL when the selector is absent.
   */
  private static function ruleBody(string $css, string $selector): ?string {
    $pattern = '/(?:^|[}\s])' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/m';

    if (preg_match($pattern, $css, $m) !== 1) {
      return NULL;
    }

    return $m[1];
  }

}
