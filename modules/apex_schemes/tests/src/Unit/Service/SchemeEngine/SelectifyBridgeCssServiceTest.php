<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Selectify's variables reach a dynamic scheme, and only when they should.
 *
 * Each assertion pins a failure mode that yields CSS which looks right and
 * does nothing:
 * - Negative controls: the block must not appear without Selectify installed.
 * - Owner's-choice controls: if the owner picked a Selectify accent, APEX
 *   emits nothing rather than overriding another module's setting.
 * - Layer: un-layered beats layered at any specificity, so wrapping this in
 *   `@layer` would make it dead CSS.
 * - Specificity: the selector leads with `body`.
 * - No hex: a hardcoded stop would not track the region it lands in.
 * - The variable count is exact, so a dropped variable goes red instead of
 *   reverting to Selectify's light default on a dark ground.
 *
 * @group apex_schemes
 *
 * @covers \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SelectifyBridgeCssServiceTest extends UnitTestCase {

  /**
   * Every Selectify custom property this service is contracted to feed.
   *
   * Written out, not counted from the output, so the test states the contract.
   *
   * @var list<string>
   */
  private const EXPECTED_VARIABLES = [
    // Checkbox and radio group — base.
    '--selectify-checkbox-border-color',
    '--selectify-checkbox-bg',
    '--selectify-checkbox-check-circle',
    // Checked.
    '--selectify-checkbox-checked-border-color',
    '--selectify-checkbox-checked-bg',
    '--selectify-checkbox-checked-circle',
    // Disabled.
    '--selectify-checkbox-disabled-border-color',
    '--selectify-checkbox-disabled-bg',
    '--selectify-checkbox-disabled-circle',
    // Hover, active, and the two form states.
    '--selectify-checkbox-hover-border-color',
    '--selectify-checkbox-hover-bg',
    '--selectify-checkbox-active-border-color',
    '--selectify-checkbox-active-bg',
    '--selectify-checkbox-indeterminate-border-color',
    '--selectify-checkbox-indeterminate-bg',
    '--selectify-checkbox-indeterminate-bar',
    '--selectify-checkbox-invalid-border-color',
    '--selectify-checkbox-invalid-bg',
    // Select group.
    '--selectify-select-bg',
    '--selectify-select-hover-bg',
    '--selectify-select-border-color',
    '--selectify-select-focus-border',
    '--selectify-select-color',
    '--selectify-select-focus-border-color',
    '--selectify-select-disabled-bg',
    '--selectify-select-arrow-color',
    '--selectify-dropdown-shadow',
    '--selectify-option-hover-bg',
    '--selectify-option-active-bg',
  ];

  /**
   * Builds the service in a given state.
   *
   * @param bool $installed
   *   Whether `selectify` is to report as installed.
   * @param string $mode
   *   The stored `accent_color_mode`.
   * @param string $accent
   *   The stored `accent_color`.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService
   *   The service under test.
   */
  private function service(
    bool $installed,
    string $mode = 'none',
    string $accent = 'none',
  ): SelectifyBridgeCssService {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')
      ->willReturnCallback(
        static fn (string $module): bool => $module === 'selectify' && $installed,
      );

    $configFactory = $this->getConfigFactoryStub([
      'selectify.settings' => [
        'accent_color_mode' => $mode,
        'accent_color' => $accent,
      ],
    ]);

    return new SelectifyBridgeCssService($moduleHandler, $configFactory);
  }

  /**
   * The emitted CSS in the one state that emits any.
   *
   * @return string
   *   The rendered block.
   */
  private function emitted(): string {
    return $this->service(TRUE)->render();
  }

  /**
   * Nothing at all is emitted when Selectify is not installed.
   *
   * The first negative control: the rest would pass without a module check.
   */
  public function testEmitsNothingWithoutSelectify(): void {
    self::assertSame('', $this->service(FALSE)->render());
  }

  /**
   * Nothing is emitted when the owner has chosen a Selectify accent.
   *
   * The second negative control, protecting another module's setting. `light`
   * with a real accent is Selectify's shipped default.
   */
  public function testEmitsNothingWhenTheOwnerChoseASelectifyAccent(): void {
    self::assertSame(
      '',
      $this->service(TRUE, 'light', 'neutral')->render(),
      'The owner picked an accent; overriding it would make their setting '
      . 'inert.',
    );
    self::assertSame(
      '',
      $this->service(TRUE, 'dark', 'teal')->render(),
      'Dark mode is equally a choice.',
    );
  }

  /**
   * The block IS emitted once the owner selects "None".
   */
  public function testEmitsWhenTheColorModeIsNone(): void {
    self::assertNotSame('', $this->service(TRUE, 'none', 'neutral')->render());
  }

  /**
   * An accent of `none` also means Selectify paints nothing.
   *
   * Mirrors Selectify's gate, where either key being `none` means no accent;
   * checking only the mode would leave the widget in raw browser chrome.
   */
  public function testEmitsWhenTheAccentColorIsNone(): void {
    self::assertNotSame('', $this->service(TRUE, 'light', 'none')->render());
  }

  /**
   * A missing mode is treated as `light`, exactly as Selectify treats it.
   *
   * Selectify falls back with `?: 'light'`; reading unset as "no accent" would
   * paint over a default the owner never saw.
   */
  public function testAnUnsetModeIsTreatedAsLight(): void {
    self::assertSame('', $this->service(TRUE, '', 'neutral')->render());
  }

  /**
   * Exactly the contracted variables are emitted, once each.
   */
  public function testEmitsEveryContractedVariableExactlyOnce(): void {
    $css = $this->emitted();

    foreach (self::EXPECTED_VARIABLES as $variable) {
      self::assertSame(
        1,
        substr_count($css, $variable . ':'),
        sprintf('%s is declared exactly once.', $variable),
      );
    }

    // Exact, not a minimum: an extra variable is drift too.
    preg_match_all('/--selectify-[a-z0-9-]+:/', $css, $found);
    self::assertCount(
      count(self::EXPECTED_VARIABLES),
      $found[0],
      'No Selectify variable is emitted that the contract does not name.',
    );
  }

  /**
   * The block is un-layered, or it is dead CSS.
   *
   * Comments are stripped first: the block explains in prose why it carries
   * no layer, and a substring search would match that sentence.
   */
  public function testIsNotWrappedInACascadeLayer(): void {
    $withoutComments = preg_replace('#/\*.*?\*/#s', '', $this->emitted()) ?? '';

    self::assertSame(
      0,
      preg_match('/@layer\b/', $withoutComments),
      'No @layer at-rule: layered loses to Selectify\'s un-layered defaults.',
    );
  }

  /**
   * The selector leads with `body`.
   */
  public function testSelectorLeadsWithBodyToOutrankAccentFiles(): void {
    $css = $this->emitted();

    self::assertStringContainsString(
      'body .apex-page .selectify-select',
      $css,
      'Leads with body, reaching (0,3,1).',
    );
    self::assertStringContainsString(
      'body .apex-page .selectify-select *',
      $css,
      'Descendants are covered, as in the Solo source.',
    );
  }

  /**
   * Nothing is hardcoded: every color derives from the region variables.
   */
  public function testEveryColorDerivesFromTheRegionVariables(): void {
    $css = $this->emitted();

    self::assertSame(
      0,
      preg_match('/#[0-9a-fA-F]{3,8}\b/', $css),
      'No hex literal: a fixed color cannot track the region it lands in.',
    );
    self::assertSame(0, substr_count($css, 'rgb('), 'No rgb() literal.');

    foreach (['--r-text', '--r-background', '--r-border'] as $driver) {
      self::assertStringContainsString(
        'var(' . $driver . ')',
        $css,
        sprintf('%s drives part of the block.', $driver),
      );
    }

    // Red is not derivable from the three drivers, so the error trio takes
    // the form module's own color.
    self::assertStringContainsString('var(--apex-form-error-color)', $css);
  }

  /**
   * Solo's gradient grammar is carried over unchanged.
   */
  public function testKeepsTheSoloGradientGrammar(): void {
    $css = $this->emitted();

    self::assertStringContainsString('linear-gradient(', $css);
    self::assertStringContainsString('180deg', $css);
    self::assertStringContainsString('radial-gradient(', $css);
    // 45% 45% matches Selectify's own accent files, which read these variables.
    self::assertStringContainsString('circle at 45% 45%', $css);
  }

}
