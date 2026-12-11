<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\CssRuleReaderTrait;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A `.control-btn` gets none of apex_theme's button paint.
 *
 * Apex_theme styles every button on the page outside `nav`
 * (apex-base.css, BUTTONS): padding, border, fill, radius, hover colors, a
 * press transform. Carousel and slider controls (VVJ, Paragraphs Bundles)
 * carry `control-btn` so they keep their own module design (owner,
 * 2026-10-07; the tutorial repository's CONTROL-BTN review, section 1A). A new
 * button rule, or a `:hover`/`:focus-visible`/`:active`/`:disabled` sibling,
 * that forgets the exclusion repaints those controls again, so every
 * page-scoped button selector in the file must exclude `.control-btn`.
 *
 * Lives here, beside SkipLinkPaletteDriftTest, because this lane may not edit
 * themes/; it reads the theme file and skips when the theme is absent.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class ControlBtnExclusionDriftTest extends TestCase {

  use CssRuleReaderTrait;
  use MonorepoRootTrait;

  /**
   * Stylesheets that paint buttons, with the minimum selectors each holds.
   *
   * The shape (padding, border, radius, transform) comes from apex-base.css
   * and the fill and text colors from apex-variables-regions.css. Live QA on
   * 2026-10-08 measured a `.control-btn` still taking the fill because the
   * second file was not checked.
   */
  private const BUTTON_CSS = [
    'themes/apex_theme/css/base/apex-base.css' => 25,
    'themes/apex_theme/css/base/apex-variables-regions.css' => 3,
  ];

  /**
   * The subjects APEX paints as buttons, as a regex on a compound selector.
   */
  private const BUTTON_SUBJECT = '/^(?:button|\.button|input\[type=["\'](?:button|reset|submit)["\']\])(?![\w-])/';

  /**
   * Every page-scoped button selector excludes `.control-btn`.
   */
  public function testEveryButtonRuleSkipsControlButtons(): void {
    foreach (self::BUTTON_CSS as $file => $floor) {
      $path = self::requireMonorepoRoot() . '/' . $file;
      if (!file_exists($path)) {
        $this->markTestSkipped('apex_theme is not present in this checkout.');
      }
      [$checked, $offenders] = $this->grade((string) file_get_contents($path));

      // Control: a scan that read nothing cannot pass.
      $this->assertGreaterThanOrEqual($floor, $checked, "The button rules were not read from $file.");
      $this->assertSame([], $offenders, "These button selectors in $file paint a `.control-btn` too:\n" . implode("\n", $offenders));
    }
  }

  /**
   * The grader goes red on a rule without the exclusion, green with it.
   */
  public function testTheGraderSeesBothCases(): void {
    [$checked, $offenders] = $this->grade(".apex-page button:not(nav button):hover { color: red; }\n.apex-page .button:not(nav .button, .control-btn) { padding: 0; }\n.apex-page :where(.button, button):not(nav :where(.button, button)) { color: red; }\n.apex-page :where(.button, button):not(nav :where(.button, button), :where(.control-btn)) { color: red; }\n.apex-page :where(p, span) { color: red; }");
    $this->assertSame(4, $checked);
    $this->assertSame([
      '.apex-page button:not(nav button):hover',
      '.apex-page :where(.button, button):not(nav :where(.button, button))',
    ], $offenders);
    // Not button paint: an icon inside a button, a nav button, and a rule
    // for every form control.
    [$checked] = $this->grade(".apex-page :where(button, .button) svg { fill: red; }\n.apex-page nav button:hover { color: red; }\n.apex-page :where(button, input, select):disabled { opacity: 0.5; }");
    $this->assertSame(0, $checked);
  }

  /**
   * Lists the page-scoped button selectors that do not skip `.control-btn`.
   *
   * @param string $css
   *   A stylesheet.
   *
   * @return array{0: int, 1: list<string>}
   *   The number of button selectors checked, and the offenders.
   */
  private function grade(string $css): array {
    $checked = 0;
    $offenders = [];
    foreach ($this->cssRules($css) as $rule) {
      foreach ($this->splitSelectorList($rule['selector']) as $selector) {
        $selector = trim($selector);
        // Navigation buttons are excluded from the button paint by design.
        if (!str_starts_with($selector, '.apex-page ') || preg_match('/(^|\s)nav[\s:.\[]/', $selector)) {
          continue;
        }
        // The subject: the last compound, with functional pseudo-classes
        // removed so `:not(nav button)` is not mistaken for the subject.
        $flat = (string) preg_replace('/\((?:[^()]|\([^()]*\))*\)/', '', $selector);
        $parts = preg_split('/[\s>+~]+/', trim($flat)) ?: [];
        if (!preg_match(self::BUTTON_SUBJECT, (string) end($parts)) && !$this->isWhereButtonList($selector)) {
          continue;
        }
        $checked++;
        // Each `:not(...)` argument list, balanced at any depth.
        preg_match_all('/:not(\((?:[^()]++|(?1))*\))/', $selector, $nots);
        if (!str_contains(implode(' ', $nots[1]), '.control-btn')) {
          $offenders[] = $selector;
        }
      }
    }
    return [$checked, $offenders];
  }

  /**
   * Splits a selector list on its top-level commas only.
   *
   * A comma inside `:not(...)`, `:where(...)` or `:is(...)`, at any nesting
   * depth, belongs to that argument list and is not a separator.
   *
   * @param string $list
   *   A comma-separated selector list.
   *
   * @return list<string>
   *   The selectors.
   */
  private function splitSelectorList(string $list): array {
    $parts = [];
    $depth = 0;
    $current = '';
    foreach (str_split($list) as $char) {
      if ($char === ',' && $depth === 0) {
        $parts[] = $current;
        $current = '';
        continue;
      }
      $depth += match ($char) {
        '(' => 1,
        ')' => -1,
        default => 0,
      };
      $current .= $char;
    }
    $parts[] = $current;
    return $parts;
  }

  /**
   * Whether the subject is a `:where(...)` list naming a button subject.
   *
   * @param string $selector
   *   One page-scoped selector.
   *
   * @return bool
   *   TRUE for `.apex-page :where(input[type="submit"], .button, button)...`.
   */
  private function isWhereButtonList(string $selector): bool {
    // The list must be the subject: only pseudo-classes may follow it.
    if (!preg_match('/^\.apex-page\s+:where\(([^()]*)\)((?::[\w-]+(\((?:[^()]++|(?3))*\))?)*)$/', $selector, $match)) {
      return FALSE;
    }
    // Every entry must be a button: a list that also names input, select or
    // textarea is a rule for all form controls, not the button paint.
    foreach (explode(',', $match[1]) as $subject) {
      if (!preg_match(self::BUTTON_SUBJECT, trim($subject))) {
        return FALSE;
      }
    }
    return TRUE;
  }

}
