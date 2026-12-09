<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_schemes\Service\ColorScheme\SchemePaletteDeriver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests deriving picker swatches from a custom scheme's region colors.
 *
 * Uses the real ColorUtility rather than a mock: the whole service is a
 * decision made from HSL values, so a stubbed hexToHsl() would test the stub.
 * It has no constructor dependencies, so there is nothing to fake.
 */
#[Group('apex_schemes')]
#[CoversClass(SchemePaletteDeriver::class)]
final class SchemePaletteDeriverTest extends UnitTestCase {

  /**
   * The service under test.
   */
  private SchemePaletteDeriver $deriver;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->deriver = new SchemePaletteDeriver(new ColorUtility());
  }

  /**
   * Every role is always populated, so no swatch can render undefined.
   */
  public function testAlwaysReturnsAllFiveRoles(): void {
    foreach ([[], $this->complementaryRegions(), $this->grayscaleRegions()] as $regions) {
      $palette = $this->deriver->deriveFromRegions($regions);
      self::assertSame(
        ['primary', 'secondary', 'accent', 'ink_light', 'ink_dark'],
        array_keys($palette),
      );
      foreach ($palette as $role => $hex) {
        self::assertMatchesRegularExpression(
          '/^#[0-9a-f]{6}$/i',
          $hex,
          sprintf('Role %s is not a hex color.', $role),
        );
      }
    }
  }

  /**
   * The accent is the counterpoint hue, not another shade of the primary.
   *
   * A complementary scheme stores many shades of its base hue and few of its
   * complement, so the three most common colors would be three blues.
   */
  public function testAccentIsTheOppositeHueNotAnotherShade(): void {
    $palette = $this->deriver->deriveFromRegions($this->complementaryRegions());

    $utility = new ColorUtility();
    $primaryHue = $utility->hexToHsl($palette['primary'])['h'];
    $accentHue = $utility->hexToHsl($palette['accent'])['h'];

    $diff = abs($primaryHue - $accentHue) % 360;
    $distance = $diff > 180 ? 360 - $diff : $diff;

    self::assertGreaterThan(
      90,
      $distance,
      'The accent must be a genuine counterpoint to the primary.',
    );
  }

  /**
   * The neutral pair are the lightness extremes, not arbitrary colors.
   */
  public function testNeutralsAreTheLightestAndDarkest(): void {
    $palette = $this->deriver->deriveFromRegions($this->complementaryRegions());

    self::assertSame('#ffffff', $palette['ink_light']);
    self::assertSame('#1a1a1a', $palette['ink_dark']);
  }

  /**
   * A dark scheme still reports its light neutral as the lighter of the two.
   *
   * The roles are named for lightness, not for which one is the page
   * background, so polarity must not flip them.
   */
  public function testDarkSchemeKeepsTheNeutralRolesInOrder(): void {
    $palette = $this->deriver->deriveFromRegions([
      'apex_page' => [
        'background' => '#101418',
        'text' => '#e8edf2',
        'heading' => '#5ab0f0',
        'link' => '#5ab0f0',
      ],
    ]);

    $utility = new ColorUtility();
    self::assertGreaterThan(
      $utility->hexToHsl($palette['ink_dark'])['l'],
      $utility->hexToHsl($palette['ink_light'])['l'],
    );
  }

  /**
   * A grayscale scheme is gray on purpose and must not invent a hue.
   */
  public function testGrayscaleSchemeProducesNoInventedColor(): void {
    $palette = $this->deriver->deriveFromRegions($this->grayscaleRegions());

    self::assertSame($palette['primary'], $palette['ink_dark']);
    self::assertSame($palette['secondary'], $palette['ink_dark']);
    self::assertSame($palette['accent'], $palette['ink_dark']);
  }

  /**
   * Malformed stored config is skipped rather than fatal.
   *
   * Config entities may predate any schema version, so a non-array region or
   * non-hex value must be survivable.
   */
  public function testIgnoresMalformedRegionData(): void {
    $palette = $this->deriver->deriveFromRegions([
      'apex_page' => [
        'background' => '#ffffff',
        'text' => '#1a1a1a',
        'heading' => '#1d6ea5',
        'bad_short' => '#fff',
        'bad_word' => 'transparent',
        'bad_int' => 42,
        'bad_array' => ['#ff0000'],
      ],
      'broken_region' => 'not-an-array',
      'null_region' => NULL,
    ]);

    self::assertSame('#ffffff', $palette['ink_light']);
    self::assertSame('#1a1a1a', $palette['ink_dark']);
    self::assertSame('#1d6ea5', $palette['primary']);
  }

  /**
   * A scheme with no usable color at all still yields a full palette.
   */
  public function testEmptyRegionsFallBackWithoutError(): void {
    $palette = $this->deriver->deriveFromRegions([]);

    self::assertSame('#646464', $palette['primary']);
    self::assertSame('#fcfcfc', $palette['ink_light']);
    self::assertSame('#202020', $palette['ink_dark']);
  }

  /**
   * The same scheme always yields the same swatches.
   *
   * The picker and registry are cached, so a palette that reshuffled between
   * builds would depend on which request warmed the cache.
   */
  public function testDerivationIsDeterministic(): void {
    $regions = $this->complementaryRegions();
    $first = $this->deriver->deriveFromRegions($regions);

    for ($i = 0; $i < 5; $i++) {
      self::assertSame($first, $this->deriver->deriveFromRegions($regions));
    }
  }

  /**
   * Region colors modeled on a real JavaScript-harmony scheme.
   *
   * Taken from a complementary scheme generated from base #3498db: many
   * blues, a few oranges, white backgrounds and near-black text.
   *
   * @return array<string, array<string, string>>
   *   Region id => color key => hex.
   */
  private function complementaryRegions(): array {
    return [
      'apex_page' => [
        'background' => '#ffffff',
        'text' => '#1a1a1a',
        'heading' => '#1d6ea5',
        'link' => '#1c6fa6',
        'link_hover' => '#1d6ea5',
        'border' => '#d9d9d9',
      ],
      'nav_primary' => [
        'background' => '#ffffff',
        'text' => '#1a1a1a',
        'heading' => '#11405f',
        'link' => '#a9561e',
      ],
      'header' => [
        'background' => '#ffffff',
        'text' => '#1a1a1a',
        'heading' => '#a6531c',
        'link' => '#1f74ad',
      ],
      'content' => [
        'background' => '#ffffff',
        'text' => '#1a1a1a',
        'heading' => '#1c6fa6',
        'link' => '#a5531d',
      ],
    ];
  }

  /**
   * Region colors for a scheme that is deliberately without hue.
   *
   * @return array<string, array<string, string>>
   *   Region id => color key => hex.
   */
  private function grayscaleRegions(): array {
    return [
      'apex_page' => [
        'background' => '#ffffff',
        'text' => '#222222',
        'heading' => '#444444',
        'link' => '#666666',
        'border' => '#cccccc',
      ],
    ];
  }

}
