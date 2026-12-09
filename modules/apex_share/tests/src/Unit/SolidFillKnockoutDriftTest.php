<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A solid share tile always has an opaque glyph to knock out of it.
 *
 * ⭐ THE BUG THIS PINS SHIPPED IN THE INITIAL COMMIT AND SURVIVED UNTIL A
 * HUMAN LOOKED AT A PAGE. `fill-solid` painted the glyph with
 * `var(--r-background, Canvas)`. `--r-background` is a REGION setting and is
 * legitimately transparent on a site with no scheme, so on d12b every share
 * button rendered as a colored circle with nothing inside — measured
 * 2026-09-08: tile rgb(24,119,242), glyph rgba(0,0,0,0).
 *
 * ⚠ AND THE `Canvas` FALLBACK COULD NOT SAVE IT, which is the transferable
 * lesson: a `var()` fallback fires only when the variable is UNDEFINED. This
 * one was defined and transparent, so the declaration succeeded and painted
 * nothing. **A fallback guards against a missing value, never a bad one.**
 *
 * dd.local hid it for weeks because a scheme there sets an opaque
 * `--r-background`. The suite's own defense — apex_social ships
 * contrast-measured `--apex-social-{platform}-glyph` values for exactly this
 * job — was sitting unused two files away (rule 32: the pattern was borrowed,
 * the reason was not).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
final class SolidFillKnockoutDriftTest extends TestCase {

  /**
   * The solid-fill stylesheet.
   *
   * @return string
   *   File contents.
   */
  private static function solidCss(): string {
    $p = dirname(__DIR__, 3) . '/css/features/apex-share-fill-solid.css';
    self::assertFileExists($p, 'Control: the solid-fill stylesheet must exist.');

    return (string) file_get_contents($p);
  }

  /**
   * The apex_social icon component stylesheet, which owns the colors.
   *
   * @return string
   *   File contents.
   */
  private static function iconsCss(): string {
    $p = dirname(__DIR__, 4) . '/apex_social/components/icons/icons.css';
    self::assertFileExists($p, 'Control: apex_social icons.css must exist.');

    return (string) file_get_contents($p);
  }

  /**
   * The knock-out never comes from --r-background alone.
   */
  public function testTheKnockoutDoesNotRelyOnTheRegionBackground(): void {
    $css = self::solidCss();

    $this->assertStringNotContainsString(
      'fill: var(--r-background, Canvas) !important;',
      $css,
      'The solid-fill glyph is painted from --r-background again. That is a '
      . 'region setting and is transparent on any site without a scheme, so '
      . 'every share button becomes a colored circle with nothing in it. The '
      . 'Canvas fallback does NOT rescue it: a var() fallback fires only when '
      . 'the variable is undefined, and this one is defined-and-transparent.',
    );

    $this->assertStringContainsString(
      'var(--apex-social-glyph,',
      $css,
      'The knock-out no longer prefers --apex-social-glyph, the shared '
      . 'variable apex_social already reads. apex_share must use the SAME '
      . 'mechanism, not a parallel one.',
    );
  }

  /**
   * The template passes the glyph variable, not only the tile color.
   */
  public function testTheTemplateEmitsTheGlyphVariable(): void {
    $p = dirname(__DIR__, 3) . '/components/button/button.twig';
    $this->assertFileExists($p);
    $twig = (string) file_get_contents($p);

    $this->assertStringContainsString('--apex-social-glyph', $twig,
      'button.twig sets the tile color but no glyph color, so the '
      . 'stylesheet has nothing to knock out with.',
    );
    $this->assertStringContainsString('--apex-share-platform-color', $twig,
      'Control: the tile color must still be emitted.',
    );
  }

