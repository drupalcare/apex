<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorGenerator;
use Drupal\apex_color\Service\Color\ColorGeneratorInterface;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that each harmony produces the geometry its label promises.
 *
 * Uses the real ColorUtility: stubbing the HSL conversions would test the
 * stub. The output is always a well-formed list of hex strings, so only these
 * assertions catch: 'tetradic' being the square harmony instead of a
 * rectangle; 'monochromatic' clamping off the end of the lightness scale into
 * duplicate colors; and random padding that makes the same seed produce a
 * different palette each time.
 */
#[Group('apex_color')]
#[CoversClass(ColorGenerator::class)]
final class ColorGeneratorPaletteTest extends UnitTestCase {

  /**
   * A mid-lightness, clearly-hued seed. Hue 204, lightness 53.
   */
  private const BASE = '#3498db';

  /**
   * Each harmony's expected hue offsets from the base, in degrees.
   *
   * @return array<string, array{string, list<int>}>
   *   Test cases.
   */
  public static function harmonyProvider(): array {
    return [
      'complementary' => ['complementary', [0, 180]],
      'analogous' => ['analogous', [0, 30, 330]],
      'triadic' => ['triadic', [0, 120, 240]],
      'split complementary' => ['split_complementary', [0, 150, 210]],
      // A rectangle (two complementary pairs at unequal spacing), not the
      // 0/90/180/270 square harmony.
      'tetradic is a rectangle' => ['tetradic', [0, 60, 180, 240]],
      'monochromatic' => ['monochromatic', [0]],
    ];
  }

  /**
   * Every color sits on one of the harmony's hue spokes.
   *
   * @param string $harmony
   *   The harmony key.
   * @param list<int> $expectedOffsets
   *   Hue offsets from the base, in degrees.
   */
  #[DataProvider('harmonyProvider')]
  public function testHarmonyUsesOnlyItsOwnHues(
    string $harmony,
    array $expectedOffsets,
  ): void {
    $utility = new ColorUtility();
    $baseHue = $utility->hexToHsl(self::BASE)['h'];

    $found = [];
    foreach ($this->generator()->generatePalette(self::BASE, $harmony, 8) as $hex) {
      $offset = ($utility->hexToHsl($hex)['h'] - $baseHue + 360) % 360;
      // Integer HSL round-tripping can land a degree either side.
      foreach ($expectedOffsets as $expected) {
        if (min(abs($offset - $expected), 360 - abs($offset - $expected)) <= 2) {
          $found[$expected] = TRUE;
          continue 2;
        }
      }
      self::fail(sprintf(
        '%s produced hue offset %d, which is not one of %s.',
        $harmony,
        $offset,
        implode('/', $expectedOffsets),
      ));
    }

    self::assertSame(
      count($expectedOffsets),
      count($found),
      sprintf('%s did not use every hue it defines.', $harmony),
    );
  }

  /**
   * No harmony repeats a color, at any size the callers ask for.
   *
   * GenerateScheme() asks for 8.
   *
   * @param string $harmony
   *   The harmony key.
   * @param list<int> $expectedOffsets
   *   Unused here; the provider is shared.
   */
  #[DataProvider('harmonyProvider')]
  public function testEveryRequestedColorIsDistinct(
    string $harmony,
    array $expectedOffsets,
  ): void {
    unset($expectedOffsets);

    foreach ([1, 3, 5, 8, 12] as $count) {
      $palette = $this->generator()->generatePalette(
        self::BASE,
        $harmony,
        $count,
      );

      self::assertCount($count, $palette, $harmony . ' returned the wrong size.');
      self::assertCount(
        $count,
        array_unique($palette),
        sprintf('%s repeated a color at count %d.', $harmony, $count),
      );
    }
  }

  /**
   * The seed the caller passed in is the palette's first entry, verbatim.
   */
  #[DataProvider('harmonyProvider')]
  public function testBaseColorLeadsThePalette(
    string $harmony,
    array $expectedOffsets,
  ): void {
    unset($expectedOffsets);

    $palette = $this->generator()->generatePalette(self::BASE, $harmony, 8);

    self::assertSame(self::BASE, $palette[0]);
  }

  /**
   * The same seed and harmony always produce the same palette.
   *
   * The scheme engine caches and regenerates; a palette that reshuffled
   * would mean a site builder could never reproduce a scheme they liked.
   */
  #[DataProvider('harmonyProvider')]
  public function testGenerationIsDeterministic(
    string $harmony,
    array $expectedOffsets,
  ): void {
    unset($expectedOffsets);

    $first = $this->generator()->generatePalette(self::BASE, $harmony, 8);

    for ($i = 0; $i < 3; $i++) {
      self::assertSame(
        $first,
        $this->generator()->generatePalette(self::BASE, $harmony, 8),
        $harmony . ' is not deterministic.',
      );
    }
  }

  /**
   * Every option the UI offers is a harmony this class implements.
   *
   * A label with no geometry behind it falls through to monochromatic, so
   * the option would silently do something other than what it says.
   */
  public function testEveryOfferedHarmonyIsImplemented(): void {
    $utility = new ColorUtility();
    $baseHue = $utility->hexToHsl(self::BASE)['h'];

    foreach (array_keys(ColorGeneratorInterface::HARMONY_TYPES) as $harmony) {
      $hues = [];
      foreach ($this->generator()->generatePalette(self::BASE, $harmony, 8) as $hex) {
        $hues[] = ($utility->hexToHsl($hex)['h'] - $baseHue + 360) % 360;
      }
      $distinctHues = count(array_unique($hues));

      if ($harmony === 'monochromatic') {
        self::assertSame(1, $distinctHues, 'Monochromatic must use one hue.');
        continue;
      }

      self::assertGreaterThan(
        1,
        $distinctHues,
        sprintf(
          '%s produced a single hue, so it fell through to monochromatic.',
          $harmony,
        ),
      );
    }
  }

  /**
   * Builds the generator with its one stubbed collaborator.
   *
   * @return \Drupal\apex_color\Service\Color\ColorGenerator
   *   The service under test.
   */
  private function generator(): ColorGenerator {
    $regions = $this->createMock(RegionsProviderInterface::class);
    $regions->method('getAllRegions')->willReturn(['apex_page']);

    return new ColorGenerator(new ColorUtility(), $regions);
  }

}
