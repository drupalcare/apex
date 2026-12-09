<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every animated-border variable the hook emits must be read by the CSS.
 *
 * This pins the half of the chain no other test in this module measures.
 * `AnimationPageOutputTest::testTheAnimatedBorderVariablesReachThePage()`
 * proves the injector *writes* `--apex-animated-border-*` into the page, and
 * `AnimationKeywordSanitizationTest` proves the values are sanitized on the
 * way. Neither asks the only question a site builder cares about: **does any
 * rule read it.**
 *
 * That gap shipped a live defect, found on `dd.local` 2026-08-13. Both
 * `border` shorthands in `region-border.css` hardcoded `solid`, and nothing
 * anywhere read `--apex-animated-border-style` or the composite that carries
 * it. So the four-option "Border style" select stored `dashed`, emitted
 * `--apex-animated-border-style:dashed` into the page source, and painted a
 * solid border — measured `borderTopStyle: "solid"` at rest, mid-trace and
 * after the animation finished. Every gate was green, because every gate
 * measured the emission.
 *
 * A regex over two files is a blunt instrument, and it is the right one here:
 * the failure mode is a name that exists on one side of a contract and not
 * the other, which is precisely what comparing the two sides catches.
 *
 * @group apex_animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
final class AnimatedBorderVariableConsumptionTest extends UnitTestCase {

  /**
   * Variables the hook emits that no rule reads, pending a decision.
   *
   * **`--apex-animated-border` is the composite shorthand.** It is emitted on
   * every container that has the animated border on, and as of 2026-08-13
   * nothing in `modules/` or `themes/` writes `var(--apex-animated-border)` —
   * proved with a positive control (the same search finds
   * `--apex-animated-border-width` at `region-border.css:116` and `:135`).
   * The CSS-native color fallback it exists to provide is already stated
   * directly in the keyframes, ten times over, so the composite is a second
   * copy of a fact the stylesheet already owns.
   *
   * It is listed here rather than deleted because a Functional assertion
   * guards it by name ("The composite shorthand lost its CSS-native
   * fallback"), and contradicting a deliberate, stated intent is the
   * maintainer's call, not a passing sweep's. **Open question for them.** If
   * the answer is delete, this constant empties and the test tightens itself.
   *
   * Nothing else may join this list without the same kind of written reason.
   */
  private const UNREAD_PENDING_DECISION = [
    '--apex-animated-border',
  ];

  /**
   * Asserts every emitted border variable is read by the stylesheet.
   */
  public function testEveryEmittedBorderVariableIsReadByTheStylesheet(): void {
    $emitted = $this->emittedVariableNames();
    $css = $this->stylesheet();

    // Prove the search can find a positive before trusting it to find
    // nothing: an empty result and a wrong pattern look identical.
    self::assertStringContainsString(
      'var(--apex-animated-border-width',
      $css,
      'The consumption pattern found no known-good read, so a negative '
      . 'result from it would prove nothing about the other variables.',
    );

    self::assertNotEmpty(
      $emitted,
      'No --apex-animated-border-* declarations were found in the hook, so '
      . 'this test would pass vacuously.',
    );

    foreach ($emitted as $name) {
      if (in_array($name, self::UNREAD_PENDING_DECISION, TRUE)) {
        continue;
      }
      self::assertStringContainsString(
        'var(' . $name,
        $css,
        sprintf(
          'ApexAnimationHooks emits "%s" but no rule in region-border.css '
          . 'reads it. That is a setting the site builder can change, save '
          . 'and see in the page source while nothing on the page moves.',
          $name,
        ),
      );
    }
  }

  /**
   * Asserts the exemption list stays honest.
   *
   * A name may only sit in UNREAD_PENDING_DECISION while it is genuinely
   * unread. Once a rule consumes it, the exemption is a lie that hides the
   * next unread variable behind it.
   */
  public function testTheExemptionListHoldsOnlyGenuinelyUnreadVariables(): void {
    $css = $this->stylesheet();

    foreach (self::UNREAD_PENDING_DECISION as $name) {
      self::assertStringNotContainsString(
        'var(' . $name . ')',
        $css,
        sprintf(
          '"%s" is now read by the stylesheet, so it must be removed from '
          . 'UNREAD_PENDING_DECISION rather than left exempt.',
          $name,
        ),
      );
    }
  }

  /**
   * Returns every --apex-animated-border* custom property the hook declares.
   *
   * @return list<string>
   *   The distinct variable names, in source order.
   */
  private function emittedVariableNames(): array {
    $php = $this->fileContents(
      __DIR__ . '/../../../src/Hook/ApexAnimationHooks.php',
    );

    // Only the left-hand side of a declaration counts as an emission: the
    // composite's body mentions the same names inside var() reads, and
    // counting those would make the hook look like its own consumer.
    preg_match_all(
      "/';?(--apex-animated-border[a-z-]*):/",
      $php,
      $matches,
    );

    return array_values(array_unique($matches[1]));
  }

  /**
   * Returns the stylesheet that consumes the variables.
   *
   * @return string
   *   The file contents.
   */
  private function stylesheet(): string {
    return $this->fileContents(
      __DIR__ . '/../../../assets/css/region-border.css',
    );
  }

  /**
   * Reads a file that must exist, failing loudly when it does not.
   *
   * @param string $path
   *   Absolute path to the file.
   *
   * @return string
   *   The file contents.
   */
  private function fileContents(string $path): string {
    self::assertFileExists(
      $path,
      'The consumption contract cannot be checked against a missing file.',
    );
    $contents = file_get_contents($path);
    self::assertIsString($contents, sprintf('Could not read %s.', $path));

    return $contents;
  }

}
