<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit\Service\Form;

use Drupal\apex\Service\Color\HexColor;
use Drupal\apex_form\Service\Form\MessageColorAnalyzer;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the message-color CSS variable composition.
 *
 * BuildCss() emits one --apex-msg-{type} custom property per message type the
 * owner has set, scoped to .apex-page.apex-page. Unset and invalid types are
 * omitted, so a hostile config value never reaches the stylesheet and the
 * theme's own `@layer apex.tokens` default applies untouched.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MessageColorAnalyzer::class)]
#[Group('apex_form')]
final class MessageColorAnalyzerTest extends UnitTestCase {

  /**
   * With nothing stored the module emits NOTHING, so the theme's default wins.
   *
   * `ApexFormHooks` skips injection on `''`, so a default site carries no
   * msg-color `<style>` tag.
   */
  public function testNothingIsEmittedWhenNoColorIsSet(): void {
    $this->assertSame('', $this->analyzer([])->buildCss('apex_theme'));
  }

  /**
   * Only the type the owner actually set is emitted.
   *
   * The other three stay absent so the theme's declaration remains reachable.
   */
  public function testOnlyTheSetTypeIsEmitted(): void {
    $css = $this->analyzer(['form__msg_error' => '#112233'])->buildCss('apex_theme');

    $this->assertSame('.apex-page.apex-page{--apex-msg-error:#112233}', $css);
    $this->assertStringNotContainsString('--apex-msg-warning', $css);
    $this->assertStringNotContainsString('--apex-msg-status', $css);
    $this->assertStringNotContainsString('--apex-msg-info', $css);
  }

  /**
   * A non-hex value is omitted, not replaced with the constant.
   *
   * The page still paints the theme's `#dc3545`.
   */
  public function testANonHexValueIsOmitted(): void {
    $css = $this->analyzer(['form__msg_error' => 'red'])->buildCss('apex_theme');

    $this->assertSame('', $css);
    $this->assertStringNotContainsString('red', $css);
    $this->assertStringNotContainsString('#dc3545', $css);
  }

  /**
   * A malformed (5-digit) hex is omitted, and a good sibling still survives.
   *
   * The valid sibling is the control: a `buildCss()` returning `''` would
   * otherwise pass every test here.
   */
  public function testAMalformedHexIsOmittedWhileAValidSiblingSurvives(): void {
    $css = $this->analyzer([
      'form__msg_warning' => '#12345',
      'form__msg_status' => '#00ff00',
    ])->buildCss('apex_theme');

    $this->assertStringNotContainsString('--apex-msg-warning', $css);
    $this->assertStringNotContainsString('#12345', $css);
    $this->assertSame('.apex-page.apex-page{--apex-msg-status:#00ff00}', $css);
  }

  /**
   * GetDefaults exposes the canonical per-type default hexes.
   */
  public function testGetDefaults(): void {
    $this->assertSame(
      [
        'error' => '#dc3545',
        'warning' => '#ffc107',
        'status' => '#198754',
        'info' => '#0d6efd',
      ],
      $this->analyzer([])->getDefaults(),
    );
  }

  /**
   * Builds the analyzer around a theme-settings map.
   *
   * @param array<string, mixed> $settings
   *   The theme-settings key => value map.
   *
   * @return \Drupal\apex_form\Service\Form\MessageColorAnalyzer
   *   The service under test.
   */
  private function analyzer(array $settings): MessageColorAnalyzer {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed
        => $settings[$key] ?? NULL,
    );

    // A real HexColor (no dependencies) so the tests measure the actual
    // stored-hex contract rather than a stub's.
    $analyzer = new MessageColorAnalyzer(new HexColor());
    $analyzer->setThemeSettingsProvider($provider);

    return $analyzer;
  }

}
