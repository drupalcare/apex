<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_overlay_login\Plugin\Block\OverlayLoginBlock;
use Drupal\apex_preloader\Hook\ApexPreloaderHooks;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilder;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins which hex shapes each site accepts (Plan H, H10).
 *
 * Every site delegates hex validity to core `Color::validateHex()` (optional
 * '#', 3 or 6 digits, no alpha), but two rules sit on top of it and they
 * differ on purpose:
 * - CORE rule (3 or 6 digits, hashed or not): Oklch converter, form builder
 *   hexToHsl, ColorUtility, preloader hexToRgba, SchemeStyleRulesValidator.
 * - STRICT six-digit rule (shorthand rejected): the overlay login backdrop
 *   (its schema comment documents that 3-digit degrades to the fallback) and
 *   the preloader `sanitizeHex()` stored-form gate (`#RRGGBB` or `RRGGBB`).
 *
 * The table records today's behavior, including the trailing-newline rows:
 * core's regex has no `D` modifier, so "#fff\n" and "aabbcc\n" pass
 * `validateHex()`, and `hexToRgb("fff\n")` would skip the shorthand expansion
 * and return a wrong color. The core-rule sites therefore trim() the input at
 * the boundary, so a newline-terminated value means the same color as the
 * trimmed one (::testTrailingNewlineMeansTheTrimmedColor). The strict sites
 * reject it through their length check. A change to any cell is a behavior
 * change and must be deliberate.
 *
 * Accepted means the site produced a parsed color rather than its own
 * fallback: black (Oklch), NULL (hexToHsl), '#666666' (ColorUtility), white
 * rgba (preloader), the black 0.5 rgba (overlay), the default (sanitizeHex),
 * FALSE (isHex).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
class HexRuleTableTest extends TestCase {

  /**
   * Input, then the accept flag for each site in SITES order.
   *
   * The shorthand newline row uses #abc, not #fff: white is also the
   * preloader's fallback, so it could not tell accepted from rejected.
   *
   * Columns: oklch, hsl, color_utility, preloader_rgba, scheme_isHex, overlay,
   * sanitize_hex.
   *
   * @return array<string, array{string, bool, bool, bool, bool, bool, bool, bool}>
   *   Provider rows.
   */
  public static function ruleTable(): array {
    return [
      '#abc' => ['#abc', TRUE, TRUE, TRUE, TRUE, TRUE, FALSE, FALSE],
      'abc' => ['abc', TRUE, TRUE, TRUE, TRUE, TRUE, FALSE, FALSE],
      '#aabbcc' => ['#aabbcc', TRUE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE],
      'aabbcc' => ['aabbcc', TRUE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE],
      '#aabbccdd' => ['#aabbccdd', FALSE, FALSE, FALSE, FALSE, FALSE, FALSE, FALSE],
      'transparent' => ['transparent', FALSE, FALSE, FALSE, FALSE, FALSE, FALSE, FALSE],
      'empty' => ['', FALSE, FALSE, FALSE, FALSE, FALSE, FALSE, FALSE],
      'short newline' => ["#abc\n", TRUE, TRUE, TRUE, TRUE, TRUE, FALSE, FALSE],
      'long newline' => ["aabbcc\n", TRUE, TRUE, TRUE, TRUE, TRUE, FALSE, FALSE],
    ];
  }

  /**
   * Builds an instance without running its (dependency-heavy) constructor.
   *
   * @param class-string $class
   *   The class.
   */
  private static function bare(string $class): object {
    return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
  }

  /**
   * Calls a private method.
   *
   * @param object $object
   *   The instance.
   * @param string $method
   *   The method name.
   * @param array<int, mixed> $args
   *   Arguments.
   */
  private static function call(object $object, string $method, array $args): mixed {
    return (new \ReflectionMethod($object, $method))->invokeArgs($object, $args);
  }

  /**
   * Each site accepts exactly the shapes its documented rule says.
   */
  #[DataProvider('ruleTable')]
  public function testRuleTable(string $input, bool ...$expected): void {
    [$oklch, $hsl, $utility, $preloader, $isHex, $overlay, $sanitize] = $expected;

    $converter = new OklchConverter();
    self::assertSame($oklch, $converter->hexToOklch($input) !== $converter->hexToOklch('#000000'), 'oklch');

    $builder = self::bare(ColorSchemeFormBuilder::class);
    self::assertSame($hsl, self::call($builder, 'hexToHsl', [$input]) !== NULL, 'form builder hexToHsl');

    self::assertSame($utility, (new ColorUtility())->normalizeHexColor($input) !== '#666666', 'ColorUtility');

    $hooks = self::bare(ApexPreloaderHooks::class);
    self::assertSame($preloader, self::call($hooks, 'hexToRgba', [$input, 0.5]) !== 'rgba(255,255,255,0.5)', 'preloader hexToRgba');

    $validator = self::bare(SchemeStyleRulesValidator::class);
    self::assertSame($isHex, self::call($validator, 'isHex', [$input]), 'SchemeStyleRulesValidator::isHex');

    $block = self::bare(OverlayLoginBlock::class);
    self::assertSame($overlay, self::call($block, 'hexToRgba', [$input, 50]) !== 'rgba(0, 0, 0, 0.5)', 'overlay');

    $service = self::bare(PreloaderDecisionService::class);
    self::assertSame($sanitize, self::call($service, 'sanitizeHex', [$input, '#123456']) !== '#123456', 'sanitizeHex');
  }

  /**
   * Input with a trailing newline yields the trimmed input's color.
   *
   * @return array<string, array{string, string}>
   *   Provider rows: dirty input, clean equivalent.
   */
  public static function newlineProvider(): array {
    return [
      'shorthand' => ["#fff\n", '#fff'],
      'full' => ["aabbcc\n", 'aabbcc'],
    ];
  }

  /**
   * Core-rule sites never turn "#fff\n" into a color other than white.
   */
  #[DataProvider('newlineProvider')]
  public function testTrailingNewlineMeansTheTrimmedColor(string $dirty, string $clean): void {
    $converter = new OklchConverter();
    self::assertSame($converter->hexToOklch($clean), $converter->hexToOklch($dirty), 'oklch');

    $builder = self::bare(ColorSchemeFormBuilder::class);
    self::assertSame(
      self::call($builder, 'hexToHsl', [$clean]),
      self::call($builder, 'hexToHsl', [$dirty]),
      'form builder hexToHsl',
    );

    $utility = new ColorUtility();
    self::assertSame($utility->normalizeHexColor($clean), $utility->normalizeHexColor($dirty), 'normalize');
    self::assertSame($utility->getRelativeLuminance($clean), $utility->getRelativeLuminance($dirty), 'luminance');

    $hooks = self::bare(ApexPreloaderHooks::class);
    self::assertSame(
      self::call($hooks, 'hexToRgba', [$clean, 0.5]),
      self::call($hooks, 'hexToRgba', [$dirty, 0.5]),
      'preloader hexToRgba',
    );
  }

}
