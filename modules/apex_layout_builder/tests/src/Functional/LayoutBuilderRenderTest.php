<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSchemaTrait;
use Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSectionTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: a grid that exists only once a section has been rendered.
 *
 * Everything visible happens in `ApexLayoutBase::build()`: the collapse rule
 * is a per-breakpoint `<style>` block injected into `html_head` from a nested
 * render array, the column ratios are an inline custom property, and padding,
 * gap and extra classes are element attributes. The Unit test proves the
 * returned array; this class proves it survives Layout Builder, the render
 * pipeline and the theme.
 *
 * - `isColumnarLayout()` reads the icon map, not the plugin ID, so stacked
 *   layouts are asserted negatively.
 * - A region with no component does not render, so the fixture places a
 *   block in every declared region.
 * - `apex_card_horizontal` borrows the 2-column breakpoint setting
 *   (`getColumnCount()` returns the widest row).
 * - The injected rule is scoped to `.apex-page`, so the module is inert
 *   outside an APEX theme.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout_builder')]
#[RunTestsInSeparateProcesses]
final class LayoutBuilderRenderTest extends ApexThemeBrowserTestBase {

  use LayoutBuilderSchemaTrait;
  use LayoutBuilderSectionTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout_builder', 'layout_builder', 'node'];

  /**
   * The cascade layer this module's dynamic CSS is injected into.
   */
  private const LAYER_OPEN = '@layer apex.layout{';

