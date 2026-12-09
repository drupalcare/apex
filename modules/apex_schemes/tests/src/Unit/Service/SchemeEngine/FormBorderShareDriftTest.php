<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidator;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The form border's text share is one number in PHP and in CSS.
 *
 * Rule 16 of SchemeStyleRulesValidator checks the border apex_theme draws:
 * `--apex-form-border-color: color-mix(in srgb, var(--r-text) N%,
 * var(--r-border))` in apex-variables-regions.css. If N moved in one place
 * only, the validator would approve schemes against a border no page draws.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class FormBorderShareDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The stylesheet that declares the token, from the repo root.
   */
  private const REGIONS = '/themes/apex_theme/css/base/apex-variables-regions.css';

  /**
   * The validator's share matches the stylesheet's.
   */
  public function testTheValidatorMixesWhatTheThemeDraws(): void {
    $path = self::requireMonorepoRoot() . self::REGIONS;
    if (!file_exists($path)) {
      $this->markTestSkipped('apex_theme is not present in this checkout.');
    }
    $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($path));
    preg_match_all('/--apex-form-border-color:\s*color-mix\(\s*in srgb\s*,\s*var\(--r-text\)\s*(\d+)%\s*,\s*var\(--r-border\)\s*\)\s*;/', $css, $shares);
    // Control: exactly the one plain declaration (the high-contrast one is
    // the text color, not a mix).
    $this->assertCount(1, $shares[1], 'Expected one --apex-form-border-color mix of text over border in ' . self::REGIONS . '.');
    $this->assertSame(
      SchemeStyleRulesValidator::FORM_BORDER_TEXT_SHARE,
      (int) $shares[1][0],
      'SchemeStyleRulesValidator::FORM_BORDER_TEXT_SHARE and apex-variables-regions.css disagree on the form border text share.',
    );
  }

}
