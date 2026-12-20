<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Functional;

use Drupal\apex_menu\Service\Menu\MenuTypeManager;
use Drupal\block\Entity\Block;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what a placed APEX Menu block puts on the page.
 *
 * All 31 settings live in `block.settings.apex_menu_block:*`; there is no
 * theme-settings accordion and no page-level hook. `ApexMenuBlock::build()`
 * composes a render array and `ApexMenuHooks::preprocessBlockApexMenuBlock()`
 * composes the wrapper class list from the same configuration; only the
 * latter reaches the page.
 *
 * - An empty menu is no block: `build()` returns `[]` when the tree has no
 *   accessible items, so having links the visitor may follow is what counts.
 * - Access is part of that emptiness. Every link in this fixture is an
 *   anonymous-only user route, so the `checkAccess` manipulator empties the
 *   tree for the logged-in admin; the form half logs out before reading the
 *   page back.
 * - A stock APEX install already has these blocks: apex_theme depends on
 *   apex_menu and ships four optional placements (main navigation, user
 *   account menu, footer menu, off-canvas sidebar). Selectors are anchored to
 *   the fixture's block and the asset counts delete the theme's four first.
 *
 * Config import, `drush cset` and hand-edited YAML reach `menu__type`,
 * `menu__breakpoint` and `menu__mega_layout` without the form, so `build()`
 * clamps unknown types and breakpoints to the defaults, and
 * `classToMegaGridColumns()` refuses values it did not offer.
 *
 * The SVG guard is deliberately doubled: block config reaches `build()`
 * without `blockSubmit()`, and `SvgSanitizer` returns an empty string for a
 * dangerous document rather than a stripped one, so the feature switches
 * itself off instead of rendering a half-cleaned icon.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 *
 * cspell:ignore cset megamenu unvalidated
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class ApexMenuOutputTest extends ApexThemeBrowserTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['menu_link_content', 'apex_block'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createMenuTree();
  }

  /**
   * An empty menu renders no block at all.
   */
  public function testEmptyMenuRendersNothing(): void {
    $this->removeThemeMenuBlocks();
    $this->drupalPlaceBlock('apex_menu_block:admin', [
      'id' => 'apex_menu_empty',
      'theme' => 'apex_theme',
      'region' => 'content_above',
      'label' => 'Empty menu',
      'label_display' => FALSE,
    ]);
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '#block-apex-menu-empty');
  }

  /**
   * A stock placement emits the default wrapper contract.
   */
  public function testStockPlacementWrapperContract(): void {
    $this->placeMenuBlock();
    $this->drupalGet('user/register');

    $nav = $this->menuNav();
    self::assertSame('nav', $nav->getTagName());
    self::assertSame('navigation', $nav->getAttribute('role'));
    self::assertSame('main', $nav->getAttribute('data-menu-name'));
    self::assertSame('standard', $nav->getAttribute('data-menu-type'));
    self::assertSame('click', $nav->getAttribute('data-interaction-type'));
    self::assertSame('992', $nav->getAttribute('data-breakpoint'));
    self::assertContains('apex-menu', $this->navClasses());
    self::assertSame(
      [
        'apex-menu--type-standard',
        'apex-menu--bp-992',
        'apex-menu--mode-click',
        'apex-menu--align-center',
        'apex-menu--expand-right',
      ],
      $this->navModifierClasses(),
    );
  }

  /**
   * A stock placement emits no inline style at all.
   */
  public function testStockPlacementEmitsNoInlineStyle(): void {
    $this->placeMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame('', (string) $this->menuNav()->getAttribute('style'));
  }

  /**
   * With no `block__title_tag` stored, the block title renders as an h2.
   *
   * `block__title_tag` is a third-party setting of apex_block, handed to the
   * template by `ApexBlockHooks::preprocessBlock()` as
   * `configuration.block__title_tag`. The unset case is asserted first so the
   * configured cases below are provably a change.
   */
  public function testBlockTitleTagDefaultsToH2(): void {
    $this->placeMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame('h2', $this->menuTitleElement()->getTagName());
  }

  /**
   * A stored `block__title_tag` selects the rendered heading level.
   */
  public function testBlockTitleTagUsesTheConfiguredHeadingLevel(): void {
    $this->placeMenuBlock(['block__title_tag' => 'h4']);
    $this->drupalGet('user/register');

    self::assertSame('h4', $this->menuTitleElement()->getTagName());
  }

  /**
   * A `div` tag is allowed, and `aria-labelledby` still resolves to it.
   *
   * `aria-labelledby` needs some element with the matching id, not
   * necessarily a heading.
   */
  public function testBlockTitleTagAllowsDivAndKeepsAriaLabelledby(): void {
    $this->placeMenuBlock(['block__title_tag' => 'div']);
    $this->drupalGet('user/register');

    $title = $this->menuTitleElement();
    self::assertSame('div', $title->getTagName());
    self::assertSame('Test menu', $title->getText());
  }

  /**
   * A value outside div/h1-h6 falls back to h2 rather than reaching markup.
   *
   * The allowlist is the `is defined and ... in [...]` guard in
   * `block--apex-menu-block.html.twig`; config import and `drush cset` reach
   * the value without a form.
   */
  public function testBlockTitleTagRejectsAnUnknownValue(): void {
    $this->placeMenuBlock(['block__title_tag' => 'script']);
    $this->drupalGet('user/register');

    self::assertSame('h2', $this->menuTitleElement()->getTagName());
  }

  /**
   * Each menu type emits its own type class and attaches its own stylesheet.
   *
   * @param string $type
   *   The stored menu type.
   * @param string $stylesheet
   *   The type stylesheet that must be on the page.
   */
  #[DataProvider('menuTypeProvider')]
  public function testEachTypeAttachesItsOwnStylesheet(
    string $type,
    string $stylesheet,
  ): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => $type]);
    $this->drupalGet('user/register');

    self::assertContains(
      'apex-menu--type-' . $type,
      $this->navModifierClasses(),
    );
    self::assertSame(1, $this->countMenuAssets($stylesheet));
  }

  /**
   * Data provider: menu type to its type stylesheet.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function menuTypeProvider(): array {
    return [
      'basic' => ['basic', 'apex-menu-basic.css'],
      'standard' => ['standard', 'apex-menu-standard.css'],
      'sidebar' => ['sidebar', 'apex-menu-side-base.css'],
      'mega' => ['mega', 'apex-menu-mega.css'],
    ];
  }

  /**
   * Basic stays light: its small disclosure script, never menu-core.
   *
   * Basic opens on hover in CSS. apex-menu-basic.js adds only what the W3C
   * APG disclosure navigation needs (button toggle, aria-expanded, Escape for
   * WCAG 1.4.13), so the heavier menu-core JS and breakpoint CSS stay out.
   */
  public function testBasicTypeAttachesOnlyItsDisclosureScript(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'basic']);
    $this->drupalGet('user/register');

    self::assertSame(1, $this->countMenuAssets('apex-menu-basic.css'));
    self::assertSame(1, $this->countMenuAssets('apex-menu-basic.js'));
    self::assertSame(0, $this->countMenuAssets('apex-menu.js'));
    self::assertSame(0, $this->countMenuAssets('/css/breakpoints/'));
  }

  /**
   * The stored breakpoint selects exactly one breakpoint stylesheet.
   */
  public function testBreakpointSelectsOneStylesheet(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__breakpoint' => '768']);
    $this->drupalGet('user/register');

    self::assertContains('apex-menu--bp-768', $this->navModifierClasses());
    self::assertSame(1, $this->countMenuAssets('apex-menu-standard-768.css'));
    self::assertSame(0, $this->countMenuAssets('apex-menu-standard-992.css'));
  }

  /**
   * Alignment: the default emits nothing and each choice emits its own class.
   *
   * @param string $alignment
   *   The stored alignment.
   * @param string $expected
   *   The class it must produce, or an empty string for none.
   */
  #[DataProvider('alignmentProvider')]
  public function testAlignmentClasses(
    string $alignment,
    string $expected,
  ): void {
    $this->placeMenuBlock(['menu__alignment' => $alignment]);
    $this->drupalGet('user/register');

    $aligned = array_values(array_filter(
      $this->navModifierClasses(),
      static fn (string $c): bool => str_starts_with($c, 'apex-menu--align-'),
    ));
    self::assertSame($expected === '' ? [] : [$expected], $aligned);
  }

  /**
   * Data provider: alignment value to emitted class.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function alignmentProvider(): array {
    return [
      'start' => ['start', ''],
      'center' => ['center', 'apex-menu--align-center'],
      'end' => ['end', 'apex-menu--align-end'],
      'space-between' => ['space-between', 'apex-menu--align-justify'],
    ];
  }

  /**
   * The sidebar suppresses alignment even when one is stored.
   */
  public function testSidebarSuppressesAlignment(): void {
    $this->placeMenuBlock([
      'menu__type' => 'sidebar',
      'menu__alignment' => 'center',
    ]);
    $this->drupalGet('user/register');

    self::assertNotContains(
      'apex-menu--align-center',
      $this->navModifierClasses(),
    );
  }

  /**
   * Expand direction reaches only the two types whose CSS implements it.
   */
  public function testExpandDirectionIsTypeScoped(): void {
    $this->placeMenuBlock(['menu__expand_direction' => 'left']);
    $this->drupalGet('user/register');
    self::assertContains('apex-menu--expand-left', $this->navModifierClasses());

    $this->reconfigureMenuBlock(['menu__type' => 'mega']);
    $this->drupalGet('user/register');
    $expand = array_filter(
      $this->navModifierClasses(),
      static fn (string $c): bool => str_starts_with($c, 'apex-menu--expand-'),
    );
    self::assertSame([], array_values($expand));
  }

  /**
   * Hiding arrows needs the hover mode as well as the checkbox.
   */
  public function testHideArrowsNeedsHoverMode(): void {
    $this->placeMenuBlock(['menu__hide_arrows_on' => TRUE]);
    $this->drupalGet('user/register');
    self::assertNotContains(
      'apex-menu--hide-arrows',
      $this->navModifierClasses(),
    );

    $this->reconfigureMenuBlock(['menu__interaction_mode' => 'hover']);
    $this->drupalGet('user/register');
    self::assertContains(
      'apex-menu--hide-arrows',
      $this->navModifierClasses(),
    );
  }

  /**
   * Every menu type ships its keyboard support; there is no switch for it.
   *
   * The W3C APG disclosure navigation keys (apex-menu-keyboard.js) are part
   * of every menu. The old checkbox moved a wrapper class, a library and a
   * drupalSettings list; none of the three exists any more.
   *
   * @param string $type
   *   The menu type.
   */
  #[DataProvider('menuTypeNameProvider')]
  public function testEveryMenuTypeShipsKeyboardSupport(string $type): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => $type]);
    $this->drupalGet('user/register');

    self::assertSame(1, $this->countMenuAssets('apex-menu-keyboard.js'));
    self::assertNotContains('apex-keyboard-enabled', $this->navClasses());
    self::assertArrayNotHasKey('keyboardMenus', $this->apexMenuSettings());
  }

  /**
   * The menu types.
   *
   * @return array<string, array{string}>
   *   One menu type per case.
   */
  public static function menuTypeNameProvider(): array {
    return [
      'basic' => ['basic'],
      'standard' => ['standard'],
      'mega' => ['mega'],
      'sidebar' => ['sidebar'],
    ];
  }

  /**
   * The markup is a W3C APG disclosure navigation, for every menu type.
   *
   * Plain lists of links and buttons: no menu, menubar, menuitem or none
   * roles, no aria-haspopup (which announces a menu widget) and no
   * aria-orientation. Each toggler is a button with aria-expanded and an
   * aria-controls that names exactly one element on the page.
   *
   * @param string $type
   *   The menu type.
   *
   * @see https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation-hybrid/
   */
  #[DataProvider('menuTypeNameProvider')]
  public function testMarkupIsDisclosureNavigation(string $type): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => $type]);
    $this->drupalGet('user/register');

    $nav = $this->menuNav();
    foreach (['menubar', 'menu', 'menuitem', 'none', 'presentation'] as $role) {
      self::assertEmpty(
        $nav->findAll('css', '[role="' . $role . '"]'),
        "A $type menu carries role=\"$role\".",
      );
    }
    // aria-haspopup="dialog" is correct where a link opens a dialog (the
    // apex_overlay_login trigger does); any other value announces a menu.
    self::assertEmpty(
      $nav->findAll('css', '[aria-haspopup]:not([aria-haspopup="dialog"])'),
      "A $type menu carries aria-haspopup.",
    );
    self::assertEmpty($nav->findAll('css', '[aria-orientation]'), "A $type menu carries aria-orientation.");

    $togglers = $nav->findAll('css', 'button.apex-menu__toggler');
    self::assertNotEmpty($togglers, 'The fixture tree renders at least one toggler.');
    foreach ($togglers as $toggler) {
      self::assertSame('false', $toggler->getAttribute('aria-expanded'));
      $id = (string) $toggler->getAttribute('aria-controls');
      self::assertCount(
        1,
        $this->getSession()->getPage()->findAll('css', '[id="' . $id . '"]'),
        "aria-controls=\"$id\" names exactly one element.",
      );
    }

    // A browser keeps only the first of two id attributes; the parser behind
    // Mink does the same, so count them in the raw HTML.
    preg_match_all('/<ul[^>]*>/', $this->getSession()->getPage()->getContent(), $lists);
    foreach ($lists[0] as $tag) {
      if (str_contains($tag, 'apex-menu__')) {
        self::assertLessThanOrEqual(1, substr_count($tag, ' id="'), "One id per list: $tag");
      }
    }
  }

  /**
   * Debug mode is off by default and attaches four scripts when on.
   */
  public function testDebugToggleMovesAssetsAndSettings(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame(0, $this->countMenuAssets('apex-menu-debugger.js'));
    self::assertArrayNotHasKey('debug', $this->apexMenuSettings());

    $this->reconfigureMenuBlock(['menu__debug_enabled_on' => TRUE]);
    $this->drupalGet('user/register');

    self::assertSame(1, $this->countMenuAssets('apex-menu-debugger.js'));
    self::assertSame(1, $this->countMenuAssets('apex-menu-diagnostic.js'));
    self::assertTrue($this->apexMenuSettings()['debug']);
  }

  /**
   * Two blocks on ONE menu each keep their own animation values.
   *
   * Values must not be published keyed by menu name, or the last block
   * rendered decides them for all (apex_theme ships two blocks on `main`). The
   * test places two blocks with different values, the only configuration that
   * exposes that.
   */
  public function testTwoBlocksOnOneMenuKeepSeparateAnimationValues(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock([
      'menu__animation_speed_large' => 65,
      'menu__animation_speed_small' => 35,
    ]);
    $this->placeSecondMenuBlock([
      'menu__animation_speed_large' => 120,
      'menu__animation_speed_small' => 40,
      'menu__type' => 'mega',
    ]);
    $this->drupalGet('user/register');

    self::assertSame(
      ['65', '35', '400'],
      $this->animationAttributesOf('apex_menu_test'),
    );
    self::assertSame(
      ['120', '40', '800'],
      $this->animationAttributesOf('apex_menu_test_two'),
    );

    // The shared namespace is gone entirely.
    self::assertArrayNotHasKey('animationSpeed', $this->apexMenuSettings());
  }

  /**
   * A stored speed outside the range the form declares is clamped.
   *
   * The form's `#min`/`#max` are browser-side only; config import, `drush
   * cset` and hand-edited YAML reach the setting with no form involved.
   */
  public function testStoredAnimationSpeedsAreClampedToTheFormsRange(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock([
      'menu__animation_speed_large' => 99999,
      'menu__animation_speed_small' => -20,
    ]);
    $this->drupalGet('user/register');

    self::assertSame(
      ['700', '10', '400'],
      $this->animationAttributesOf('apex_menu_test'),
    );
  }

  /**
   * The three animation attributes on one block's wrapper.
   *
   * @param string $blockId
   *   The block entity ID.
   *
   * @return list<string>
   *   Large speed, small speed, max duration — as rendered.
   */
  private function animationAttributesOf(string $blockId): array {
    return [
      $this->navAttributeOf($blockId, 'data-animation-speed-large'),
      $this->navAttributeOf($blockId, 'data-animation-speed-small'),
      $this->navAttributeOf($blockId, 'data-animation-max-duration'),
    ];
  }

  /**
   * A stored dimension becomes an inline custom property; zero stays silent.
   */
  public function testDimensionsReachTheWrapperAsCustomProperties(): void {
    $this->placeMenuBlock([
      'menu__style_font_size' => 24.0,
      'menu__style_font_size_unit' => 'px',
      'menu__style_padding_block' => 1.5,
      'menu__style_padding_block_unit' => 'rem',
    ]);
    $this->drupalGet('user/register');

    self::assertSame('24px', $this->navStyleProperty('--apex-menu-font-size'));
    self::assertSame(
      '1.5rem',
      $this->navStyleProperty('--apex-menu-padding-block'),
    );
    self::assertSame(
      '',
      $this->navStyleProperty('--apex-menu-padding-block-nested'),
    );
  }

  /**
   * An out-of-range dimension arriving by config is clamped, not printed.
   */
  public function testOutOfRangeDimensionIsClamped(): void {
    $this->placeMenuBlock([
      'menu__style_font_size' => 500.0,
      'menu__style_font_size_unit' => 'px',
    ]);
    $this->drupalGet('user/register');

    self::assertSame('100px', $this->navStyleProperty('--apex-menu-font-size'));
  }

  /**
   * A unit outside the px/rem allowlist drops the declaration entirely.
   */
  public function testDisallowedUnitDropsTheDeclaration(): void {
    $this->placeMenuBlock([
      'menu__style_font_size' => 12.0,
      'menu__style_font_size_unit' => 'vw',
    ]);
    $this->drupalGet('user/register');

    self::assertSame('', $this->navStyleProperty('--apex-menu-font-size'));
  }

  /**
   * Colors override the region variables the stylesheets already read.
   */
  public function testColorsOverrideRegionVariables(): void {
    $this->placeMenuBlock([
      'menu__style_text_color' => '#112233',
      'menu__style_bg_color' => '#445566',
      'menu__style_hover_color' => '#778899',
      'menu__style_hover_text_color' => '#aabbcc',
    ]);
    $this->drupalGet('user/register');

    self::assertSame('#112233', $this->navStyleProperty('--r-menu-text'));
    self::assertSame('#445566', $this->navStyleProperty('--r-menu-background'));
    self::assertSame(
      '#778899',
      $this->navStyleProperty('--r-menu-background-hover'),
    );
    self::assertSame(
      '#aabbcc',
      $this->navStyleProperty('--r-menu-text-hover'),
    );
  }

  /**
   * An unusable color is dropped at render rather than printed.
   */
  public function testInvalidColorIsDroppedAtRender(): void {
    $this->placeMenuBlock([
      'menu__style_text_color' => 'red; background: url(javascript:alert(1))',
    ]);
    $this->drupalGet('user/register');

    self::assertSame('', $this->navStyleProperty('--r-menu-text'));
    $this->assertSession()->responseNotContains('javascript:alert');
  }

  /**
   * First-link-as-image replaces the first item and lazy-loads its stylesheet.
   */
  public function testFirstLinkImageReplacesTheFirstItem(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock();
    $this->drupalGet('user/register');
    self::assertSame(0, $this->countMenuAssets('apex-menu-first-image.css'));

    $this->reconfigureMenuBlock([
      'menu__first_link_image_on' => TRUE,
      'menu__first_link_svg' => '<svg viewBox="0 0 24 24"><path d="M0 0"/></svg>',
      'menu__first_link_label' => 'Go home',
      'menu__first_link_width' => 48,
      'menu__first_link_height' => 40,
    ]);
    $this->drupalGet('user/register');

    self::assertSame(1, $this->countMenuAssets('apex-menu-first-image.css'));
    $icon = $this->menuNav()->find('css', '.apex-menu__first-image-icon');
    self::assertNotNull($icon, 'The first link rendered as an icon.');
    self::assertStringContainsString(
      '--apex-first-image-width: 48px',
      (string) $icon->getAttribute('style'),
    );
    self::assertStringContainsString(
      '--apex-first-image-height: 40px',
      (string) $icon->getAttribute('style'),
    );
    self::assertStringContainsString(
      'Go home',
      $this->menuNav()->find('css', '.apex-menu__item--first-image')->getText(),
    );
  }

  /**
   * The image link is an ordinary Tab stop.
   *
   * A disclosure navigation keeps every visible link in the Tab order, so the
   * first-image link never carries a tabindex override.
   */
  public function testFirstLinkImageIsInTheTabOrder(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock([
      'menu__first_link_image_on' => TRUE,
      'menu__first_link_svg' => '<svg viewBox="0 0 24 24"><path d="M0 0"/></svg>',
    ]);
    $this->drupalGet('user/register');

    $link = $this->menuNav()->find('css', 'a.apex-menu__first-image-link');
    self::assertNotNull($link, 'The first-image link rendered.');
    self::assertFalse($link->hasAttribute('tabindex'));
  }

  /**
   * The new-tab option adds the attributes and the audible warning.
   */
  public function testFirstLinkImageNewTabIsAnnounced(): void {
    $this->placeMenuBlock([
      'menu__first_link_image_on' => TRUE,
      'menu__first_link_svg' => '<svg viewBox="0 0 24 24"></svg>',
      'menu__first_link_external_on' => TRUE,
    ]);
    $this->drupalGet('user/register');

    $link = $this->menuNav()->find('css', 'a.apex-menu__first-image-link');
    self::assertNotNull($link, 'The first-image link rendered.');
    self::assertSame('_blank', $link->getAttribute('target'));
    self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
    self::assertStringContainsString('opens in new tab', $link->getText());
  }

  /**
   * Every link keeps the Target saved on it, in every menu type.
   *
   * An external link used to be forced to target="_blank" with the "(opens in
   * new tab)" text, so a link saved with Target "Same window" (_self) still
   * opened a new tab (the same defect as Solo issue #3645433). The saved
   * Target now wins; an external link with none saved still opens a new tab,
   * and only a link that opens one announces it.
   *
   * @param string $type
   *   The menu type.
   */
  #[DataProvider('menuTypeNameProvider')]
  public function testSavedLinkTargetIsRespected(string $type): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('menu_link_content');
    $parent = $storage->create([
      'title' => 'External parent same window',
      'menu_name' => 'main',
      'link' => ['uri' => 'https://example.com/parent', 'options' => ['attributes' => ['target' => '_self']]],
      'expanded' => TRUE,
      'weight' => 20,
    ]);
    $parent->save();
    $storage->create([
      'title' => 'Parent child',
      'menu_name' => 'main',
      'link' => ['uri' => 'https://example.com/child'],
      'parent' => 'menu_link_content:' . $parent->uuid(),
    ])->save();
    $rows = [
      ['External same window', 'https://example.com/self', ['attributes' => ['target' => '_self']]],
      ['External new window', 'https://example.com/blank', ['attributes' => ['target' => '_blank']]],
      ['External no target', 'https://example.com/none', []],
      ['Internal new window', 'internal:/user/password', ['attributes' => ['target' => '_blank']]],
    ];
    foreach ($rows as $weight => [$title, $uri, $options]) {
      $storage->create([
        'title' => $title,
        'menu_name' => 'main',
        'link' => ['uri' => $uri, 'options' => $options],
        'weight' => 21 + $weight,
      ])->save();
    }
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => $type]);
    $this->drupalGet('user/register');

    $expected = [
      'External same window' => ['_self', NULL, FALSE],
      'External new window' => ['_blank', 'noopener', TRUE],
      'External no target' => ['_blank', 'noopener', TRUE],
      'Internal new window' => ['_blank', 'noopener', TRUE],
      'External parent same window' => ['_self', NULL, FALSE],
    ];
    foreach ($expected as $title => [$target, $rel, $announced]) {
      $link = $this->menuNav()->find('xpath', '//a[contains(normalize-space(.), "' . $title . '")]');
      self::assertNotNull($link, sprintf('%s: "%s" rendered.', $type, $title));
      self::assertSame($target, $link->getAttribute('target'), sprintf('%s: target of "%s".', $type, $title));
      self::assertSame($rel, $link->getAttribute('rel'), sprintf('%s: rel of "%s".', $type, $title));
      // The parsed DOM keeps only the first of a repeated attribute, so the
      // duplicate check reads the HTML the server sent.
      self::assertSame(1, preg_match_all('#\\starget=#', $this->rawOpeningTag($title)), sprintf('%s: "%s" has one target attribute.', $type, $title));
      self::assertSame($announced, str_contains($link->getText(), 'opens in new tab'), sprintf('%s: new-tab text on "%s".', $type, $title));
    }
  }

  /**
   * Returns the raw opening tag of the menu link whose text holds a title.
   *
   * @param string $title
   *   The menu link title, unique on the page.
   */
  private function rawOpeningTag(string $title): string {
    preg_match_all('#(<a\\s[^>]*>)(.*?)</a>#s', $this->getSession()->getPage()->getContent(), $anchors, PREG_SET_ORDER);
    $tags = array_column(array_filter($anchors, static fn (array $anchor): bool => str_contains($anchor[2], $title)), 1);
    self::assertCount(1, $tags, sprintf('One link holds "%s".', $title));
    return reset($tags);
  }

  /**
   * An unsafe SVG arriving by config is rejected whole, not partly cleaned.
   *
   * The second sanitize in build() matters because this pair reaches storage
   * without blockSubmit(). SvgSanitizer returns '' for a dangerous pattern and
   * the template's gate is `first_link_image_on and first_link_svg`, so the
   * first item renders as an ordinary link instead of a half-cleaned icon.
   */
  public function testUnsafeFirstLinkSvgIsRejectedWhole(): void {
    $this->placeMenuBlock([
      'menu__first_link_image_on' => TRUE,
      'menu__first_link_svg' => '<svg onload="alert(1)">'
        . '<script>alert(2)</script><path d="M0 0"/></svg>',
    ]);
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    self::assertNull(
      $this->menuNav()->find('css', '.apex-menu__first-image-icon'),
    );
    self::assertSame(0, $this->countMenuAssets('apex-menu-first-image.css'));
    self::assertStringContainsString(
      'Level one',
      $this->menuNav()->getText(),
    );
    $this->assertSession()->responseNotContains('alert(1)');
    $this->assertSession()->responseNotContains('alert(2)');
  }

  /**
   * A menu starting at level 2 shows only the current page's branch.
   *
   * Mirrors core's SystemMenuBlock: below level 1 the tree is rooted at the
   * active trail, and nothing renders on a page outside that branch.
   */
  public function testLevelTwoShowsOnlyTheCurrentBranch(): void {
    $this->placeMenuBlock(['menu__level' => 2]);

    $this->drupalGet('user/password');
    $text = $this->menuNav()->getText();
    self::assertStringContainsString('Level two', $text);
    self::assertStringNotContainsString('Sibling one', $text);

    // Not <front>: in this fixture it is /user/login, the 'Level one' link.
    // A path with no route: it sits outside every branch of the fixture tree
    // (core's /filter/tips was used before; its controller is deprecated).
    $this->drupalGet('apex-menu-outside-the-branch');
    $this->assertSession()->statusCodeEquals(404);
    self::assertFalse($this->menuBlockIsPresent(), 'A level-2 menu rendered on a page outside its branch.');
  }

  /**
   * The level and depth pair narrows the rendered tree.
   */
  public function testLevelAndDepthNarrowTheTree(): void {
    $this->placeMenuBlock();
    $this->drupalGet('user/register');
    $full = $this->menuNav()->getText();
    self::assertStringContainsString('Level one', $full);
    self::assertStringContainsString('Level three', $full);

    $this->reconfigureMenuBlock(['menu__depth' => 2]);
    $this->drupalGet('user/register');
    $capped = $this->menuNav()->getText();
    self::assertStringContainsString('Level two', $capped);
    self::assertStringNotContainsString('Level three', $capped);
  }

  /**
   * An unknown menu type renders as the default.
   *
   * An unclamped type would produce a theme suggestion matching no template,
   * and the `apex_menu` base hook's declared template does not exist, so
   * every page would 500. The UI cannot produce such a value; config import
   * and `drush cset` can, which is why the clamp is in build().
   */
  public function testUnknownMenuTypeIsClampedToTheDefault(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'kiosk']);
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    self::assertContains('apex-menu--type-standard', $this->navClasses());
    self::assertNotContains('apex-menu--type-kiosk', $this->navClasses());
    self::assertSame(1, $this->countMenuAssets('apex-menu-standard-992.css'));
  }

  /**
   * An unknown breakpoint clamps to the default.
   *
   * The value is interpolated into `apex_menu/type-{type}-bp-{n}` and Drupal
   * skips a library it cannot find, so the menu would silently keep its
   * desktop layout on a phone.
   */
  public function testUnknownBreakpointIsClampedToTheDefault(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__breakpoint' => '1080']);
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    self::assertContains('apex-menu--bp-992', $this->navModifierClasses());
    self::assertNotContains('apex-menu--bp-1080', $this->navModifierClasses());
    self::assertSame(1, $this->countMenuAssets('apex-menu-standard-992.css'));
  }

  /**
   * Every menu block apex_theme ships stores a valid mega layout.
   *
   * `mega-1` renders identically to the legacy invalid `m-1-1`.
   */
  public function testThemeBlocksShipValidMegaLayout(): void {
    $manager = new MenuTypeManager();
    $valid = array_keys($manager->getMegaMenuLayouts());

    foreach ([
      'apex_theme_mainnavigation',
      'apex_theme_useraccountmenu',
      'apex_theme_footer_menu',
      'apex_theme_offcanvas',
    ] as $id) {
      $stored = $this->storedSettingsOf($id)['menu__mega_layout'] ?? NULL;
      self::assertSame('mega-1', $stored);
      self::assertContains($stored, $valid);
      // Renders identically to the legacy 'm-1-1' value: both fall back to
      // the CSS default (empty grid-columns override, 1fr single column).
      self::assertSame(
        $manager->classToMegaGridColumns('m-1-1'),
        $manager->classToMegaGridColumns((string) $stored),
      );
    }
  }

  /**
   * A stock APEX install renders two menus and ships the off-canvas one off.
   *
   * The theme ships `block.block.apex_theme_offcanvas` disabled (one main
   * menu on a new install), so it exists but does not render.
   */
  public function testStockThemeInstallRendersItsOwnMenuBlocks(): void {
    $this->drupalGet('user/register');

    $this->assertSession()->elementExists(
      'css',
      '#block-apex-theme-mainnavigation.apex-menu--type-standard',
    );
    $this->assertSession()->elementExists(
      'css',
      '#block-apex-theme-useraccountmenu.apex-menu--type-basic',
    );
    $this->assertSession()->elementNotExists('css', '#block-apex-theme-offcanvas');
    $offcanvas = $this->config('block.block.apex_theme_offcanvas');
    $this->assertSame('apex_menu_block:main', $offcanvas->get('plugin'));
    $this->assertFalse($offcanvas->get('status'));
  }

  /**
   * The mega grid variable renders, and refuses a value it did not offer.
   *
   * The only guard between block config and a CSS declaration:
   * `apex-menu--mega.html.twig:41` prints
   * `style="--apex-mega-grid: {{ megamenu_grid_columns }}"`, produced by
   * `MenuTypeManager::classToMegaGridColumns()`; `getMegaMenuLayouts()` is
   * only the form's `#options` and `blockSubmit()` writes `$form_state`
   * straight into configuration. Twig does not escape `;` or `:`, so an
   * unvalidated `mega-1x;background:red` would add a second declaration to the
   * style attribute. A select cannot produce it; config import or `drush cset`
   * can, which is how this test writes it.
   *
   * The valid case is asserted first: a test proving only that the bad value
   * is refused would pass if the feature were broken for everyone.
   */
  public function testTheMegaGridVariableRendersAndRefusesAnInjectedValue(): void {
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock([
      'menu__type' => 'mega',
      'menu__mega_layout' => 'mega-2-1',
    ]);

    // Control: a layout the module offers must reach the page.
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains(
      '--apex-mega-grid: minmax(0,2fr) minmax(0,1fr)',
    );

    // Write a value the select cannot produce, as a config import does.
    $block = Block::load(self::BLOCK_ID);
    $this->assertNotNull($block, 'The fixture block is stored.');
    $settings = $block->get('settings');
    $settings['menu__mega_layout'] = 'mega-1x;background:red';
    $block->set('settings', $settings);
    $block->save();
    drupal_flush_all_caches();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    // With the value refused, the template's `{% if %}` drops the style
    // attribute and the stylesheet's single-column fallback applies.
    $this->assertSession()->responseNotContains('--apex-mega-grid');
    $this->assertSession()->responseNotContains('style="--apex-mega-grid');

    // Not asserted: that the raw string is absent. `ApexMenuHooks:231` also
    // passes it to the template as a CSS class, which is inert (a class cannot
    // create a declaration) but still unvalidated config in markup; running
    // it through Html::getClass() is a separate change.
    // Refusing the value must degrade the grid, never the navigation.
    $this->assertSession()->responseContains('apex-menu__megamenu');
  }

}
