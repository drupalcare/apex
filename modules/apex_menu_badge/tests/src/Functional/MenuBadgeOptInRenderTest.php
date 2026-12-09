<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Functional;

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\apex_menu_badge\Traits\StatesSelectorAssertionTrait;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The per-menu opt-in: the toggle that writes it, and what it changes on a page.
 *
 * Not a feature toggle: turning a menu off hides its badges without deleting
 * them, because a badge is per-link editor content that no config export can
 * restore. Pinned here: the write (menu_edit_form -> enabled_menus), the read
 * (preprocess_menu -> the <li> classes) and that the data survives the round
 * trip.
 *
 * A plain BrowserTestBase under stark: preprocess_menu runs for core's own
 * menu.html.twig, and stark proves the injection is not theme-dependent.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class MenuBadgeOptInRenderTest extends BrowserTestBase {

  use StatesSelectorAssertionTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['block', 'menu_ui', 'apex_menu_badge'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The badged link placed in the main menu.
   */
  private MenuLinkContent $link;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalPlaceBlock(
      'system_menu_block:main',
      ['region' => 'content'],
    );

    $this->link = MenuLinkContent::create([
      'title' => 'Badged link',
      'menu_name' => 'main',
      'link' => [
        'uri' => 'internal:/user/login',
        'options' => ['apex_badge' => ['type' => 'new']],
      ],
    ]);
    $this->link->save();
  }

  /**
   * The menu edit form carries the opt-in, and writing it both ways works.
   *
   * The checkbox is added by a form alter and saved by a string-named submit
   * handler in the .module file, which no unit test can follow end to end.
   */
  public function testTheMenuEditFormWritesTheOptInBothWays(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser(['administer menu']));

    $this->drupalGet('admin/structure/menu/manage/main');
    $assert->statusCodeEquals(200);
    $assert->fieldExists('apex_menu_badge_enabled');
    $assert->checkboxNotChecked('apex_menu_badge_enabled');

    $this->submitForm(['apex_menu_badge_enabled' => TRUE], 'Save');
    self::assertSame(['main'], $this->enabledMenus());

    $this->drupalGet('admin/structure/menu/manage/main');
    $assert->checkboxChecked('apex_menu_badge_enabled');

    $this->submitForm(['apex_menu_badge_enabled' => FALSE], 'Save');
    self::assertSame([], $this->enabledMenus());
  }

  /**
   * Badges reach the markup only for an opted-in menu, and survive opting out.
   *
   * The classes are what stark can show: preprocess_menu stamps the two
   * modifier classes onto the <li>, which render in any theme.
   */
  public function testBadgeClassesFollowTheOptInWithoutLosingTheBadge(): void {
    $assert = $this->assertSession();

    // Off by default: the module is config-inert until a menu is opted in.
    $this->drupalGet('user/login');
    $assert->statusCodeEquals(200);
    $assert->linkExists('Badged link');
    $assert->responseNotContains('menu__item--has-badge');

    $this->setEnabledMenus(['main']);
    $this->drupalGet('user/login');
    $assert->responseContains('menu__item--has-badge');
    $assert->responseContains('menu__item--badge-new');

    // Opting out hides the badge without deleting the editor content.
    $this->setEnabledMenus([]);
    $this->drupalGet('user/login');
    $assert->responseNotContains('menu__item--has-badge');
    self::assertSame(
      ['type' => 'new'],
      $this->storedBadge(),
    );

    $this->setEnabledMenus(['main']);
    $this->drupalGet('user/login');
    $assert->responseContains('menu__item--badge-new');
  }

  /**
   * An expired badge is not rendered, even on an opted-in menu.
   *
   * Expiry changes what the page says without anyone editing anything, so it
   * is worth seeing on a real response.
   */
  public function testAnExpiredBadgeIsNotRendered(): void {
    $assert = $this->assertSession();
    $this->setEnabledMenus(['main']);

    $this->setStoredBadge([
      'type' => 'new',
      'expires_date' => '2000-01-01',
      'expires_time' => '00:01',
    ]);
    $this->drupalGet('user/login');
    $assert->statusCodeEquals(200);
    $assert->linkExists('Badged link');
    $assert->responseNotContains('menu__item--has-badge');

    // A future expiry is not an expiry yet.
    $this->setStoredBadge([
      'type' => 'sale',
      'expires_date' => '2999-01-01',
    ]);
    $this->drupalGet('user/login');
    $assert->responseContains('menu__item--badge-sale');
  }

  /**
   * The badge fields on a menu link are gated by selectors that resolve.
   *
   * The four `#states` dependencies must name `badge_settings[...]`, not the
   * form ID as a prefix, or the style, text size and color fields show with no
   * badge chosen. See StatesSelectorAssertionTrait. The fields exist only
   * because the menu is opted in, so both are asserted together.
   */
  public function testEveryStatesSelectorNamesAFieldTheLinkFormBuilds(): void {
    $assert = $this->assertSession();
    $this->setEnabledMenus(['main']);
    // 'link to any page' as well as 'administer menu': without it core checks
    // access to the link's own target before allowing the edit form
    // (MenuLinkContentAccessControlHandler::checkAccess(), 'update'), and this
    // fixture points at /user/login, which an authenticated user may not view.
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'link to any page',
    ]));

    $this->drupalGet('admin/structure/menu/item/' . $this->link->id() . '/edit');
    $assert->statusCodeEquals(200);
    $assert->fieldExists('badge_settings[row_1][type]');
    $assert->fieldExists('badge_settings[row_2][style]');

    // custom_text, the row_2 container, text_size and text_color.
    $this->assertStatesSelectorsResolve(4);
  }

  /**
   * Both badge colors are the suite's shared color field, guard included.
   *
   * They come from `apex.form.color_field_builder`, whose
   * `#element_validate` refuses a bad value on the form (rather than the
   * normalizer silently dropping it) and normalizes the shorthand forms core
   * accepts.
   */
  public function testBadgeColorsAreTheSharedColorField(): void {
    $assert = $this->assertSession();
    $this->setEnabledMenus(['main']);
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'link to any page',
    ]));
    $editPath = 'admin/structure/menu/item/' . $this->link->id() . '/edit';

    $this->drupalGet($editPath);
    $assert->statusCodeEquals(200);
    foreach (['bg_color', 'text_color'] as $key) {
      $input = $assert->elementExists(
        'css',
        'input[name="badge_settings[row_2][' . $key . ']"]',
      );
      self::assertStringContainsString(
        'apex-color-input',
        (string) $input->getAttribute('class'),
        "$key is built by the shared color field builder.",
      );
    }

    // Refused on the form, not silently dropped after it.
    $this->submitForm([
      'badge_settings[row_1][type]' => 'new',
      'badge_settings[row_2][bg_color]' => 'red;x',
    ], 'Save');
    $assert->pageTextContains('must be a six-digit hex color');
    self::assertSame('', (string) ($this->storedBadge()['bg_color'] ?? ''));

    // A shorthand core accepts is normalized to the one stored form.
    $this->drupalGet($editPath);
    $this->submitForm([
      'badge_settings[row_1][type]' => 'new',
      'badge_settings[row_2][bg_color]' => '#abc',
    ], 'Save');
    $assert->pageTextNotContains('must be a six-digit hex color');
    self::assertSame(
      '#aabbcc',
      strtolower((string) ($this->storedBadge()['bg_color'] ?? '')),
    );
  }

  /**
   * Returns the opted-in menus as a list.
   *
   * @return list<string>
   *   Menu machine names from apex_menu_badge.settings:enabled_menus.
   */
  private function enabledMenus(): array {
    return array_values(
      (array) $this->config('apex_menu_badge.settings')->get('enabled_menus'),
    );
  }

  /**
   * Sets the opted-in menus.
   *
   * @param list<string> $menus
   *   Menu machine names.
   */
  private function setEnabledMenus(array $menus): void {
    $this->config('apex_menu_badge.settings')
      ->set('enabled_menus', $menus)
      ->save();
    // Nothing is invalidated by hand, which is an assertion in itself:
    // ::preprocessMenu() merges this config's cache tags before its early
    // return, so a menu cached while opted out learns about being opted in.
  }

  /**
   * Returns the badge payload stored on the link.
   *
   * @return array<string, mixed>
   *   The `apex_badge` option array.
   */
  private function storedBadge(): array {
    $link = MenuLinkContent::load((int) $this->link->id());
    self::assertInstanceOf(MenuLinkContent::class, $link);
    $item = $link->get('link')->first();
    self::assertNotNull($item);

    return $item->getValue()['options']['apex_badge'] ?? [];
  }

  /**
   * Overwrites the badge payload stored on the link.
   *
   * @param array<string, scalar> $badge
   *   The `apex_badge` option array to store.
   */
  private function setStoredBadge(array $badge): void {
    $this->link->set('link', [
      'uri' => 'internal:/user/login',
      'options' => ['apex_badge' => $badge],
    ])->save();
  }

}
