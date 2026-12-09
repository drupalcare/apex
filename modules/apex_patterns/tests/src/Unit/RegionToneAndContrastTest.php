<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_patterns\Service\Library\ContrastPairsBuilder;
use Drupal\apex_patterns\Service\Library\RegionBandResolver;
use Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColors;
use Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColorsResolverInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Light/dark classification and the contrast rows, with and without colours.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionBandResolver::class)]
#[CoversClass(ContrastPairsBuilder::class)]
#[Group('apex_patterns')]
final class RegionToneAndContrastTest extends UnitTestCase {

  /**
   * A resolver stub answering the given colours.
   *
   * @param array<string, array<string, string>>|null $colors
   *   Region => field => value, or NULL.
   */
  private function active(?array $colors): ActiveSchemeColorsResolverInterface {
    $resolver = $this->createStub(ActiveSchemeColorsResolverInterface::class);
    $resolver->method('resolve')->willReturn(new ActiveSchemeColors('test', $colors, new CacheableMetadata()));
    return $resolver;
  }

  /**
   * The tone of the content region.
   *
   * @param array<string, array<string, string>>|null $colors
   *   Region => field => value, or NULL.
   * @param bool $withUtility
   *   FALSE simulates apex_color being absent.
   */
  private function tone(?array $colors, bool $withUtility = TRUE): ?string {
    $bands = new RegionBandResolver($this->createStub(RegionsProviderInterface::class), $this->active($colors), $withUtility ? new ColorUtility() : NULL);
    return $bands->tone('content');
  }

  /**
   * White is light, black is dark, and the answer needs real colours.
   */
  public function testToneClassification(): void {
    self::assertSame('light', $this->tone(['content' => ['background' => '#ffffff']]));
    self::assertSame('dark', $this->tone(['content' => ['background' => '#000000']]));
    self::assertSame('dark', $this->tone(['content' => ['background' => '#1a2b3c']]));
    self::assertSame('light', $this->tone(['content' => ['background' => '#eeeeee']]));
    // Never a guess: no colours, a transparent ground, a missing field.
    self::assertNull($this->tone(NULL));
    self::assertNull($this->tone(['content' => ['background' => 'transparent']]));
    self::assertNull($this->tone(['content' => []]));
    self::assertNull($this->tone(['content' => ['background' => '#ffffff']], FALSE));
    // Without apex_schemes at all.
    $bands = new RegionBandResolver($this->createStub(RegionsProviderInterface::class));
    self::assertNull($bands->tone('content'));
  }

  /**
   * Rows carry the measured ratio and a pass/fail; missing services give none.
   */
  public function testContrastRows(): void {
    $generator = $this->createStub(SchemeColorGeneratorInterface::class);
    $generator->method('contrastPairs')->willReturn([
      ['text' => 'text', 'ground' => 'background', 'min_ratio' => 4.5],
      ['text' => 'link', 'ground' => 'background', 'min_ratio' => 4.5],
      ['text' => 'muted', 'ground' => 'background', 'min_ratio' => 4.5],
    ]);
    $colors = [
      'content' => [
        'text' => '#000000',
        'link' => '#bbbbbb',
        'background' => '#ffffff',
        'muted' => 'transparent',
      ],
    ];
    $builder = new ContrastPairsBuilder($generator, $this->active($colors), new ColorUtility());
    $result = $builder->pairs('content');
    self::assertTrue($result['measured']);
    // The transparent pair is skipped, not guessed.
    self::assertCount(2, $result['rows']);
    self::assertSame('21.00', $result['rows'][0]['ratio']);
    self::assertTrue($result['rows'][0]['pass']);
    self::assertFalse($result['rows'][1]['pass']);

    $bare = new ContrastPairsBuilder();
    self::assertFalse($bare->pairs('content')['measured']);
    self::assertFalse($bare->isAvailable());
    $none = new ContrastPairsBuilder($generator, $this->active(NULL), new ColorUtility());
    self::assertFalse($none->pairs('content')['measured']);
  }

}
