<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Plugin\Block;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Form\Color\ColorFieldBuilder;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_menu\Plugin\Block\ApexMenuBlock;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests that block style values are sanitized before reaching inline CSS.
 *
 * The block concatenates the three menu style colors and the three px/rem
 * style dimensions into an inline `--apex-menu-*` custom-property string. The
 * colors are stored raw (client-side pattern validation only) and the
 * dimensions can arrive by config import, so both are untrusted at build time.
 * These tests prove an injection payload is dropped while legitimate values
 * are still emitted, and that a stored length is clamped to the same bounds
 * the settings form renders (ApexMenuDefaults).
 *
 * @group apex_menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexMenuBlock::class)]
#[Group('apex_menu')]
final class ApexMenuBlockTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // build() attaches cache metadata; the cache-context assertion needs a
    // container with the cache_contexts_manager service.
    $cacheContextsManager = $this->createMock(CacheContextsManager::class);
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);
  }

  /**
   * Builds a block instance with the given style configuration.
   *
   * @param array<string, mixed> $style
   *   Overrides for the menu style config keys (colors and/or dimensions).
   *
   * @return \Drupal\apex_menu\Plugin\Block\ApexMenuBlock
   *   The configured block, wired to the real color and dimension guards.
   */
  private function buildBlock(array $style): ApexMenuBlock {
    $tree = $this->createMock(MenuLinkTreeInterface::class);
    $tree->method('load')->willReturn([]);
    $tree->method('transform')->willReturn([]);
    $tree->method('maxDepth')->willReturn(9);
    $tree->method('getCurrentRouteMenuTreeParameters')
      ->willReturn(new MenuTreeParameters());
    // A non-empty #items set clears the early return in build().
    $tree->method('build')->willReturn(['#items' => ['a' => []]]);

    $activeTrail = $this->createMock(MenuActiveTrailInterface::class);
    $activeTrail->method('getActiveTrailIds')->willReturn([]);

    $typeManager = $this->createMock(MenuTypeManagerInterface::class);
    $typeManager->method('getLibraryName')
      ->willReturn('apex_menu/standard-click');
    // build() clamps both enumerated values before anything derives from
    // them, so the double has to answer for the clamps or every call returns
    // NULL and the library name is composed from an empty type.
    $typeManager->method('normalizeType')
      ->willReturnCallback(static fn (string $t): string => $t ?: 'standard');
    $typeManager->method('normalizeBreakpoint')
      ->willReturnCallback(static fn (string $b): string => $b ?: '992');

    $dimensionSanitizer = new CssDimensionSanitizer(new NullLogger());

    // The real color builder over a pass-through resolver: a mocked
    // applyStringBound() would return [] and erase the color fields.
    $bounds = $this->createMock(SchemaBoundResolverInterface::class);
    $bounds->method('applyStringBound')->willReturnArgument(0);
    return new ApexMenuBlock(
      $style,
      'apex_menu_block:main',
      ['provider' => 'apex_menu', 'admin_label' => ''],
      $tree,
      $activeTrail,
      $typeManager,
      $this->createMock(SvgSanitizerInterface::class),
      new CssColorSanitizer(),
      $dimensionSanitizer,
      new DimensionFieldBuilder(
        $this->createMock(TranslationInterface::class),
        $dimensionSanitizer,
      ),
      new ColorFieldBuilder($bounds),
    );
  }

  /**
   * A `#`-prefixed, `;`-bearing color never reaches the inline style.
   */
  public function testHashPrefixedInjectionIsDropped(): void {
    $block = $this->buildBlock([
      'menu__style_text_color' => '#ff0000; } body { display: none }',
      'menu__style_bg_color' => '#00ff00',
      'menu__style_hover_color' => '#0000ff; background: url(evil)',
    ]);

    $build = $block->build();
    $style = $build['#menu_style'];

    // The one valid color survives.
    self::assertStringContainsString('--r-menu-background: #00ff00', $style);
    // Both injection payloads are dropped, custom property and all.
    self::assertStringNotContainsString('--r-menu-text', $style);
    self::assertStringNotContainsString('--r-menu-background-hover', $style);
    self::assertStringNotContainsString('body', $style);
    self::assertStringNotContainsString('url(', $style);
  }

  /**
   * All four valid hex colors are emitted as REGION custom properties.
   *
   * The names matter as much as the values: these are the variables the menu
   * stylesheets already read by default, so an override lands on the same
   * variable rather than a private copy that only some rules consult.
   */
  public function testValidColorsAreEmitted(): void {
    $block = $this->buildBlock([
      'menu__style_text_color' => '#111111',
      'menu__style_bg_color' => '#222222',
      'menu__style_hover_color' => '#333333',
      'menu__style_hover_text_color' => '#444444',
    ]);

    $style = $block->build()['#menu_style'];

    self::assertStringContainsString('--r-menu-text: #111111', $style);
    self::assertStringContainsString('--r-menu-background: #222222', $style);
    self::assertStringContainsString('--r-menu-background-hover: #333333', $style);
    self::assertStringContainsString('--r-menu-text-hover: #444444', $style);
    // No private copy of any of them is emitted alongside.
    self::assertStringNotContainsString('--apex-menu-color', $style);
    self::assertStringNotContainsString('--apex-menu-bg', $style);
  }

  /**
   * In-range dimensions reach the inline style in both units.
   */
  public function testValidDimensionsAreEmitted(): void {
    $style = $this->buildBlock([
      'menu__style_font_size' => 18,
      'menu__style_font_size_unit' => 'px',
      'menu__style_padding_block' => 1.5,
      'menu__style_padding_block_unit' => 'rem',
    ])->build()['#menu_style'];

    self::assertStringContainsString('--apex-menu-font-size: 18px', $style);
    self::assertStringContainsString('--apex-menu-padding-block: 1.5rem', $style);
    // The untouched third dimension defaults to 0 and is omitted entirely.
    self::assertStringNotContainsString('--apex-menu-padding-block-nested', $style);
  }

  /**
   * A stored value beyond the px ceiling is clamped, not emitted raw.
   */
  public function testOutOfRangeDimensionIsClamped(): void {
    $style = $this->buildBlock([
      'menu__style_font_size' => 500,
      'menu__style_font_size_unit' => 'px',
    ])->build()['#menu_style'];

    self::assertStringContainsString('--apex-menu-font-size: 100px', $style);
    self::assertStringNotContainsString('500', $style);
  }

  /**
   * A rem value is measured against the rem ceiling, not the px one.
   *
   * 50rem is 800px — it sails through a unit-blind check against the px cap of
   * 100 and has to be clamped to 6.25rem instead.
   */
  public function testRemValueIsClampedAgainstRemCeiling(): void {
    $style = $this->buildBlock([
      'menu__style_padding_block' => 50,
      'menu__style_padding_block_unit' => 'rem',
    ])->build()['#menu_style'];

    self::assertStringContainsString('--apex-menu-padding-block: 6.25rem', $style);
  }

  /**
   * A disallowed unit or an injection payload drops the declaration.
   */
  public function testUnsafeDimensionIsDropped(): void {
    $style = $this->buildBlock([
      // Vw is not offered by the form and the menu CSS does not expect it.
      'menu__style_font_size' => 20,
      'menu__style_font_size_unit' => 'vw',
      'menu__style_padding_block' => '10px; } body { display: none }',
      'menu__style_padding_block_unit' => 'px',
    ])->build()['#menu_style'];

    self::assertStringNotContainsString('--apex-menu-font-size', $style);
    self::assertStringNotContainsString('--apex-menu-padding-block', $style);
    self::assertStringNotContainsString('body', $style);
  }

}
