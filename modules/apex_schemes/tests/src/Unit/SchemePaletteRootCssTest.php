<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\SchemePaletteRootCss;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the `:root` palette and polarity block.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemePaletteRootCss::class)]
#[Group('apex_schemes')]
final class SchemePaletteRootCssTest extends UnitTestCase {

  /**
   * A complete, valid palette.
   */
  private const PALETTE = [
    'primary' => '#344B18',
    'secondary' => '#1f7fa2',
    'accent' => '#d78a3f',
    'ink_light' => '#ebf0e7',
    'ink_dark' => '#181c14',
  ];

  /**
   * Every color is printed, lowercased, in the apex.schemes layer.
   */
  public function testPrintsTheFiveColorsOnRoot(): void {
    $css = (new SchemePaletteRootCss(self::PALETTE, SchemeMode::Light))->render();

    self::assertStringContainsString("@layer apex.schemes {\n:root {\n", $css);
    self::assertStringContainsString('--apex-scheme-primary: #344b18;', $css);
    self::assertStringContainsString('--apex-scheme-secondary: #1f7fa2;', $css);
    self::assertStringContainsString('--apex-scheme-accent: #d78a3f;', $css);
    self::assertStringContainsString('--apex-scheme-ink-light: #ebf0e7;', $css);
    self::assertStringContainsString('--apex-scheme-ink-dark: #181c14;', $css);
  }

  /**
   * Every color is written with six digits, short input included.
   */
  public function testAlwaysSixDigits(): void {
    $css = (new SchemePaletteRootCss(['ink_dark' => '#000', 'ink_light' => '#FFFFFF'] + self::PALETTE, SchemeMode::Light))->render();
    self::assertStringContainsString('--apex-scheme-ink-dark: #000000;', $css);
    self::assertStringContainsString('--apex-scheme-ink-light: #ffffff;', $css);
    self::assertDoesNotMatchRegularExpression('/: #[0-9a-f]{3};/', $css);
  }

  /**
   * Only a dark scheme reports dark; light and mixed both report light.
   */
  #[DataProvider('modeProvider')]
  public function testPolarity(SchemeMode $mode, string $expected): void {
    $css = (new SchemePaletteRootCss(self::PALETTE, $mode))->render();
    self::assertStringContainsString('--apex-scheme-dark: ' . $expected . ';', $css);
  }

  /**
   * Scheme modes and the polarity each must print.
   *
   * @return array<string, array{\Drupal\apex_schemes\SchemeMode, string}>
   *   Test cases.
   */
  public static function modeProvider(): array {
    return [
      'dark' => [SchemeMode::Dark, '1'],
      'light' => [SchemeMode::Light, '0'],
      'mixed' => [SchemeMode::Mixed, '0'],
    ];
  }

  /**
   * A missing, bare or hostile value falls back to the neutral color.
   */
  public function testInvalidColorsFallBackToNeutral(): void {
    $palette = [
      'primary' => 'red; } body { display: none',
      'secondary' => '1f7fa2',
      'accent' => 42,
    ] + self::PALETTE;
    unset($palette['ink_dark']);

    $css = (new SchemePaletteRootCss($palette, SchemeMode::Light))->render();

    self::assertStringContainsString('--apex-scheme-primary: ' . PaletteRole::NEUTRAL_FALLBACK['primary'] . ';', $css);
    self::assertStringContainsString('--apex-scheme-secondary: ' . PaletteRole::NEUTRAL_FALLBACK['secondary'] . ';', $css);
    self::assertStringContainsString('--apex-scheme-accent: ' . PaletteRole::NEUTRAL_FALLBACK['accent'] . ';', $css);
    self::assertStringContainsString('--apex-scheme-ink-dark: ' . PaletteRole::NEUTRAL_FALLBACK['ink_dark'] . ';', $css);
    self::assertStringNotContainsString('display: none', $css);
    // The valid one is kept.
    self::assertStringContainsString('--apex-scheme-ink-light: #ebf0e7;', $css);
  }

}
