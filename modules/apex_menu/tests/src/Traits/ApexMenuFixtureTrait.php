<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Traits;

use Behat\Mink\Element\NodeElement;
use Drupal\menu_link_content\Entity\MenuLinkContent;

/**
 * Shared fixture helpers for the two apex_menu Functional halves.
 *
 * `apex_theme` depends on `apex_menu` and ships four optional
 * `apex_menu_block` placements (main navigation, user account menu, footer
 * menu, off-canvas sidebar), so a test that installs the APEX theme never
 * sees an empty page. Every selector is anchored to the block this fixture
 * placed, and tests that count assets call ::removeThemeMenuBlocks() first.
 *
 * - ::createMenuTree() is the precondition: `ApexMenuBlock::build()` returns
 *   `[]` for an empty tree. It is three levels deep so the `menu__level` /
 *   `menu__depth` pair can be observed.
 * - ::placeMenuBlock() writes plugin configuration directly, the config-import
 *   path: `menu__type` and `menu__breakpoint` are plain strings with no
 *   `Choice` constraint but are interpolated into a theme suggestion and a
 *   library name that assume a closed set.
 * - ::navClasses() reads the wrapper class list, the module's whole CSS
 *   contract (`ApexMenuHooks::preprocessBlockApexMenuBlock()` composes it).
 *   A list lets a test state a negative such as "no alignment class at all".
 * - ::navStyleProperty() reads a custom property from the `<nav>`'s inline
 *   `style`, the only place dimensions, colors and the clamp in
 *   `ApexMenuBlock::buildStyleLength()` are observable.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexMenuFixtureTrait {

  /**
   * The block entity ID used by every placement here.
   */
  private const BLOCK_ID = 'apex_menu_test';

  /**
   * A second block entity ID, for the two-blocks-one-menu case.
   */
  private const SECOND_BLOCK_ID = 'apex_menu_test_two';

  /**
   * The CSS scope every output assertion is made inside.
   *
   * Apex_theme ships four apex_menu blocks of its own, two rendering the same
   * `main` menu; an unscoped `nav.apex-menu` matches the theme's first.
   */
  private const SCOPE = '#block-apex-menu-test';

  /**
   * The block entity IDs apex_theme ships as optional config.
   *
   * @var list<string>
   */
  private const THEME_BLOCK_IDS = [
    'apex_theme_mainnavigation',
    'apex_theme_useraccountmenu',
    'apex_theme_footer_menu',
    'apex_theme_offcanvas',
  ];

  /**
   * The APEX region the block is placed in for every test here.
   *
   * Apex_theme places no default block in `content_above`.
   */
  private const BLOCK_REGION = 'content_above';

  /**
   * The permissions needed to reach the block layout and block config forms.
   *
   * @var list<string>
   */
  private const BLOCK_ADMIN_PERMISSIONS = [
    'administer blocks',
    'access administration pages',
  ];

  /**
   * Places an APEX Menu block for the main menu with the given settings.
   *
   * @param array<string, mixed> $settings
   *   Plugin setting overrides, e.g. `['menu__type' => 'mega']`. Anything
   *   omitted keeps the plugin's own default.
   */
  protected function placeMenuBlock(array $settings = []): void {
    // `block__title_tag` is not a plugin setting: apex_block keeps it as a
    // third-party setting on the block entity and its preprocess hands it to
    // the template, but only while the title visibility feature is on.
    $tag = $settings['block__title_tag'] ?? NULL;
    unset($settings['block__title_tag']);
    $block = $this->drupalPlaceBlock('apex_menu_block:main', $settings + [
      'id' => self::BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => self::BLOCK_REGION,
      'label' => 'Test menu',
      'label_display' => FALSE,
    ]);
    if ($tag !== NULL) {
      $block->setThirdPartySetting('apex_block', 'block__title_tag', $tag);
      $block->save();
      $this->config('apex_theme.settings')
        ->set('block__title_visibility_on', TRUE)
        ->save();
      $this->rebuildAll();
    }
  }

  /**
   * Places a second APEX Menu block on the same `main` menu.
   *
   * Apex_theme ships main navigation and the off-canvas sidebar both on
   * `main`; output published per menu name rather than per block collides
   * only with two on the page.
   *
   * @param array<string, mixed> $settings
   *   Plugin setting overrides for the second block.
   */
  protected function placeSecondMenuBlock(array $settings = []): void {
    $this->drupalPlaceBlock('apex_menu_block:main', $settings + [
      'id' => self::SECOND_BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => self::BLOCK_REGION,
      'label' => 'Second test menu',
      'label_display' => FALSE,
    ]);
  }

  /**
   * Reads a data attribute off one placed block's wrapper.
   *
   * @param string $blockId
   *   The block entity ID, self::BLOCK_ID or self::SECOND_BLOCK_ID.
   * @param string $attribute
   *   The attribute name, e.g. 'data-animation-speed-large'.
   *
   * @return string
   *   The attribute value, or an empty string when it is absent.
   */
  protected function navAttributeOf(
    string $blockId,
    string $attribute,
  ): string {
    $selector = '#block-' . str_replace('_', '-', $blockId);
    $nav = $this->getSession()->getPage()->find('css', $selector);
    self::assertNotNull($nav, "The {$blockId} block was rendered.");

    return (string) $nav->getAttribute($attribute);
  }

  /**
   * Rewrites the placed block's plugin settings in place.
   *
   * ::placeMenuBlock() can be called once per test (the block ID is fixed), so
   * comparing two configurations of the same block goes through here.
   *
   * @param array<string, mixed> $settings
   *   Setting overrides merged over what the block currently stores.
   */
  protected function reconfigureMenuBlock(array $settings): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);
    self::assertNotNull($block, 'The test block exists.');
    $block->set('settings', $settings + $block->get('settings'));
    $block->save();
  }

  /**
   * Creates a three-level tree of links in the main menu.
   *
   * `menu__level` starts the render at a depth and `menu__depth` counts from
   * there, so a flat menu would hide both. The first link routes to
   * `/user/login` so the first-link-as-image partial has a URL to print.
   */
  protected function createMenuTree(): void {
    $parent = MenuLinkContent::create([
      'title' => 'Level one',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/login'],
      'weight' => 0,
      'expanded' => TRUE,
    ]);
    $parent->save();

    $child = MenuLinkContent::create([
      'title' => 'Level two',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/password'],
      'parent' => $parent->getPluginId(),
      'weight' => 0,
      'expanded' => TRUE,
    ]);
    $child->save();

    $grandchild = MenuLinkContent::create([
      'title' => 'Level three',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/register'],
      'parent' => $child->getPluginId(),
      'weight' => 0,
    ]);
    $grandchild->save();

    $sibling = MenuLinkContent::create([
      'title' => 'Sibling one',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/register'],
      'weight' => 10,
    ]);
    $sibling->save();
  }

  /**
   * Deletes the four apex_menu blocks apex_theme ships.
   *
   * For tests that count this module's assets or assert a page-wide negative,
   * where the theme's placements would attach their own libraries.
   */
  protected function removeThemeMenuBlocks(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    foreach (self::THEME_BLOCK_IDS as $id) {
      $block = $storage->load($id);
      if ($block !== NULL) {
        $block->delete();
      }
    }
  }

  /**
   * Whether this fixture's block rendered anything on the current page.
   *
   * @return bool
   *   TRUE when the block wrapper is on the page.
   */
  protected function menuBlockIsPresent(): bool {
    return $this->getSession()->getPage()
      ->find('css', self::SCOPE) !== NULL;
  }

  /**
   * The `<nav>` wrapper this fixture's block rendered.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The block wrapper element.
   */
  protected function menuNav(): NodeElement {
    $node = $this->getSession()->getPage()->find('css', self::SCOPE);
    self::assertNotNull($node, 'The APEX menu block was rendered.');

    return $node;
  }

  /**
   * The block title element the `<nav>`'s `aria-labelledby` points at.
   *
   * Resolved by ID because the tag is configurable (`block__title_tag`,
   * div/h1-h6).
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The title element.
   */
  protected function menuTitleElement(): NodeElement {
    $id = (string) $this->menuNav()->getAttribute('aria-labelledby');
    self::assertNotSame('', $id, 'The nav carries aria-labelledby.');
    $title = $this->getSession()->getPage()->find('css', '#' . $id);
    self::assertNotNull(
      $title,
      'The element aria-labelledby names must exist for the reference to be '
      . 'valid.',
    );

    return $title;
  }

  /**
   * The classes on this fixture's block wrapper, in document order.
   *
   * @return list<string>
   *   Class names.
   */
  protected function navClasses(): array {
    $classes = preg_split(
      '/\s+/',
      trim((string) $this->menuNav()->getAttribute('class')),
    );

    return $classes === FALSE ? [] : array_values(array_filter($classes));
  }

  /**
   * The classes on the wrapper that are apex-menu modifiers.
   *
   * @return list<string>
   *   Class names beginning `apex-menu--`.
   */
  protected function navModifierClasses(): array {
    return array_values(array_filter(
      $this->navClasses(),
      static fn (string $class): bool => str_starts_with($class, 'apex-menu--'),
    ));
  }

  /**
   * Reads a custom property off the wrapper's inline style attribute.
   *
   * @param string $property
   *   The custom property name, e.g. '--apex-menu-font-size'.
   *
   * @return string
   *   The declared value, or an empty string when the property is absent.
   */
  protected function navStyleProperty(string $property): string {
    $style = (string) $this->menuNav()->getAttribute('style');
    $pattern = '/' . preg_quote($property, '/') . '\s*:\s*([^;]+)/';

    return preg_match($pattern, $style, $matches) === 1
      ? trim($matches[1])
      : '';
  }

  /**
   * Every asset URL on the current page that belongs to this module.
   *
   * Covers scripts as well as stylesheets: `basic` is CSS-only, and the
   * keyboard and debug libraries are mostly JS.
   *
   * @return list<string>
   *   Matching URLs, in document order.
   */
  protected function menuAssets(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $node) {
      $urls[] = (string) $node->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $node) {
      $urls[] = (string) $node->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, '/apex_menu/'),
    ));
  }

  /**
   * How many of this module's assets on the page match a path fragment.
   *
   * @param string $fragment
   *   A path fragment, e.g. 'apex-menu-standard-768.css'.
   *
   * @return int
   *   The number of matching asset URLs.
   */
  protected function countMenuAssets(string $fragment): int {
    return count(array_filter(
      $this->menuAssets(),
      static fn (string $url): bool => str_contains($url, $fragment),
    ));
  }

  /**
   * The `apexMenu` branch of drupalSettings on the current page.
   *
   * @return array<string, mixed>
   *   The settings this module published, or an empty array.
   */
  protected function apexMenuSettings(): array {
    $settings = $this->getDrupalSettings();

    return is_array($settings['apexMenu'] ?? NULL)
      ? $settings['apexMenu']
      : [];
  }

  /**
   * Logs in a block administrator.
   */
  protected function loginAsBlockAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
  }

  /**
   * The configure form path for the placed block.
   *
   * @return string
   *   The route path.
   */
  protected function blockConfigureUrl(): string {
    return 'admin/structure/block/manage/' . self::BLOCK_ID;
  }

  /**
   * Reads the placed block's plugin settings back from storage.
   *
   * A form submit happens in the child site's request, so an object loaded
   * earlier would answer with pre-submit values; reads after a submit go
   * through here.
   *
   * @return array<string, mixed>
   *   The block plugin's stored settings.
   */
  protected function storedBlockSettings(): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);
    self::assertNotNull($block, 'The test block still exists.');

    return $block->get('settings');
  }

  /**
   * Reads one apex_menu block's stored plugin settings.
   *
   * @param string $id
   *   The block entity ID.
   *
   * @return array<string, mixed>
   *   The block plugin's stored settings.
   */
  protected function storedSettingsOf(string $id): array {
    $block = $this->container->get('entity_type.manager')
      ->getStorage('block')
      ->load($id);
    self::assertNotNull($block, "The {$id} block exists.");

    return $block->get('settings');
  }

  /**
   * The browser field name of a dimension field's value input.
   *
   * @param string $element
   *   The form element key, e.g. 'font_size_dimension'.
   * @param string $name
   *   The config key, e.g. 'menu__style_font_size'.
   *
   * @return string
   *   The posted field name.
   */
  protected function dimensionValueField(
    string $element,
    string $name,
  ): string {
    return 'settings[menu_style][dimensions][dimensions_row]'
      . '[' . $element . '][inputs][' . $name . ']';
  }

  /**
   * The browser field name of a dimension field's unit select.
   *
   * @param string $element
   *   The form element key, e.g. 'font_size_dimension'.
   * @param string $name
   *   The config key, e.g. 'menu__style_font_size'.
   *
   * @return string
   *   The posted field name.
   */
  protected function dimensionUnitField(
    string $element,
    string $name,
  ): string {
    return $this->dimensionValueField($element, $name . '_unit');
  }

  /**
   * The browser field name of a color field.
   *
   * @param string $name
   *   The config key, e.g. 'menu__style_text_color'.
   *
   * @return string
   *   The posted field name.
   */
  protected function colorField(string $name): string {
    return 'settings[menu_style][colors][colors_row][' . $name . ']';
  }

}
