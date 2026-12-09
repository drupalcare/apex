<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Contract test: the Mono/Duo CSS block must exist in the theme.
 *
 * The scheme engine emits per-region `--r-background` values;
 * `themes/apex_theme/css/base/apex-variables-regions.css` paints them on
 * `.apex-container` (Mono) or on `.apex-container` (via
 * `--r-background-outer`) and `.apex-container__inner` (via
 * `--r-background`) under `.apex-page--duo`. A rename or deleted
 * `oklch(from …)` derivation would break the contract silently, so the four
 * expected selectors are a tripwire.
 *
 * Declarations are asserted per rule, not per rule body: a rule may grow
 * declarations but must not read the wrong layer's source variable.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
class MonoDuoCssContractTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Relative path from the mix project root to the canonical CSS file.
   */
  private const CSS_RELATIVE_PATH = 'themes/apex_theme/css/base/apex-variables-regions.css';

  /**
   * Returns the canonical CSS file contents.
   *
   * Resolved from the test file, independent of the working directory.
   *
   * @return string
   *   The full CSS source.
   */
  private function loadCss(): string {
    // Nine levels up from this directory reaches the project root.
    $projectRoot = self::requireMonorepoRoot();
    $cssPath = $projectRoot . '/' . self::CSS_RELATIVE_PATH;
    self::assertFileExists(
      $cssPath,
      'Canonical CSS file not found at expected path: ' . $cssPath,
    );
    $contents = file_get_contents($cssPath);
    self::assertIsString($contents);
    self::assertNotSame('', $contents);
    return $contents;
  }

  /**
   * Canonicalizes CSS so formatting cannot change the meaning.
   *
   * Strips comments, collapses whitespace and optional padding around
   * `{ } > ,` and after `: ;`. Whitespace before `:` is kept: it separates a
   * descendant combinator from a compound selector. Needles use the same
   * function.
   *
   * @param string $css
   *   Raw CSS, or a fragment to match against it.
   *
   * @return string
   *   The canonical form.
   */
  private function canonicalize(string $css): string {
    $css = (string) preg_replace('#/\*.*?\*/#s', ' ', $css);
    $css = (string) preg_replace('/\s+/', ' ', $css);
    $css = (string) preg_replace('/\s*([{}>,])\s*/', '$1', $css);
    $css = (string) preg_replace('/\(\s+/', '(', $css);
    $css = (string) preg_replace('/\s+\)/', ')', $css);
    $css = (string) preg_replace('/([:;])\s+/', '$1', $css);
    return trim($css);
  }

  /**
   * Returns the declaration block of the rule with the given selector.
   *
   * Fails when no rule carries exactly that selector (the rename tripwire).
   * The selector must start a rule, so a longer one ending with it cannot
   * satisfy it.
   *
   * @param string $selector
   *   The selector, written as it appears in the file.
   * @param string $css
   *   The full CSS source.
   *
   * @return string
   *   The canonical declaration block, without the braces.
   */
  private function ruleBody(string $selector, string $css): string {
    $pattern = '/(?:^|[{},])'
      . preg_quote($this->canonicalize($selector), '/')
      . '\{([^{}]*)\}/';
    $matched = preg_match($pattern, $this->canonicalize($css), $matches);
    self::assertSame(
      1,
      $matched,
      'No rule found for selector: ' . $selector,
    );
    return $matches[1];
  }

  /**
   * Asserts a rule declares something, ignoring the rest of the block.
   *
   * Case-insensitive, as CSS property names and keywords are.
   *
   * @param string $declaration
   *   The declaration, written as it appears in the file.
   * @param string $body
   *   A canonical declaration block from ::ruleBody().
   * @param string $message
   *   Assertion failure message.
   */
  private function assertDeclares(
    string $declaration,
    string $body,
    string $message,
  ): void {
    self::assertStringContainsStringIgnoringCase(
      $this->canonicalize($declaration),
      $body,
      $message,
    );
  }

  /**
   * Rule 1 of the Duo block: --r-background-outer is derived via oklch.
   *
   * Slots are excluded: they stay flat in Duo so the inset frame applies only
   * at shell boundaries (see `apex-variables-regions.css`).
   */
  public function testDuoOklchDerivationExists(): void {
    $body = $this->ruleBody(
      '.apex-page--duo :where(.apex-container)',
      $this->loadCss(),
    );

    $this->assertDeclares(
      '--r-background-outer: oklch(from var(--r-background) calc(l - 0.04) c h);',
      $body,
      'Duo mode must derive --r-background-outer via oklch(from var(--r-background) calc(l - 0.04) c h) on .apex-container only — slots must remain excluded.',
    );
  }

  /**
   * Guard: the Duo derivation must NOT cover .apex-region-slot.
   *
   * Slots stay flat in Duo by design; widening the selector to
   * `:where(.apex-container, .apex-region-slot)` fires this test.
   */
  public function testDuoDerivationDoesNotCoverSlots(): void {
    $css = $this->canonicalize($this->loadCss());

    self::assertStringNotContainsString(
      $this->canonicalize('.apex-page--duo :where(.apex-container, .apex-region-slot)'),
      $css,
      'Duo derivation must not include .apex-region-slot — slots stay flat in Duo by design.',
    );
  }

  /**
   * Rule 2 of the Duo block: Duo paints the outer container.
   *
   * Every background layer on the outer frame reads an
   * `--r-background-outer*` variable; one reading `--r-background` would
   * paint the inner color on the frame and collapse Duo.
   */
  public function testDuoOuterPaintRuleExists(): void {
    $body = $this->ruleBody(
      '.apex-page--duo .apex-container',
      $this->loadCss(),
    );

    $this->assertDeclares(
      'background-color: var(--r-background-outer);',
      $body,
      'Duo mode must paint .apex-container with var(--r-background-outer).',
    );
    $this->assertDeclares(
      'background-image: var(--r-background-outer-image, none);',
      $body,
      'Duo mode must paint .apex-container with var(--r-background-outer-image, none).',
    );
    self::assertSame(
      [],
      $this->innerOnlyReferences($body),
      'Every background layer on the Duo outer frame must read an --r-background-outer* variable; these read the inner source instead.',
    );
  }

  /**
   * Rule 3 of the Duo block: Mono still paints the outer container.
   *
   * Mono paints the region's own color flat; `:not(.apex-page--duo)` keeps it
   * out of Duo. Image layers legitimately name both families; only the
   * derived color is forbidden.
   */
  public function testMonoOuterPaintRuleExists(): void {
    $body = $this->ruleBody(
      '.apex-page:not(.apex-page--duo) .apex-container',
      $this->loadCss(),
    );

    $this->assertDeclares(
      'background-color: var(--r-background);',
      $body,
      'Mono mode must paint .apex-container with var(--r-background), on a selector that only fires when the page lacks the apex-page--duo modifier.',
    );
    self::assertStringNotContainsString(
      $this->canonicalize('var(--r-background-outer)'),
      $body,
      'Mono mode must never paint the Duo-derived --r-background-outer tone — Mono is one flat color per region.',
    );
  }

  /**
   * Rule 4 of the Duo block: Duo paints the inner container.
   *
   * The inner layer reads the `--r-background*` family; a reference to
   * `--r-background-outer*` would mean the frame tone leaked inside.
   */
  public function testDuoInnerPaintRuleExists(): void {
    $body = $this->ruleBody(
      '.apex-page--duo .apex-container > .apex-container__inner',
      $this->loadCss(),
    );

    $this->assertDeclares(
      'background-color: var(--r-background);',
      $body,
      'Duo mode must paint .apex-container__inner with var(--r-background) as a direct child of .apex-container.',
    );
    $this->assertDeclares(
      'background-image: var(--r-background-image, none);',
      $body,
      'Duo mode must paint .apex-container__inner with var(--r-background-image, none).',
    );
    self::assertStringNotContainsString(
      $this->canonicalize('--r-background-outer'),
      $body,
      'The Duo inner layer must not read the derived --r-background-outer* family — that tone belongs to the outer frame only.',
    );
  }

  /**
   * Returns inner-source variable references found in a rule body.
   *
   * Used by the Duo outer rule; returns the offenders so a failure names them.
   *
   * @param string $body
   *   A canonical declaration block from ::ruleBody().
   *
   * @return list<string>
   *   The `--r-background*` references that are not outer-family.
   */
  private function innerOnlyReferences(string $body): array {
    preg_match_all('/--r-background[a-z0-9-]*/', $body, $matches);
    $inner = array_filter(
      $matches[0],
      static fn (string $name): bool => !str_starts_with($name, '--r-background-outer'),
    );
    return array_values(array_unique($inner));
  }

  /**
   * Rule 13: SVG icons inside buttons inherit button text color.
   *
   * The engine produces --r-button-text and expects the theme CSS to apply it
   * to button-child SVGs via currentColor.
   */
  public function testButtonSvgCurrentColorRuleExists(): void {
    $css = $this->canonicalize($this->loadCss());

    // The full selector list is long; just assert the key pieces.
    $this->assertDeclares(
      'button,',
      $css,
      'The button-svg rule must cover native <button>.',
    );
    $this->assertDeclares(
      '.button,',
      $css,
      'The button-svg rule must cover .button (Drupal themed anchor buttons).',
    );
    $this->assertDeclares(
      '[role="button"]',
      $css,
      'The button-svg rule must cover [role="button"] for ARIA-promoted elements.',
    );
    $this->assertDeclares(
      'stroke: currentcolor;',
      $css,
      'The button-svg rule must set stroke to currentcolor so SVG icons track the button text color.',
    );
  }

}
