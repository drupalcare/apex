<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Width;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the resolved site width value object.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ResolvedWidth::class)]
#[Group('apex')]
final class ResolvedWidthTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Building a CacheableMetadata with contexts routes through
    // Cache::mergeContexts(), which needs the container's context manager.
    $contextsManager = $this->createMock(CacheContextsManager::class);
    $contextsManager->method('assertValidTokens')->willReturn(TRUE);
    $contextsManager->method('optimizeTokens')
      ->willReturnArgument(0);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contextsManager);
    \Drupal::setContainer($container);
  }

  /**
   * The px conversion goes through the single owner of the root font size.
   */
  public function testRemConvertsThroughTheOwnedRootFontSize(): void {
    $width = new ResolvedWidth(87.5, ResolvedWidth::UNIT_REM);

    $this->assertSame(
      87.5 * FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      $width->toPx(),
    );
    // Stated as the concrete number too, so a change to the owner constant
    // shows up here as an explicit decision rather than a silent pass.
    $this->assertSame(1400.0, $width->toPx());
  }

  /**
   * A px width is already in px.
   */
  public function testPxNeedsNoConversion(): void {
    $this->assertSame(1400.0, (new ResolvedWidth(1400.0))->toPx());
  }

  /**
   * CSS lengths carry no thousands separator and no trailing zeros.
   */
  #[DataProvider('cssLengthProvider')]
  public function testCssLength(
    float $value,
    string $unit,
    string $expected,
  ): void {
    $this->assertSame($expected, (new ResolvedWidth($value, $unit))->toCssLength());
  }

  /**
   * Data for testCssLength().
   *
   * @return array<string, array{float, string, string}>
   *   Value, unit, and the expected CSS length.
   */
  public static function cssLengthProvider(): array {
    return [
      // number_format() would render this as "1,400px" by default.
      'four digits keep no separator' => [1400.0, 'px', '1400px'],
      'trailing zeros trimmed' => [87.5, 'rem', '87.5rem'],
      'fraction below one' => [0.5, 'rem', '0.5rem'],
      'zero means no cap, not 0px' => [0.0, 'px', 'none'],
    ];
  }

  /**
   * Zero is the "full fluid" case, and it is not an error.
   */
  public function testUncapped(): void {
    $width = new ResolvedWidth(0.0);

    $this->assertTrue($width->isUncapped());
    $this->assertSame(ResolvedWidth::UNCAPPED_CSS, $width->toCssLength());
    $this->assertSame(0.0, $width->toPx());
    $this->assertFalse((new ResolvedWidth(1400.0))->isUncapped());
  }

  /**
   * Raw stored values are normalized in exactly one place.
   */
  #[DataProvider('fromSettingProvider')]
  public function testFromSettingNormalizes(
    mixed $value,
    mixed $unit,
    float $expectedValue,
    string $expectedUnit,
  ): void {
    $width = ResolvedWidth::fromSetting($value, $unit);

    $this->assertSame($expectedValue, $width->value);
    $this->assertSame($expectedUnit, $width->unit);
  }

  /**
   * Data for testFromSettingNormalizes().
   *
   * @return array<string, array{mixed, mixed, float, string}>
   *   Stored value, stored unit, expected value, expected unit.
   */
  public static function fromSettingProvider(): array {
    return [
      'saved values pass through' => [1600, 'rem', 1600.0, 'rem'],
      'numeric string casts' => ['720.5', 'px', 720.5, 'px'],
      'missing value falls back' => [
        NULL,
        'px',
        ResolvedWidth::DEFAULT_VALUE,
        'px',
      ],
      'nonsense value falls back' => [
        'wide',
        'px',
        ResolvedWidth::DEFAULT_VALUE,
        'px',
      ],
      'negative clamps to uncapped' => [-5, 'px', 0.0, 'px'],
      'missing unit falls back' => [
        800,
        NULL,
        800.0,
        ResolvedWidth::DEFAULT_UNIT,
      ],
      // The form never offers these, and CSS emitted from them would be a
      // different fact entirely; they are not silently trusted.
      'unsupported unit falls back' => [
        800,
        'vw',
        800.0,
        ResolvedWidth::DEFAULT_UNIT,
      ],
    ];
  }

  /**
   * The constructor is strict — the provider is the trust boundary, not this.
   */
  #[DataProvider('invalidConstructorProvider')]
  public function testConstructorRejectsInvalidInput(
    float $value,
    string $unit,
    string $source,
  ): void {
    $this->expectException(\InvalidArgumentException::class);
    new ResolvedWidth($value, $unit, $source);
  }

  /**
   * Data for testConstructorRejectsInvalidInput().
   *
   * @return array<string, array{float, string, string}>
   *   Value, unit, and source.
   */
  public static function invalidConstructorProvider(): array {
    return [
      'negative width' => [-1.0, 'px', ResolvedWidth::SOURCE_GLOBAL],
      'unknown unit' => [800.0, 'vw', ResolvedWidth::SOURCE_GLOBAL],
      'unknown source' => [800.0, 'px', 'bundle'],
    ];
  }

  /**
   * Cacheability rides along so consumers never re-derive the tags.
   */
  public function testCarriesCacheability(): void {
    $cacheability = new CacheableMetadata();
    $cacheability->addCacheTags(['config:apex_theme.settings']);
    $cacheability->addCacheContexts(['route']);

    $width = new ResolvedWidth(
      1400.0,
      ResolvedWidth::UNIT_PX,
      ResolvedWidth::SOURCE_NODE,
      $cacheability,
    );

    $this->assertSame(['config:apex_theme.settings'], $width->getCacheTags());
    $this->assertSame(['route'], $width->getCacheContexts());
    $this->assertSame([], (new ResolvedWidth(1400.0))->getCacheTags());
  }

  /**
   * Equals() compares the width, not the cacheability around it.
   */
  public function testEqualsIgnoresCacheability(): void {
    $cacheability = new CacheableMetadata();
    $cacheability->addCacheTags(['node:7']);

    $global = new ResolvedWidth(1400.0);
    $decorated = new ResolvedWidth(
      1400.0,
      ResolvedWidth::UNIT_PX,
      ResolvedWidth::SOURCE_GLOBAL,
      $cacheability,
    );

    $this->assertTrue($global->equals($decorated));
    $this->assertFalse($global->equals(new ResolvedWidth(1400.0, 'rem')));
    $this->assertFalse($global->equals(new ResolvedWidth(1200.0)));
    $this->assertFalse($global->equals(
      new ResolvedWidth(1400.0, 'px', ResolvedWidth::SOURCE_NODE),
    ));
  }

}
