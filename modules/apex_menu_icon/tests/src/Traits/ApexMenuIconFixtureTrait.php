<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Traits;

use Behat\Mink\Element\NodeElement;
use Drupal\menu_link_content\Entity\MenuLinkContent;

/**
 * Shared fixture helpers for the two apex_menu_icon Functional classes.
 *
 * This module stores nothing of its own per icon. An icon is five keys inside
 * `link.options['apex_icon']` on a `menu_link_content` entity, and the only
 * config it owns is `apex_menu_icon.settings:enabled_menus` — the per-menu
 * opt-in list. So the fixture's whole job is to (a) put an icon into a link's
 * options the way a real save does, (b) flip the opt-in, and (c) read the
 * rendered `<span class="apex-menu__icon">` back off a page.
 *
 * - The module does not render its own icons; `apex_menu` does. Its
 *   `MenuItemProcessor` asks `MenuIconManager` for the payload via
 *   `MenuIconProviderInterface`, and the `apex_menu:item` SDC includes
 *   `apex_menu_icon:icon`. Render assertions therefore run against a placed
 *   `apex_menu_block`, and ::iconSpans() reads what actually rendered.
 * - Two form paths write the same config key (the menu edit form's checkbox
 *   via `apex_menu_icon_menu_form_submit()`, the settings page via
 *   `SettingsForm::submitForm()`); ::storedEnabledMenus() returns the raw
 *   stored value, keys included, rather than a normalized list.
 * - Anonymous is the reading user: every link points at an anonymous-only
 *   user route, so a logged-in admin gets an empty tree. The form half logs in;
 *   the render half never does.
 *
 * ::createIconLink() takes the icon as an explicit array so a test can store a
 * partial icon (a legacy `size` with no `width`/`height`, or an `apex_icon`
 * with no `svg`), both real shapes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexMenuIconFixtureTrait {

  /**
   * The block entity ID used by every placement here.
   */
  private const BLOCK_ID = 'apex_menu_icon_test';

  /**
   * The CSS scope every render assertion is made inside.
   *
   * Required, not tidiness: apex_theme ships four `apex_menu_block`
   * placements of its own and two of them render the same `main` menu this
   * fixture fills, so an unscoped `.apex-menu__icon` would match the theme's
   * copy of the same link.
   */
  private const SCOPE = '#block-apex-menu-icon-test';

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
   * Apex_theme places no default block in `content_above`, so the placement
   * can never be confused with one of the theme's own.
   */
  private const BLOCK_REGION = 'content_above';

  /**
   * The config object holding the per-menu opt-in list.
   */
  private const SETTINGS = 'apex_menu_icon.settings';

  /**
   * The module's own settings page.
   */
  private const SETTINGS_FORM = 'admin/config/user-interface/apex-menu-icon';

  /**
   * Permissions the menu-link and menu edit forms need.
   *
   * `administer menu` is what opens both `menu_link_content_form` and
   * `menu_edit_form`; `administer themes` is what the module's own settings
   * route requires. An icon is part of how a menu looks, so that route is
   * gated by the theme permission rather than by the general site-config one.
   *
   * `link to any page` is the non-obvious one, and leaving it out costs a
   * flat 403 on every link edit form. `MenuLinkContentAccessControlHandler::
   * checkAccess()` does not stop at `administer menu` for the `update`
   * operation: it then `andIf`s the *target* route's own access unless the
   * account holds `link to any page`. Every link in this fixture points at
   * `/user/login` so the render half can read the menu anonymously — and
   * that route denies authenticated users. Without this permission the
   * fixture's two halves want mutually exclusive links.
   *
   * @var list<string>
   */
  private const MENU_ADMIN_PERMISSIONS = [
    'administer menu',
    'administer themes',
    'access administration pages',
    'link to any page',
  ];

  /**
   * Places an APEX Menu block for the main menu.
   */
  protected function placeIconMenuBlock(): void {
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => self::BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => self::BLOCK_REGION,
      'label' => 'Icon test menu',
      'label_display' => FALSE,
    ]);
  }

  /**
   * Deletes the four apex_menu blocks apex_theme ships.
   *
   * Called by tests that count this module's assets page-wide, where the
   * theme's own placements render the same links and would answer the
   * question for us.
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
   * Creates a menu link carrying an `apex_icon` payload in its link options.
   *
   * The entity is saved directly rather than through the form so the stored
   * shape is exactly what the caller asked for. That is deliberate: the save
   * path sanitizes, and several tests here need to know what the *render*
   * path does with data the save path would never have produced — config
   * import, migration and hand-edited links all reach `link.options` without
   * passing `menu_link_content_presave()`.
   *
   * @param string $title
   *   The link title.
   * @param array<string, mixed> $icon
   *   The `apex_icon` payload, or an empty array for a link with no icon.
   * @param string $menuName
   *   The menu machine name.
   *
   * @return \Drupal\menu_link_content\Entity\MenuLinkContent
   *   The saved link.
   */
  protected function createIconLink(
    string $title,
    array $icon = [],
    string $menuName = 'main',
  ): MenuLinkContent {
    $options = $icon === [] ? [] : ['apex_icon' => $icon];
    $link = MenuLinkContent::create([
      'title' => $title,
      'menu_name' => $menuName,
      'link' => [
        'uri' => 'internal:/user/login',
        'options' => $options,
      ],
      'weight' => 0,
    ]);
    $link->save();

    return $link;
  }

  /**
   * A complete, well-formed icon payload.
   *
   * @param string $position
   *   One of 'before', 'after' or 'replace'.
   *
   * @return array<string, mixed>
   *   An `apex_icon` payload.
   */
  protected function iconPayload(string $position = 'before'): array {
    return [
      'svg' => '<svg viewBox="0 0 16 16"><path d="M0 0h16v16H0z"/></svg>',
      'position' => $position,
      'height' => 24,
      'width' => 32,
      'color' => '#ff0000',
    ];
  }

  /**
   * Opts the named menus in to icons.
   *
   * Writes the list form — `array_values()` — which is what the menu edit
   * form's submit handler produces and what the config-schema `sequence`
   * describes.
   *
   * @param string ...$menuNames
   *   Menu machine names. Pass none to opt every menu back out.
   */
  protected function enableIconsOn(string ...$menuNames): void {
    $this->container->get('config.factory')
      ->getEditable(self::SETTINGS)
      ->set('enabled_menus', array_values($menuNames))
      ->save();
  }

  /**
   * The raw stored value of the opt-in list, keys included.
   *
   * Deliberately not normalized. The two form paths that write this key
   * disagree about whether it is a list or a map, and a helper that called
   * `array_values()` would hide exactly the thing worth measuring.
   *
   * @return mixed
   *   Whatever is stored under `enabled_menus`.
   */
  protected function storedEnabledMenus(): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset(self::SETTINGS);

    return $factory->get(self::SETTINGS)->get('enabled_menus');
  }

  /**
   * The whole stored settings object.
   *
   * @return array<string, mixed>
   *   The raw config values.
   */
  protected function storedIconSettings(): array {
    $factory = $this->container->get('config.factory');
    $factory->reset(self::SETTINGS);

    return $factory->get(self::SETTINGS)->getRawData();
  }

  /**
   * The icon spans this fixture's block rendered.
   *
   * @return list<\Behat\Mink\Element\NodeElement>
   *   Every `.apex-menu__icon` inside the placed block, in document order.
   */
  protected function iconSpans(): array {
    return $this->getSession()->getPage()
      ->findAll('css', self::SCOPE . ' .apex-menu__icon');
  }

  /**
   * The single icon span this fixture's block rendered.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The icon span.
   */
  protected function iconSpan(): NodeElement {
    $spans = $this->iconSpans();
    self::assertCount(1, $spans, 'Exactly one icon rendered.');

    return $spans[0];
  }

  /**
   * The classes on one icon span, in document order.
   *
   * @param \Behat\Mink\Element\NodeElement $span
   *   The icon span.
   *
   * @return list<string>
   *   Class names.
   */
  protected function spanClasses(NodeElement $span): array {
    $classes = preg_split(
      '/\s+/',
      trim((string) $span->getAttribute('class')),
    );

    return $classes === FALSE ? [] : array_values(array_filter($classes));
  }

  /**
   * Reads a custom property back out of an icon span's inline style.
   *
   * The three per-icon overrides reach the page only there: the SDC joins
   * whichever of width/height/color are non-empty into one `style` attribute
   * and omits the attribute entirely when all three are absent.
   *
   * @param \Behat\Mink\Element\NodeElement $span
   *   The icon span.
   * @param string $property
   *   The custom property name, e.g. '--apex-menu-icon-width'.
   *
   * @return string
   *   The declared value, or an empty string when the property is absent.
   */
  protected function spanStyleProperty(
    NodeElement $span,
    string $property,
  ): string {
    $style = (string) $span->getAttribute('style');
    $pattern = '/' . preg_quote($property, '/') . '\s*:\s*([^;]+)/';

    return preg_match($pattern, $style, $matches) === 1
      ? trim($matches[1])
      : '';
  }

  /**
   * The classes on the menu items this fixture's block rendered.
   *
   * @return list<string>
   *   Every class on every `li` inside the placed block.
   */
  protected function itemClasses(): array {
    $classes = [];
    $items = $this->getSession()->getPage()
      ->findAll('css', self::SCOPE . ' li');

    foreach ($items as $item) {
      $split = preg_split(
        '/\s+/',
        trim((string) $item->getAttribute('class')),
      );
      if ($split !== FALSE) {
        $classes = array_merge($classes, array_filter($split));
      }
    }

    return array_values($classes);
  }

  /**
   * Every asset URL on the current page that belongs to this module.
   *
   * @return list<string>
   *   Matching URLs, in document order.
   */
  protected function menuIconAssets(): array {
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
      static fn (string $url): bool => str_contains($url, '/apex_menu_icon/'),
    ));
  }

  /**
   * Reads a link's stored `apex_icon` payload back from storage.
   *
   * A form submit happens in the child site's request; the test runner holds
   * its own entity storage, so an object loaded before the submit would still
   * answer with the pre-submit options. Every read after a submit goes
   * through here.
   *
   * @param int|string $id
   *   The menu_link_content entity ID.
   *
   * @return array<string, mixed>
   *   The stored `apex_icon` payload, or an empty array when absent.
   */
  protected function storedIconOptions(int|string $id): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content');
    $storage->resetCache([$id]);
    $link = $storage->load($id);
    self::assertNotNull($link, 'The menu link still exists.');

    $item = $link->get('link')->first();
    self::assertNotNull($item, 'The link field has a value.');
    $value = $item->getValue();
    $icon = $value['options']['apex_icon'] ?? [];

    return is_array($icon) ? $icon : [];
  }

  /**
   * Logs in a user who can edit menus and reach the settings page.
   */
  protected function loginAsMenuAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::MENU_ADMIN_PERMISSIONS));
  }

  /**
   * The edit form path for a menu link.
   *
   * @param int|string $id
   *   The menu_link_content entity ID.
   *
   * @return string
   *   The route path.
   */
  protected function linkEditUrl(int|string $id): string {
    return 'admin/structure/menu/item/' . $id . '/edit';
  }

  /**
   * The edit form path for a menu.
   *
   * @param string $menuName
   *   The menu machine name.
   *
   * @return string
   *   The route path.
   */
  protected function menuEditUrl(string $menuName = 'main'): string {
    return 'admin/structure/menu/manage/' . $menuName;
  }

  /**
   * The module's own settings form path.
   *
   * @return string
   *   The route path.
   */
  protected function settingsFormUrl(): string {
    return self::SETTINGS_FORM;
  }

}
