<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\FluidScale;

use Drupal\apex\Service\FluidScale\FluidScaleCalculator;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins apex_theme's type-scale defaults to the calculator at the default base.
 *
 * Rule 34: the theme declares the default and the module writes only what the
 * owner changed. That holds only while the theme's `:root` defaults in
 * apex-tokens.css are exactly what FluidScaleCalculator::buildTypeScale()
 * computes for the default 16px base and 1400px ceiling. They were not:
 * `--apex-text-2xs` was 0.75rem, below the scale's own 14px floor, so
 * ApexTokenHooks wrote xs and 2xs on every page whatever the owner chose.
 *
 * The second half pins the body channel: what ApexTokenHooks and
 * apex_typography write on `body` must be read by apex_theme's body rule,
 * or the write reaches nothing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FluidScaleCalculator::class)]
#[Group('apex')]
final class TypeScaleTokenDefaultsDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The theme's token file, relative to the repository root.
   */
  private const TOKENS = 'themes/apex_theme/css/base/apex-tokens.css';

  /**
   * The theme's base stylesheet, relative to the repository root.
   */
  private const BASE = 'themes/apex_theme/css/base/apex-base.css';

  /**
   * Every type-scale token in apex-tokens.css equals the calculator at 16px.
   */
  public function testTokenDefaultsEqualTheScaleAtTheDefaultBase(): void {
    $declared = $this->scaleTokens();
    $computed = (new FluidScaleCalculator())->buildTypeScale(
      (float) FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
    );

    // Count floor: eight text steps and eight leading steps, so a scan that
    // reads nothing cannot pass.
    $this->assertCount(16, $declared, 'apex-tokens.css text/leading steps.');
    $this->assertSame(array_keys($computed), array_intersect(array_keys($computed), array_keys($declared)), 'Every computed token is declared.');

    foreach ($computed as $name => $value) {
      $this->assertSame($value, $declared[$name], $name . ' in ' . self::TOKENS);
    }
  }

  /**
   * Control: a different base disagrees, so the comparison is not vacuous.
   */
  public function testADifferentBaseDisagrees(): void {
    $declared = $this->scaleTokens();
    $computed = (new FluidScaleCalculator())->buildTypeScale(20.0);

    $this->assertNotSame($computed['--apex-text-base'], $declared['--apex-text-base']);
  }

  /**
   * The theme's body rule reads both variables written on body.
   *
   * Without `font-size: var(--apex-text-base)` the body size written for
   * text outside the page wrapper reached nothing.
   */
  public function testTheBodyRuleReadsTheBodyVariables(): void {
    $css = (string) file_get_contents($this->root() . '/' . self::BASE);
    $match = [];
    $this->assertSame(1, preg_match('/:where\(body\)\s*\{([^}]*)\}/', $css, $match), 'apex-base.css has a :where(body) rule.');

    $this->assertMatchesRegularExpression('/(^|;|\s)font-size:\s*var\(--apex-text-base\)\s*;/', $match[1]);
    $this->assertMatchesRegularExpression('/line-height:\s*calc\(var\(--apex-body-line-height\)/', $match[1]);
  }

  /**
   * Returns the --apex-text-* and --apex-leading-<step> tokens on :root.
   *
   * @return array<string, string>
   *   Value keyed by custom property name.
   */
  private function scaleTokens(): array {
    $css = (string) file_get_contents($this->root() . '/' . self::TOKENS);
    $root = [];
    $this->assertSame(1, preg_match('/:root\s*\{(.*?)\n\}/s', $css, $root), 'apex-tokens.css has a :root block.');

    $steps = implode('|', array_map(
      static fn(string $step): string => preg_quote($step, '/'),
      array_keys(FluidScaleCalculatorInterface::LEADING),
    ));
    $matches = [];
    preg_match_all('/^\s*(--apex-(?:text|leading)-(?:' . $steps . ')):\s*([^;]+);/m', $root[1], $matches, PREG_SET_ORDER);

    $tokens = [];
    foreach ($matches as $match) {
      $tokens[$match[1]] = trim($match[2]);
    }
    return $tokens;
  }

  /**
   * Returns the repository root.
   *
   * @return string
   *   The absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
