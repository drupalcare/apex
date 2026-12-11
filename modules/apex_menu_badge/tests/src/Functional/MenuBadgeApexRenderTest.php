<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Functional;

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The opt-in on the path that renders: an APEX menu block.
 *
 * MenuBadgeOptInRenderTest covers the opt-in on core's `menu.html.twig` under
 * stark via `hook_preprocess_menu()`; the two menu paths are different code.
 * On the APEX path `apex_menu`'s `MenuItemProcessor` builds the payload and
 * `MenuItemPropsBuilder` snapshots each item into `item.props` by value in the
 * same pass, so the opt-in must gate the badge there too.
 *
 * Assertions are made against what rendered inside a placed `apex_menu_block`
 * (as in MenuIconRenderTest), since a hook's return value cannot say which of
 * two writers the page showed.
 *
 * Anonymous is the reading user: the link points at `/user/login`, an
 * anonymous-only route, so a logged-in admin gets an empty tree. This class
 * never logs in.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class MenuBadgeApexRenderTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu_badge', 'menu_link_content'];

  /**
   * The block entity ID used by every placement here.
   */
  private const BLOCK_ID = 'apex_menu_badge_test';

  /**
   * The CSS scope every render assertion is made inside.
   *
   * Required: apex_theme ships four `apex_menu_block` placements and two
   * render the same `main` menu, so an unscoped `.apex-menu__badge` would
   * match the theme's copy.
   */
  private const SCOPE = '#block-apex-menu-badge-test';

  /**
   * The config object holding the per-menu opt-in list.
   */
  private const SETTINGS = 'apex_menu_badge.settings';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createBadgedLink(['type' => 'sale', 'style' => 'pill']);
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => self::BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => 'content_above',
      'label' => 'Badge test menu',
      'label_display' => FALSE,
    ]);
  }

  /**
   * A badge on an opted-in menu reaches the page, with its classes.
   *
   * `menu-badge.css` scopes its item-layout rules to
   * `.apex-menu__item--has-badge`, and the wrapper class
   * (`apex-menu--has-badges`) comes from a second pass,
   * `MenuItemProcessor::scanForFeatures()`, called from the block preprocess;
   * both are asserted.
   */
  public function testBadgeRendersOnAnOptedInMenu(): void {
    $this->enableBadgesOn('main');
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    $badges = $this->badgeSpans();
    self::assertCount(1, $badges);
    self::assertStringContainsString('Sale', $badges[0]->getText());
    self::assertContains('apex-menu__item--has-badge', $this->itemClasses());
    self::assertContains('apex-menu--has-badges', $this->wrapperClasses());
  }

  /**
   * The per-menu opt-in gates rendering.
   *
   * `enabled_menus` ships empty (the module is "config-inert on install") and
   * `formMenuEditFormAlter()` documents turning a menu off as hiding its
   * badges without deleting them.
   */
  public function testTheOptInGatesRendering(): void {
    $this->enableBadgesOn();
    $this->drupalGet('user/register');

    self::assertSame([], $this->storedEnabledMenus(), 'No menu is opted in.');
    self::assertCount(
      0,
      $this->badgeSpans(),
      'No badge rendered on a menu that was never opted in.',
    );
    self::assertNotContains(
      'apex-menu__item--has-badge',
      $this->itemClasses(),
    );
    self::assertNotContains('apex-menu--has-badges', $this->wrapperClasses());
  }

  /**
   * The opt-in hides badges without deleting them, and takes effect at once.
   *
   * The complement of ::testTheOptInGatesRendering: the gate is a gate, not a
   * delete, because the data lives on editor-created menu links rather than in
   * this module's config.
   *
   * It is also the cacheability half: every APEX menu render varies by
   * `apex_menu_badge.settings`, and without the tag the opted-out page would
   * persist after re-ticking. No `drupalGet()` below is preceded by a cache
   * clear, on purpose.
   */
  public function testOptingBackInRestoresTheBadge(): void {
    $this->enableBadgesOn();
    $this->drupalGet('user/register');
    self::assertCount(0, $this->badgeSpans());

    $this->enableBadgesOn('main');
    $this->drupalGet('user/register');
    self::assertCount(1, $this->badgeSpans());

    $this->enableBadgesOn();
    $this->drupalGet('user/register');
    self::assertCount(0, $this->badgeSpans());
    self::assertSame(
      ['type' => 'sale', 'style' => 'pill'],
      $this->storedBadge(),
      'Opting out hid the badge without deleting it.',
    );
  }

  /**
   * A second menu is unaffected by the first menu's opt-in.
   *
   * The gate is per menu, so a link with badge data in a menu nobody ticked
   * must render bare even while `main` is showing badges.
   */
  public function testASecondMenuIsUnaffected(): void {
    $this->createBadgedLink(['type' => 'hot'], 'footer');
    $this->drupalPlaceBlock('apex_menu_block:footer', [
      'id' => 'apex_menu_badge_footer',
      'theme' => 'apex_theme',
      'region' => 'content_below',
      'label' => 'Footer test menu',
      'label_display' => FALSE,
    ]);
    $this->enableBadgesOn('main');
    $this->drupalGet('user/register');

    self::assertCount(1, $this->badgeSpans());
    self::assertCount(
      0,
      $this->getSession()->getPage()->findAll(
        'css',
        '#block-apex-menu-badge-footer .apex-menu__badge',
      ),
    );
  }

  /**
   * An expired badge does not render, even on an opted-in menu.
   *
   * Expiry is the one badge property that changes what the page says without
   * anyone editing anything.
   */
  public function testAnExpiredBadgeDoesNotRender(): void {
    $this->enableBadgesOn('main');
    $this->setStoredBadge([
      'type' => 'sale',
      'expires_date' => '2000-01-01',
      'expires_time' => '00:01',
    ]);
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkExists('Badged link');
    self::assertCount(0, $this->badgeSpans());
    self::assertNotContains(
      'apex-menu__item--has-badge',
      $this->itemClasses(),
    );
  }

  /**
   * The item-layout stylesheet is attached when badges render.
   *
   * `menu-badge.css` is attached by ::preprocessApexMenu(), which fires
   * because `apex_menu` gives its four menu-type suggestions a `base hook`.
   * It is named rather than counted because the `apex_menu_badge:badge` SDC
   * carries its own `badge.css` and rides along regardless.
   */
  public function testStylesheetFollowsTheOptIn(): void {
    $this->enableBadgesOn('main');
    $this->drupalGet('user/register');
    self::assertNotSame([], $this->badgeStylesheets());

    $this->removeThemeMenuBlocks();
    $this->enableBadgesOn();
    $this->drupalGet('user/register');
    self::assertSame([], $this->badgeStylesheets());
  }

  /**
   * Creates a menu link carrying an `apex_badge` payload in its link options.
   *
   * Saved directly so the stored shape is exactly what was asked for, as
   * config import, migration and direct saves reach `link.options` without
   * `menu_link_content_presave()`.
   *
   * @param array<string, mixed> $badge
   *   The `apex_badge` option payload.
   * @param string $menuName
   *   The menu machine name.
   */
  private function createBadgedLink(
    array $badge,
    string $menuName = 'main',
  ): void {
    MenuLinkContent::create([
      'title' => 'Badged link',
      'menu_name' => $menuName,
      'link' => [
        'uri' => 'internal:/user/login',
        'options' => ['apex_badge' => $badge],
      ],
      'weight' => 0,
    ])->save();
  }

  /**
   * Overwrites the badge payload stored on the `main` menu's link.
   *
   * @param array<string, scalar> $badge
   *   The `apex_badge` option array to store.
   */
  private function setStoredBadge(array $badge): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content');
    $links = $storage->loadByProperties(['menu_name' => 'main']);
    $link = reset($links);
    self::assertInstanceOf(MenuLinkContent::class, $link);
    $link->set('link', [
      'uri' => 'internal:/user/login',
      'options' => ['apex_badge' => $badge],
    ])->save();
  }

  /**
   * Reads the badge payload stored on the `main` menu's link.
   *
   * @return array<string, mixed>
   *   The `apex_badge` option array.
   */
  private function storedBadge(): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content');
    $storage->resetCache();
    $links = $storage->loadByProperties(['menu_name' => 'main']);
    $link = reset($links);
    self::assertInstanceOf(MenuLinkContent::class, $link);
    $item = $link->get('link')->first();
    self::assertNotNull($item);

    return $item->getValue()['options']['apex_badge'] ?? [];
  }

  /**
   * Opts the named menus in to badges.
   *
   * @param string ...$menuNames
   *   Menu machine names. Pass none to opt every menu back out.
   */
  private function enableBadgesOn(string ...$menuNames): void {
    $this->container->get('config.factory')
      ->getEditable(self::SETTINGS)
      ->set('enabled_menus', array_values($menuNames))
      ->save();
  }

  /**
   * The raw stored value of the opt-in list.
   *
   * @return mixed
   *   Whatever is stored under `enabled_menus`.
   */
  private function storedEnabledMenus(): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset(self::SETTINGS);

    return $factory->get(self::SETTINGS)->get('enabled_menus');
  }

  /**
   * The badge spans this test's block rendered.
   *
   * @return list<\Behat\Mink\Element\NodeElement>
   *   Every `.apex-menu__badge` inside the placed block, in document order.
   */
  private function badgeSpans(): array {
    return $this->getSession()->getPage()
      ->findAll('css', self::SCOPE . ' .apex-menu__badge');
  }

  /**
   * The classes on the menu items this test's block rendered.
   *
   * @return list<string>
   *   Every class on every `li` inside the placed block.
   */
  private function itemClasses(): array {
    $classes = [];
    $items = $this->getSession()->getPage()
      ->findAll('css', self::SCOPE . ' li');

    foreach ($items as $item) {
      $split = preg_split('/\s+/', trim((string) $item->getAttribute('class')));
      if ($split !== FALSE) {
        $classes = array_merge($classes, array_filter($split));
      }
    }

    return array_values($classes);
  }

  /**
   * The classes on this test's block wrapper.
   *
   * @return list<string>
   *   Class names, or an empty list when the block did not render.
   */
  private function wrapperClasses(): array {
    $node = $this->getSession()->getPage()->find('css', self::SCOPE);
    if ($node === NULL) {
      return [];
    }
    $split = preg_split('/\s+/', trim((string) $node->getAttribute('class')));

    return $split === FALSE ? [] : array_values(array_filter($split));
  }

  /**
   * Every `menu-badge.css` link on the current page.
   *
   * @return list<string>
   *   Matching stylesheet URLs.
   */
  private function badgeStylesheets(): array {
    $urls = [];
    foreach (
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"]',
      ) as $node
    ) {
      $urls[] = (string) $node->getAttribute('href');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'menu-badge.css'),
    ));
  }

  /**
   * Deletes the four apex_menu blocks apex_theme ships.
   *
   * For the page-wide absence test: two of the theme's placements render the
   * same `main` menu and would attach the stylesheet.
   */
  private function removeThemeMenuBlocks(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    foreach ([
      'apex_theme_mainnavigation',
      'apex_theme_useraccountmenu',
      'apex_theme_footer_menu',
      'apex_theme_offcanvas',
    ] as $id) {
      $block = $storage->load($id);
      if ($block !== NULL) {
        $block->delete();
      }
    }
  }

}
