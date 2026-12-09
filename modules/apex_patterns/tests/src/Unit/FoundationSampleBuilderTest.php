<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_patterns\Service\Library\FoundationSampleBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * The foundation builder derives names from their owners and refuses bad ones.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FoundationSampleBuilder::class)]
#[Group('apex_patterns')]
final class FoundationSampleBuilderTest extends UnitTestCase {

  /**
   * The colour role map from the real regions file.
   *
   * @return array<string, string>
   *   Attribute key to custom property name.
   */
  private function attributes(): array {
    $yaml = Yaml::parseFile(dirname(__DIR__, 5) . '/config/install/apex.regions.yml');
    return $yaml['color_attributes'];
  }

  /**
   * The builder over the real colour attributes.
   */
  private function builder(?array $attributes = NULL): FoundationSampleBuilder {
    $regions = $this->createStub(RegionsProviderInterface::class);
    $regions->method('getColorAttributes')->willReturn($attributes ?? $this->attributes());
    $builder = new FoundationSampleBuilder($regions);
    $builder->setStringTranslation($this->getStringTranslationStub());
    return $builder;
  }

  /**
   * Derived families keep every step their owner has.
   */
  public function testDerivedFamiliesKeepEveryStep(): void {
    $builder = $this->builder();
    $type = $builder->tokenNames(['source' => 'scale', 'scale' => 'type']);
    self::assertCount(8, $type);
    self::assertContains('--apex-text-4xl', $type);
    $leading = $builder->tokenNames(['source' => 'scale', 'scale' => 'leading']);
    self::assertCount(8, $leading);
    $space = $builder->tokenNames(['source' => 'scale', 'scale' => 'space']);
    self::assertCount(9 + 8 + 4, $space);
    self::assertContains('--apex-space-m-xl', $space);
    $roles = $builder->tokenNames(['source' => 'regions']);
    self::assertCount(18, $roles);
    self::assertContains('--r-text', $roles);
    // A derived family that dropped a step would shorten these lists, and
    // the counts above would go red.
    $palette = $builder->tokenNames(['source' => 'palette']);
    self::assertSame(
      [
        '--apex-scheme-primary',
        '--apex-scheme-secondary',
        '--apex-scheme-accent',
        '--apex-scheme-ink-light',
        '--apex-scheme-ink-dark',
      ],
      $palette
    );
  }

  /**
   * Every text-on-ground pair names keys that still exist in the regions file.
   */
  public function testEveryColourPairResolves(): void {
    $build = $this->builder()->build([
      'id' => 'pbp.foundation.colour-roles',
      'kind' => 'colour',
      'source' => 'regions',
    ]);
    self::assertCount(count(FoundationSampleBuilder::COLOUR_PAIRS), $build['#pairs']);
    self::assertCount(18, $build['#tokens']);
  }

  /**
   * A name that is not a custom property never reaches markup.
   */
  public function testBadNameIsRefused(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->builder()->build([
      'id' => 'x',
      'kind' => 'radius',
      'source' => 'css',
      'tokens' => ['--apex-radius-md"><script>'],
    ]);
  }

  /**
   * Layers become a table with a header, and every other kind rows.
   */
  public function testLayersAreTableAndFocusRowsCarryPart(): void {
    $layers = $this->builder()->build([
      'id' => 'z',
      'kind' => 'z',
      'source' => 'css',
      'tokens' => ['--apex-z-base', '--apex-z-modal'],
    ]);
    self::assertSame('table', $layers['#table']['#type']);
    self::assertCount(2, $layers['#table']['#rows']);
    self::assertCount(2, $layers['#table']['#header']);
    $focus = $this->builder()->build([
      'id' => 'f',
      'kind' => 'focus',
      'source' => 'css',
      'tokens' => ['--apex-focus-ring-width'],
    ]);
    self::assertSame('width', $focus['#tokens'][0]['part']);
    self::assertSame(
      ' style="--apex-patterns-token: var(--apex-focus-ring-width)"',
      (string) $focus['#tokens'][0]['attributes']
    );
  }

}
