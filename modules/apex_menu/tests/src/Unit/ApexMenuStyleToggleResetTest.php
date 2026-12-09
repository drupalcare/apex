<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex\Service\Form\Color\ColorFieldBuilder;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\apex_menu\Plugin\Block\ApexMenuBlock;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests that unchecking a feature toggle deletes the values it gated.
 *
 * The Menu Style tab has two opt-in features — custom dimensions and custom
 * colors — each a checkbox that reveals its fields. "#states" is client-side
 * only: the hidden inputs still post, so a submit handler that merely skips
 * writing leaves the old values stored and inert, and they reappear the moment
 * the box is re-checked. Both toggles therefore RESET on uncheck, and the
 * checkbox itself is derived from the stored values rather than stored
 * separately, so a stored value and an unchecked box cannot coexist.
 *
 * @group apex_menu
 *
 * @see docs/requirements/drupal.md "Feature toggles must reset what they gate"
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class ApexMenuStyleToggleResetTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $container = new ContainerBuilder();
    $container->set(
      'string_translation',
      $this->createMock(TranslationInterface::class),
    );
    // build() attaches cache metadata, which validates its contexts.
    $cacheContextsManager = $this->createMock(CacheContextsManager::class);
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);
  }

  /**
   * Unchecking custom dimensions clears the stored values and units.
   */
  public function testUncheckingDimensionsResetsStoredValues(): void {
    $block = $this->buildBlock([
      'menu__style_font_size' => 18.0,
      'menu__style_font_size_unit' => 'rem',
      'menu__style_padding_block' => 12.0,
      'menu__style_padding_block_nested' => 6.0,
    ]);

    $block->blockSubmit([], $this->formState([
      'custom_dimensions_on' => FALSE,
      // The hidden inputs still post their old values — they must be ignored.
      'menu__style_font_size' => 18,
      'menu__style_padding_block' => 12,
      'menu__style_padding_block_nested' => 6,
    ]));

    $config = $block->getConfiguration();
    foreach (['font_size', 'padding_block', 'padding_block_nested'] as $key) {
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_VALUE,
        $config['menu__style_' . $key],
        $key,
      );
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_UNIT,
        $config['menu__style_' . $key . '_unit'],
        $key,
      );
    }

    // A reset value emits no custom property at all.
    self::assertStringNotContainsString(
      '--apex-menu-font-size',
      $block->build()['#menu_style'],
    );
  }

  /**
   * Checking custom dimensions stores what was entered.
   */
  public function testCheckedDimensionsAreStored(): void {
    $block = $this->buildBlock([]);

    $block->blockSubmit([], $this->formState([
      'custom_dimensions_on' => TRUE,
      'menu__style_font_size' => 18,
      'menu__style_font_size_unit' => 'px',
      'menu__style_padding_block' => 12,
      'menu__style_padding_block_nested' => 0,
    ]));

    $config = $block->getConfiguration();
    self::assertSame(18.0, $config['menu__style_font_size']);
    self::assertSame(12.0, $config['menu__style_padding_block']);
    self::assertStringContainsString(
      '--apex-menu-font-size: 18px',
      $block->build()['#menu_style'],
    );
  }

  /**
   * Unchecking custom colors clears the stored colors.
   */
  public function testUncheckingColorsResetsStoredValues(): void {
    $block = $this->buildBlock([
      'menu__style_text_color' => '#111111',
      'menu__style_bg_color' => '#222222',
      'menu__style_hover_color' => '#333333',
    ]);

    $block->blockSubmit([], $this->formState([
      'custom_colors_on' => FALSE,
      'menu__style_text_color' => '#111111',
    ]));

    $config = $block->getConfiguration();
    self::assertSame('', $config['menu__style_text_color']);
    self::assertSame('', $config['menu__style_bg_color']);
    self::assertSame('', $config['menu__style_hover_color']);
    self::assertSame('', $block->build()['#menu_style']);
  }

  /**
   * A form state that answers the paths blockSubmit() reads.
   *
   * @param array<string, mixed> $values
   *   Submitted values keyed by their leaf form key.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The stubbed form state.
   */
  private function formState(array $values): FormStateInterface {
    // A real submit posts the whole form, and blockSubmit() writes every
    // setting; supply the few the render path then reads back.
    $values += [
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'click',
      'menu__breakpoint' => '992',
    ];
    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getValue')->willReturnCallback(
      static function (array|string $key) use ($values): mixed {
        $leaf = is_array($key) ? end($key) : $key;

        return $values[$leaf] ?? NULL;
      },
    );

    return $formState;
  }

  /**
   * Builds a block instance with the given style configuration.
   *
   * @param array<string, mixed> $style
   *   Overrides for the menu style config keys.
   *
   * @return \Drupal\apex_menu\Plugin\Block\ApexMenuBlock
   *   The configured block, wired to the real guards.
   */
  private function buildBlock(array $style): ApexMenuBlock {
    $tree = $this->createMock(MenuLinkTreeInterface::class);
    $tree->method('load')->willReturn([]);
    $tree->method('transform')->willReturn([]);
    $tree->method('maxDepth')->willReturn(9);
    $tree->method('getCurrentRouteMenuTreeParameters')
      ->willReturn(new MenuTreeParameters());
    $tree->method('build')->willReturn(['#items' => ['a' => []]]);

    $activeTrail = $this->createMock(MenuActiveTrailInterface::class);
    $activeTrail->method('getActiveTrailIds')->willReturn([]);

    $typeManager = $this->createMock(MenuTypeManagerInterface::class);
    $typeManager->method('getLibraryName')->willReturn('apex_menu/standard-click');
    $typeManager->method('normalizeType')
      ->willReturnCallback(static fn (string $t): string => $t ?: 'standard');
    $typeManager->method('normalizeBreakpoint')
      ->willReturnCallback(static fn (string $b): string => $b ?: '992');

    $sanitizer = new CssDimensionSanitizer(new NullLogger());
    $translation = $this->createMock(TranslationInterface::class);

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
      $sanitizer,
      new DimensionFieldBuilder($translation, $sanitizer),
      new ColorFieldBuilder($bounds),
    );
  }

}
