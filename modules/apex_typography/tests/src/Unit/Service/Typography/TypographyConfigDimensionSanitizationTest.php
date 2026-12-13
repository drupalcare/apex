<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit\Service\Typography;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\apex_typography\Service\Typography\TypographyConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Proves the font-size sink allowlists its unit and clamps its number.
 *
 * The base font-size value+unit originates in untrusted theme-settings config.
 * TypographyConfig routes the pair through the canonical CssDimensionSanitizer
 * before emitting a "<number><unit>" string that becomes an inline custom
 * property. A hostile unit must never reach the stylesheet; a valid px/rem
 * pair passes through in canonical form.
 *
 * @group apex_typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TypographyConfig::class)]
#[Group('apex_typography')]
final class TypographyConfigDimensionSanitizationTest extends TestCase {

  /**
   * The theme whose settings the service is asked for.
   */
  private const THEME = 'apex_corporate';

  /**
   * Builds the service with a stubbed base font size value and unit.
   *
   * @param mixed $value
   *   The raw base-size value stored in config.
   * @param mixed $unit
   *   The raw (untrusted) base-size unit stored in config.
   * @param array<string, mixed> $extra
   *   Further raw theme settings, keyed by setting name.
   *
   * @return \Drupal\apex_typography\Service\Typography\TypographyConfig
   *   The service under test.
   */
  private function buildService(
    mixed $value,
    mixed $unit,
    array $extra = [],
  ): TypographyConfig {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $name, ?string $theme = NULL): mixed => $theme !== self::THEME
        ? NULL
        : match ($name) {
          'typography__base_size_value' => $value,
          'typography__base_size_unit' => $unit,
          default => $extra[$name] ?? NULL,
        },
    );

    return new TypographyConfig(
      $provider,
      new CssDimensionSanitizer(new NullLogger()),
    );
  }

  /**
   * A hostile unit is rejected and never reaches the emitted value.
   *
   * @param string $unit
   *   The injection payload stored as the font-size unit.
   * @param string $needle
   *   A fragment that must never appear in the output.
   */
  #[DataProvider('hostileUnitProvider')]
  public function testHostileUnitIsRejected(string $unit, string $needle): void {
    $result = $this->buildService(20, $unit)->getGlobalFontSizeWithUnit(self::THEME);

    self::assertStringNotContainsString(
      $needle,
      $result,
      'The injection payload must never reach the emitted font size.',
    );
    // Falls back to the known-safe default rather than a broken value.
    self::assertSame('16px', $result);
  }

  /**
   * Provides hostile unit payloads that must be blocked.
   *
   * @return array<string, array{string, string}>
   *   Test cases: [payload unit, forbidden needle].
   */
  public static function hostileUnitProvider(): array {
    return [
      'rule breakout' => ['px;}html{display:none}', 'display:none'],
      'declaration injection' => ['px;position:fixed', 'position:fixed'],
      'url exfiltration' => ['px;background:url(javascript:alert(1))', 'url('],
      'disallowed unit' => ['vw', 'vw'],
    ];
  }

  /**
   * A number above the ceiling is clamped, not emitted verbatim.
   */
  public function testOversizeNumberIsClamped(): void {
    $result = $this->buildService(9999, 'px')->getGlobalFontSizeWithUnit(self::THEME);

    self::assertSame(
      ApexTypographyDefaults::PX_RANGES['base']['max'] . 'px',
      $result,
    );
  }

  /**
   * The ceiling is the one for the STORED unit, not a unit-blind number.
   *
   * A single pair of bounds cannot police both units: 6 is a sane rem size and
   * an absurd px one. Measured against the px ceiling, a rem value ten times
   * too large sails through — 32rem is 512px of body text.
   */
  public function testRemIsClampedAgainstTheRemCeiling(): void {
    $result = $this->buildService(32, 'rem')->getGlobalFontSizeWithUnit(self::THEME);

    $maxRem = ApexTypographyDefaults::PX_RANGES['base']['max']
      / ApexTypographyDefaults::BASE_FONT_SIZE;
    self::assertSame($maxRem . 'rem', $result);
  }

  /**
   * Body text and display text are clamped against different ceilings.
   *
   * A page title may legitimately be far larger than any body font size, so
   * one shared font-size ceiling would either cap titles too low or let the
   * base size run away.
   */
  public function testDisplayTextHasItsOwnCeiling(): void {
    $baseMax = ApexTypographyDefaults::PX_RANGES['base']['max'];
    $headingMax = ApexTypographyDefaults::PX_RANGES['heading']['max'];
    self::assertGreaterThan($baseMax, $headingMax);

    $service = $this->buildService(9999, 'px', [
      'typography__title_font_size_lg' => 9999,
      'typography__title_unit' => 'px',
    ]);

    self::assertSame($headingMax . 'px', $service->getPageTitleFontSizeLgWithUnit(self::THEME));
    self::assertSame($baseMax . 'px', $service->getGlobalFontSizeWithUnit(self::THEME));
  }

  /**
   * A valid px/rem value passes through in canonical form.
   *
   * @param mixed $value
   *   A safe numeric value.
   * @param string $unit
   *   A safe unit.
   * @param string $expected
   *   The canonical output.
   */
  #[DataProvider('validDimensionProvider')]
  public function testValidDimensionIsEmitted(
    mixed $value,
    string $unit,
    string $expected,
  ): void {
    $result = $this->buildService($value, $unit)->getGlobalFontSizeWithUnit(self::THEME);

    self::assertSame($expected, $result);
  }

  /**
   * Provides safe dimensions that must pass through.
   *
   * @return array<string, array{mixed, string, string}>
   *   Test cases: [value, unit, expected].
   */
  public static function validDimensionProvider(): array {
    return [
      'px integer' => [16, 'px', '16px'],
      'rem fractional' => [1.5, 'rem', '1.5rem'],
    ];
  }

}