  /**
   * The style tag the injector labels with this module's data attribute.
   */
  private const STYLE_TAG = 'style[data-apex-layout-builder]';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->enableLayoutOverrides();
  }

  /**
   * A columnar section reaches the page with its class, columns and style tag.
   *
   * Everything `build()` produces for the common case, measured on rendered
   * markup.
   */
  public function testAColumnarSectionCarriesItsClassColumnsAndStyleTag(): void {
    $this->renderSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'collapse_breakpoint' => 700,
          'column_widths' => '2-1',
        ],
      ],
    ]);

    $section = $this->section('2col');
    $classes = (string) $section->getAttribute('class');
    $this->assertStringContainsString('apex-layout-builder', $classes);
    $this->assertStringContainsString('apex-layout-builder--2col', $classes);
    $this->assertStringContainsString(
      'apex-layout-builder-collapse--700',
      $classes,
      'The per-breakpoint collapse class did not reach the markup.',
    );

    $this->assertStringContainsString(
      '--apex-layout-builder-columns:minmax(0,2fr) minmax(0,1fr)',
      (string) $section->getAttribute('style'),
    );

    $this->assertStringContainsString(
      '.apex-layout-builder-collapse--700',
      $this->injectedCss(),
    );
  }

  /**
   * The emitted CSS stays inside its cascade layer.
   *
   * The injector wraps the string in `@layer apex.layout{ … }`, so a surplus
   * `}` would close the layer early and leave the rest un-layered, beating
   * every layered rule.
   */
  public function testTheEmittedCssStaysInsideItsCascadeLayer(): void {
    $this->renderSections([
      ['plugin' => 'apex_3col', 'settings' => ['collapse_breakpoint' => 900]],
    ]);

    $css = $this->injectedCss();
    $open = strpos($css, self::LAYER_OPEN);
    $this->assertIsInt($open, 'The injected CSS declares no cascade layer.');

    $body = substr($css, $open + strlen(self::LAYER_OPEN));
    $this->assertSame(
      substr_count($body, '{'),
      substr_count($body, '}') - 1,
      'The layer block does not balance; a rule escaped the layer.',
    );
    $this->assertStringEndsWith('}', $css);
  }

  /**
   * The media query is the stored pixel value converted to rem.
   *
   * `pxToRem()` divides by a 16px root and trims the decimals.
   */
  public function testTheMediaQueryIsTheStoredPixelValueInRem(): void {
    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 700]],
    ]);

    $this->assertStringContainsString(
      '@media(min-width:43.75rem)',
      $this->injectedCss(),
      '700px did not render as 43.75rem.',
    );
  }

  /**
   * A stored breakpoint outside the bounds is clamped at render.
   *
   * The form refuses an out-of-range value; this clamp is what stops a
   * config-imported one becoming a media query.
   */
  public function testAStoredBreakpointOutsideTheBoundsIsClampedAtRender(): void {
    $max = $this->layoutBaseConstant('BREAKPOINT_MAX');
    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 5000]],
    ]);

    $this->assertStringContainsString(
      'apex-layout-builder-collapse--' . $max,
      (string) $this->section('2col')->getAttribute('class'),
    );
    $this->assertStringNotContainsString('5000', $this->injectedCss());
  }

  /**
   * Two sections at the same breakpoint emit one style tag, not two.
   *
   * The head element key is `apex_layout_builder_collapse-<px>`, so a page
   * with a dozen sections at the site default emits one rule.
   */
  public function testTwoSectionsAtTheSameBreakpointEmitOneStyleTag(): void {
    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 700]],
      ['plugin' => 'apex_3col', 'settings' => ['collapse_breakpoint' => 700]],
    ]);

    $this->assertCount(1, $this->styleTags());
  }

  /**
   * Two sections at different breakpoints each get their own rule.
   *
   * The other half of the dedup: a shared key would collapse two different
   * choices into whichever rendered first.
   */
  public function testTwoSectionsAtDifferentBreakpointsEachGetTheirOwnRule(): void {
    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 700]],
      ['plugin' => 'apex_3col', 'settings' => ['collapse_breakpoint' => 900]],
    ]);

    $this->assertCount(2, $this->styleTags());

    $css = $this->injectedCss();
    $this->assertStringContainsString('apex-layout-builder-collapse--700', $css);
    $this->assertStringContainsString('apex-layout-builder-collapse--900', $css);
  }

  /**
   * A stacked layout gets no collapse class and injects nothing.
   *
   * `apex_1col` and `apex_card` stack their regions, so a collapse breakpoint
   * would describe a transition that cannot happen.
   */
  public function testAStackedLayoutGetsNoCollapseClassAndInjectsNothing(): void {
    $this->renderSections([
      ['plugin' => 'apex_1col'],
      ['plugin' => 'apex_card'],
    ]);

    foreach (['1col', 'card'] as $modifier) {
      $this->assertStringNotContainsString(
        'apex-layout-builder-collapse--',
        (string) $this->section($modifier)->getAttribute('class'),
        sprintf('%s was treated as columnar.', $modifier),
      );
    }

    $this->assertCount(0, $this->styleTags());
  }

  /**
   * The horizontal card is columnar and borrows the 2-col setting.
   *
   * `getColumnCount()` maps its media/content pair onto
   * `layout_builder__2col_collapse_breakpoint`.
   */
  public function testCardHorizontalBorrowsTheTwoColumnDefault(): void {
    $this->config('apex_theme.settings')
      ->set('layout_builder__2col_collapse_breakpoint', 640)
      ->save();
    $this->resetAll();

    // Stored with no breakpoint, so the theme setting is what resolves it.
    $this->renderSections([['plugin' => 'apex_card_horizontal']]);

    $this->assertStringContainsString(
      'apex-layout-builder-collapse--640',
      (string) $this->section('card-horizontal')->getAttribute('class'),
    );
  }

  /**
   * A section stored without a breakpoint resolves the theme setting.
   *
   * The render-side entry into `getDefaultBreakpoint()`: imported sections
   * carry no `collapse_breakpoint` and are resolved on every render.
   */
  public function testASectionStoredWithNoBreakpointFallsBackToTheThemeSetting(): void {
    $this->config('apex_theme.settings')
      ->set('layout_builder__4col_collapse_breakpoint', 1100)
      ->save();
    $this->resetAll();

    $this->renderSections([['plugin' => 'apex_4col']]);

    $this->assertStringContainsString(
      'apex-layout-builder-collapse--1100',
      (string) $this->section('4col')->getAttribute('class'),
    );
  }

  /**
   * A stored breakpoint wins over the theme setting.
   *
   * The pair to the test above: the setting is a default, not an override.
   */
  public function testAStoredBreakpointWinsOverTheThemeSetting(): void {
    $this->config('apex_theme.settings')
      ->set('layout_builder__2col_collapse_breakpoint', 640)
      ->save();
    $this->resetAll();

    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 880]],
    ]);

    $classes = (string) $this->section('2col')->getAttribute('class');
    $this->assertStringContainsString('apex-layout-builder-collapse--880', $classes);
    $this->assertStringNotContainsString('collapse--640', $classes);
  }

  /**
   * Padding and gap reach the section as scoped custom properties.
   *
   * They are written as an inline `style`, the one place a typed value
   * reaches an attribute.
   */
  public function testPaddingAndGapReachTheSectionAsCustomProperties(): void {
    $this->renderSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'padding_inline' => 24,
          'padding_block' => 16,
          'gap' => 8,
        ],
      ],
    ]);

    $style = (string) $this->section('2col')->getAttribute('style');
    $this->assertStringContainsString('--apex-layout-builder-padding-inline:24px', $style);
    $this->assertStringContainsString('--apex-layout-builder-padding-block:16px', $style);
    $this->assertStringContainsString('--apex-layout-builder-gap:8px', $style);
  }

  /**
   * A zero spacing value emits no custom property at all.
   *
   * Zero means "inherit the region default"; the `var(…, fallback)` in the
   * component CSS only fires when the property is absent.
   */
  public function testAZeroSpacingValueEmitsNoCustomProperty(): void {
    $this->renderSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'padding_inline' => 0,
          'padding_block' => 0,
          'gap' => 0,
        ],
      ],
    ]);

    $style = (string) $this->section('2col')->getAttribute('style');
    $this->assertStringNotContainsString('padding-inline', $style);
    $this->assertStringNotContainsString('padding-block', $style);
    $this->assertStringNotContainsString('--apex-layout-builder-gap', $style);
  }

  /**
   * An unsafe extra class stored in config never reaches the markup.
   *
   * The second guard: the form validator (LayoutBuilderSettingsFormTest)
   * covers the UI; `build()` re-filters because imported config skips forms.
   */
  public function testAnUnsafeExtraClassStoredInConfigNeverReachesTheMarkup(): void {
    $this->renderSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'extra_class' => 'safe-one "><script>alert(1)</script> also_safe',
        ],
      ],
    ]);

    $classes = (string) $this->section('2col')->getAttribute('class');
    $this->assertStringContainsString('safe-one', $classes);
    $this->assertStringContainsString('also_safe', $classes);
    $this->assertStringNotContainsString('script', $classes);
    $this->assertSession()->responseNotContains('alert(1)');
  }

  /**
   * The emitted rule is scoped to `.apex-page`.
   *
   * Asserted as the shape of the selector: under a non-APEX theme a section
   * keeps its markup and loses its grid.
   */
  public function testTheEmittedRuleIsScopedToTheApexPage(): void {
    $this->renderSections([
      ['plugin' => 'apex_2col', 'settings' => ['collapse_breakpoint' => 700]],
    ]);

    $this->assertStringContainsString(
      '.apex-page .apex-layout-builder.apex-layout-builder-collapse--700{',
      $this->injectedCss(),
    );
  }

  /**
   * The layouts library is attached wherever a section renders, and only there.
   *
   * `attach_library()` sits in each layout template, so a page with no APEX
   * section must not carry the stylesheet.
   */
  public function testTheLayoutsLibraryIsAttachedOnlyWhereASectionRenders(): void {
    $this->renderSections([['plugin' => 'apex_1col']]);
    $this->assertSession()->responseContains('apex-layout-builder.css');

    $this->drupalGet('user/login');
    $this->assertSession()->responseNotContains('apex-layout-builder.css');
  }

  /**
   * Renders a node whose default display carries the given sections.
   *
   * @param list<array{plugin: string, settings?: array<string, mixed>}> $sections
   *   One entry per section, in render order.
   */
  private function renderSections(array $sections): void {
    $this->setLayoutSections($sections);
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();
    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Finds a rendered section by its BEM modifier.
   *
   * @param string $modifier
   *   The modifier suffix, e.g. `2col` or `card-horizontal`.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The section element.
   */
  private function section(string $modifier): object {
    $element = $this->getSession()->getPage()->find(
      'css',
      '.apex-layout-builder--' . $modifier,
    );
    $this->assertNotNull(
      $element,
      sprintf('No apex-layout-builder--%s section rendered.', $modifier),
    );

    return $element;
  }

  /**
   * Every style tag this module injected into the head.
   *
   * @return array<int, \Behat\Mink\Element\NodeElement>
   *   The matching elements.
   */
  private function styleTags(): array {
    return $this->getSession()->getPage()->findAll('css', self::STYLE_TAG);
  }

  /**
   * The concatenated text of every style tag this module injected.
   *
   * @return string
   *   The CSS, or an empty string when nothing was injected.
   */
  private function injectedCss(): string {
    $tags = $this->styleTags();
    $this->assertNotEmpty($tags, 'This module injected no CSS at all.');

    return implode('', array_map(
      static fn (object $tag): string => (string) $tag->getText(),
      $tags,
    ));
  }

}
