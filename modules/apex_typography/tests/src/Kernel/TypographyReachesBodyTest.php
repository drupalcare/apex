<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Kernel;

use Drupal\apex\Hook\ApexTokenHooks;
use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that the typography setting reaches `body` and every text step.
 *
 * Two defects, both measured on solo.local (setting 1.5, body paragraph 1.7):
 * - `--apex-body-line-height` and `--apex-text-base` were written on
 *   `.apex-page` only, so `body` (apex-base.css `:where(body)`) and any text
 *   outside the page wrapper never saw the owner's value.
 * - fixed mode re-set `--apex-text-base` only, leaving `--apex-text-xs`,
 *   `-2xs` and `-lg` on their `:root` defaults; auto wrote xs/2xs only when
 *   the base or width differed from the default, so the `:root` 2xs (below
 *   the scale's own 14px floor) won on a default install.
 *
 * Kernel, not Functional: both emitters are reached directly, as
 * DefaultlessSettingReadTest does; the hook's public entry point stands down
 * unless an APEX theme is active.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
#[RunTestsInSeparateProcesses]
final class TypographyReachesBodyTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_theme_settings',
    'apex_typography',
  ];

  /**
   * The theme whose settings are read.
   */
  private const THEME = 'apex_theme';

  /**
   * Every step fixed mode writes around the body.
   */
  private const STEPS = ['2xs', 'xs', 'lg', 'xl', '2xl', '3xl', '4xl'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system', 'apex_typography']);
    $this->config('core.extension')->set('theme.' . self::THEME, 0)->save();
    $this->container->get('theme_handler')->reset();
  }

  /**
   * Auto mode writes no body line height at all: it would be a no-op.
   *
   * In auto the value is `var(--apex-leading-base)`, which is also the
   * `:root` default in apex-tokens.css; the scale's leading-base is the
   * same fixed 1.5, so neither body nor the page wrapper needs it (rule 34).
   */
  public function testAutoWritesNoBodyLineHeight(): void {
    $default = $this->tokenCss(1400.0);
    $this->store('typography__base_size_unit', 'px');
    $this->store('typography__base_size_value', 20.0);
    $changed = $this->tokenCss(1400.0);

    foreach (['default' => $default, 'changed base' => $changed] as $case => $css) {
      $this->assertStringNotContainsString('--apex-body-line-height', $css, $case);
    }
    // INVERTED (headings brief, Amendment 1): the heading map moved to
    // apex_theme's apex-typography-base.css, so auto writes no heading size
    // or line height. Control: the heading margin is still written.
    $this->assertStringNotContainsString('--apex-h1-', $default);
    $this->assertStringContainsString('--apex-heading-margin:var(--apex-space-s)', $default);
  }

  /**
   * Auto mode's page rule applies the font line-height adjustment.
   */
  public function testAutoPageLineHeightAppliesTheFontAdjustment(): void {
    $css = $this->builder()->buildCss(self::THEME);

    $this->assertStringContainsString(
      '.apex-page{font-size:var(--apex-text-base);line-height:calc(var(--apex-body-line-height) * var(--apex-font-lh-adjust))}',
      $css
    );
  }

  /**
   * Auto mode with a changed base writes the text steps on `body` too.
   *
   * Base, xs, 2xs and lg: small and large text outside the page wrapper
   * follow the owner's scale, not the `:root` defaults.
   */
  public function testAutoWritesAChangedBaseOnBody(): void {
    $this->store('typography__base_size_unit', 'px');
    $this->store('typography__base_size_value', 20.0);

    $css = $this->tokenCss(1400.0);

    $body = [];
    $this->assertSame(1, preg_match('/(?:^|\})body\{([^}]*)\}/', $css, $body), 'One body rule.');
    $this->assertMatchesRegularExpression('/--apex-text-base:clamp\(/', $body[1]);
    foreach (['--apex-text-xs:', '--apex-text-2xs:', '--apex-text-lg:'] as $name) {
      $this->assertStringContainsString($name, $body[1]);
    }
  }

  /**
   * Auto mode writes the scale only when the owner changed it (rule 34).
   *
   * At the default base and width apex-tokens.css already declares exactly
   * what the scale computes (TypeScaleTokenDefaultsDriftTest), so nothing is
   * written: no small steps on the page and no body rule at all.
   */
  public function testAutoWritesTheSmallStepsOnlyWhenTheScaleChanges(): void {
    $default = $this->tokenCss(1400.0);

    $this->assertStringNotContainsString('--apex-text-xs:', $default);
    $this->assertStringNotContainsString('--apex-text-2xs:', $default);
    $this->assertDoesNotMatchRegularExpression('/(^|\})body\{/', $default);

    // Control: a changed base writes them, from the scale.
    $this->store('typography__base_size_unit', 'px');
    $this->store('typography__base_size_value', 24.0);
    $changed = $this->tokenCss(1400.0);
    $this->assertMatchesRegularExpression('/\.apex-page\{[^}]*--apex-text-xs:/', $changed);
    $this->assertMatchesRegularExpression('/\.apex-page\{[^}]*--apex-text-2xs:/', $changed);
  }

  /**
   * Fixed mode writes the owner's base and line height on `body`.
   */
  public function testFixedWritesBaseAndLineHeightOnBody(): void {
    $this->setFixed(20.0, 1.8);

    $css = $this->builder()->buildCss(self::THEME);

    $this->assertStringContainsString(
      'line-height:calc(var(--apex-body-line-height) * var(--apex-font-lh-adjust))}',
      $css,
      'The page applies the font adjustment, as apex_theme\'s body rule does.'
    );
    $this->assertStringContainsString('body{--apex-text-base:20px}', $css);
    $this->assertMatchesRegularExpression('/(^|\})body\{[^}]*--apex-body-line-height:1\.8\}/', $css);
    // Every breakpoint re-declares it, like the page wrapper does.
    foreach (BreakpointLadder::PX as $bp) {
      $remBp = round($bp / FluidScaleCalculatorInterface::ROOT_FONT_SIZE, 4);
      $this->assertMatchesRegularExpression(
        '/@media\(min-width:' . preg_quote((string) $remBp, '/')
        . 'rem\)\{[^@]*\}body\{[^}]*--apex-body-line-height:1\.8\}/',
        $css,
        'Breakpoint ' . $bp
      );
    }
  }

  /**
   * Fixed mode writes every step around the body at every breakpoint.
   *
   * INVERTED (headings brief, Amendment 1): the blocks were found by
   * `--apex-h1-font-size`, which fixed mode no longer writes; apex_theme
   * maps the headings onto the steps, so the blocks are found by the h1
   * step, 4xl, and no heading variable is written at all.
   */
  public function testFixedWritesTheTextStepsPerBreakpoint(): void {
    $this->setFixed(20.0, 1.5);

    $css = $this->builder()->buildCss(self::THEME);
    $this->assertStringNotContainsString('--apex-h1-font-size', $css);
    $this->assertStringNotContainsString('-line-height:calc', $css);

    $blocks = [];
    preg_match_all('/\.apex-page\{([^}]*--apex-text-4xl[^}]*)\}/', $css, $blocks);
    $this->assertCount(
      count(BreakpointLadder::PX) + 1,
      $blocks[1],
      'One scale block for the base and one per breakpoint.'
    );
    foreach ($blocks[1] as $block) {
      foreach (self::STEPS as $step) {
        $this->assertStringContainsString('--apex-text-' . $step . ':', $block);
      }
    }

    // Body gets the same steps at the base and every breakpoint, so small
    // and large text outside the page wrapper follow the setting too.
    $bodies = [];
    preg_match_all('/\}body\{([^}]*--apex-body-line-height[^}]*)\}/', $css, $bodies);
    $this->assertCount(count(BreakpointLadder::PX) + 1, $bodies[1], 'One body rule per breakpoint.');
    foreach ($bodies[1] as $index => $body) {
      foreach (self::STEPS as $step) {
        $this->assertStringContainsString('--apex-text-' . $step . ':', $body);
      }
      $this->assertSame(
        $this->declared('--apex-text-lg', $blocks[1][$index]),
        $this->declared('--apex-text-lg', $body),
        'Body and page carry the same lg at breakpoint ' . $index
      );
    }

    // Control: the steps follow the stored base.
    $this->setFixed(24.0, 1.5);
    $changed = $this->builder()->buildCss(self::THEME);
    $this->assertNotSame(
      $this->declared('--apex-text-lg', $css),
      $this->declared('--apex-text-lg', $changed)
    );
  }

  /**
   * Fixed mode's 4xl (h1) at each breakpoint is the owner's body x ratio^5.
   *
   * The calculator's value reaches the page at the base and at every
   * breakpoint, and it is above the body everywhere: with a 20px body, h1 on
   * phones was 31.85px from the scale's own shrunken base; now 49.77px.
   */
  public function testFixedWritesTheFourXlStepFromTheOwnersBody(): void {
    $this->setFixed(20.0, 1.5);
    $css = $this->builder()->buildCss(self::THEME);
    $scale = $this->container->get('apex.fluid_scale_calculator')
      ->buildManualTypeScale(20.0, BreakpointLadder::PX, maxViewport: (float) FluidScaleCalculatorInterface::MAX_VIEWPORT);

    $this->assertStringContainsString('.apex-page{--apex-heading-margin:1.25rem;--apex-text-2xs:', $css);
    $this->assertStringContainsString('--apex-text-4xl:' . $scale['base']['4xl_size'] . ';', $css);
    foreach (BreakpointLadder::PX as $bp) {
      $remBp = round($bp / FluidScaleCalculatorInterface::ROOT_FONT_SIZE, 4);
      $this->assertMatchesRegularExpression(
        '/@media\(min-width:' . preg_quote((string) $remBp, '/') . 'rem\)\{\.apex-page\{[^}]*--apex-text-4xl:'
        . preg_quote((string) $scale[(int) $bp]['4xl_size'], '/') . ';/',
        $css,
        'Breakpoint ' . $bp
      );
      $this->assertGreaterThan(1.25, (float) $scale[(int) $bp]['4xl_size'], 'Above the 1.25rem body at ' . $bp);
    }
  }

  /**
   * Title and site name on auto follow the FIXED body, through 4xl and 3xl.
   *
   * The parent maps them to var(--apex-text-4xl) and var(--apex-text-3xl) in
   * either mode; fixed mode used to write neither step, so they kept their
   * 16px defaults (QA: h1.title-text 46.94px at 12, 16 and 20px). Control:
   * a different body writes a different 4xl and 3xl.
   */
  public function testFixedTitleAndSiteNameAutoFollowTheFixedBody(): void {
    $this->setFixed(20.0, 1.5);
    $tokens = $this->tokenCss(1400.0);
    $this->assertStringContainsString('--apex-title-sm:var(--apex-text-4xl)', $tokens);
    $this->assertStringContainsString('--apex-title-lg:var(--apex-text-4xl)', $tokens);
    $this->assertStringContainsString('--apex-site-name-lg:var(--apex-text-3xl)', $tokens);

    $at20 = $this->builder()->buildCss(self::THEME);
    $this->setFixed(12.0, 1.5);
    $at12 = $this->builder()->buildCss(self::THEME);

    foreach (['--apex-text-4xl', '--apex-text-3xl'] as $name) {
      $this->assertNotSame('', $this->declared($name, $at20), $name . ' is written');
      $this->assertNotSame($this->declared($name, $at12), $this->declared($name, $at20), $name . ' follows the body');
    }
  }

  /**
   * Returns the inline CSS builder.
   *
   * @return \Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface
   *   The builder.
   */
  private function builder(): TypographyInlineCssBuilderInterface {
    return $this->container->get(TypographyInlineCssBuilderInterface::class);
  }

  /**
   * Runs ApexTokenHooks::buildOverrideCss() for the test theme.
   *
   * @param float $maxViewport
   *   The ceiling the fluid scale interpolates to, in px.
   *
   * @return string
   *   The override CSS.
   */
  private function tokenCss(float $maxViewport): string {
    $hooks = $this->container->get(ApexTokenHooks::class);
    $method = new \ReflectionMethod($hooks, 'buildOverrideCss');
    $css = $method->invoke($hooks, self::THEME, $maxViewport);
    $this->assertIsString($css);
    return $css;
  }

  /**
   * Stores fixed (fluid auto off) typography.
   *
   * @param float $basePx
   *   The base size in px.
   * @param float $lineHeight
   *   The body line height.
   */
  private function setFixed(float $basePx, float $lineHeight): void {
    $this->store('typography__fluid_auto_on', FALSE);
    $this->store('typography__base_size_unit', 'px');
    $this->store('typography__base_size_value', $basePx);
    $this->store('typography__line_height', $lineHeight);
  }

  /**
   * Returns the first value declared for a custom property.
   *
   * @param string $name
   *   The custom property name.
   * @param string $css
   *   The CSS to search.
   *
   * @return string
   *   The value, or '' when it is not declared.
   */
  private function declared(string $name, string $css): string {
    $match = [];
    preg_match('/' . preg_quote($name, '/') . ':([^;}]+)/', $css, $match);
    return $match[1] ?? '';
  }

  /**
   * Stores a theme setting and drops the provider's memory cache.
   *
   * @param string $key
   *   The setting key.
   * @param mixed $value
   *   The value.
   */
  private function store(string $key, mixed $value): void {
    $this->config(self::THEME . '.settings')->set($key, $value)->save();
    $this->container->get('cache.memory')->deleteAll();
  }

}