  /**
   * The share bar knocks out exactly the way the social bar does.
   *
   * ⭐ THIS IS THE REAL INVARIANT, and getting it wrong is what made the
   * buttons ugly. My first fix invented `--apex-share-platform-glyph` and
   * bolted a parallel color table onto apex_social. apex_social already had
   * the whole mechanism -- one `--apex-social-glyph` set per list item in
   * Twig -- and apex_share had simply never adopted it (rule 30: the suite
   * already ships it, do not rebuild it).
   *
   * Pinning the two declarations as IDENTICAL is what stops them drifting
   * into two looks for one icon set.
   */
  public function testShareKnocksOutTheSameWayAsSocial(): void {
    $share = self::solidCss();
    $socialPath = dirname(__DIR__, 4)
      . '/apex_social/css/features/apex-social-fill-solid.css';
    $this->assertFileExists($socialPath, 'Control: social fill-solid must exist.');
    $social = (string) file_get_contents($socialPath);

    $needle = 'fill: var(--apex-social-glyph, var(--r-background, Canvas)) !important;';

    $this->assertStringContainsString($needle, $social,
      'Control: apex_social no longer uses this declaration, so the thing '
      . 'apex_share is being held to has moved. Re-read social before trusting '
      . 'this test.',
    );
    $this->assertStringContainsString($needle, $share,
      'apex_share knocks out its glyph differently from apex_social. They '
      . 'share one icon set, so two mechanisms means two looks -- which is '
      . 'exactly what the maintainer saw as "ugly" on 2026-09-08.',
    );
  }

  /**
   * The stroke-based utility icons are knocked out opaquely too.
   *
   * ⭐ THE SECOND HALF OF THE SAME BUG, AND IT SURVIVED THE FIRST FIX BY
   * THREE LINES. The rule above was corrected on 2026-09-08; the sibling rule
   * immediately below it still read `stroke: var(--r-background, Canvas)`, and
   * on 2026-09-09 the owner reported copy / web-share / print / QR as solid
   * tiles with nothing in them. Measured on d12b: tile rgb(0, 0, 0), stroke
   * rgba(0, 0, 0, 0).
   *
   * These four are line drawings carrying `fill="none"`, so the fill rule's
   * `:not([fill="none"])` guard deliberately skips them and their color comes
   * from `stroke` instead. Two properties, one defect class -- which is why
   * this test asks the QUESTION ("does any knock-out read the region
   * background?") rather than pinning one more literal.
   *
   * ⚠ AND WHY THE PAIR FAILED ASYMMETRICALLY, because it is the reason nobody
   * spotted it by reading: the tile falls back to `--r-text`, which resolves
   * to `currentcolor` and is always visible, while the glyph falls back to
   * `--r-background`, which resolves to `transparent` and is not. Half a
   * broken pair rendering correctly is what made the other half look
   * deliberate.
   */
  public function testTheUtilityIconsDoNotStrokeFromTheRegionBackground(): void {
    $css = self::solidCss();

    // Control first: the utility rule must still be in this file at all, or
    // the assertion below passes on a stylesheet that stopped styling them.
    $this->assertStringContainsString(
      '.apex-share__item--qrcode .apex-share__icon svg',
      $css,
      'Control: the utility-icon rule has gone from the solid-fill '
      . 'stylesheet, so this test would pass while measuring nothing.',
    );

    $offenders = [];
    foreach (explode("\n", $css) as $i => $line) {
      $trimmed = trim($line);
      if (!str_starts_with($trimmed, 'stroke:')) {
        continue;
      }
      if (str_contains($trimmed, '--r-background')) {
        $offenders[] = sprintf('line %d: %s', $i + 1, $trimmed);
      }
    }

    $this->assertSame([], $offenders, sprintf(
      "A knock-out stroke is painted from --r-background again:\n  %s\n"
      . 'That variable is a region setting and is transparent on any site '
      . 'without a scheme, so the utility buttons render as filled tiles with '
      . 'no icon in them. The `Canvas` fallback cannot rescue it -- a var() '
      . 'fallback fires only when the variable is UNDEFINED, and this one is '
      . 'defined-and-transparent.',
      implode("\n  ", $offenders),
    ));

    $this->assertStringContainsString(
      'stroke: var(--apex-social-glyph, Canvas);',
      $css,
      'The utility icons no longer read the shared glyph variable with an '
      . 'opaque fallback, so a custom per-item color can no longer reach '
      . 'them.',
    );
  }

}
