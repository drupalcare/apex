<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Functional;

use Drupal\apex_tabs\ApexTabsDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_tabs\Traits\ApexTabsDeclarationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: three settings that become classes and CSS files.
 *
 * `apex_tabs` ships no JavaScript and no markup: two preprocess hooks hand
 * variables to two `apex_theme` templates, so the whole product is observable
 * in the server's HTML.
 *
 * 1. The stored value is half of a library name.
 *    `menu-local-tasks.html.twig` calls `attach_library('apex_tabs/' ~ style)`,
 *    loads the secondary style only when a secondary row is rendered and its
 *    style differs from the primary, and the alignment library only when the
 *    alignment is not the default. That is a performance contract (one style's
 *    CSS per page, not eight), asserted by the stylesheets the page links.
 * 2. `detectTabType()` runs per link and colors a tab. Its eleven types drive
 *    the `apex-style-tabs__item--*` class and the SVG icon. Route-name
 *    matching comes first and a path fallback second; `/user/login` exercises
 *    three types only the route branch reaches, because `user.pass`'s path
 *    (`/user/password`) matches none of the generic path patterns.
 *
 * Both hooks guard on `isApexTheme()`, and an imported style name reaches the
 * class attribute and library call only through the
 * `ApexTabsDefaults::keyword()` allowlist (see
 * `testAnImportedStyleNameIsRefusedBeforeItReachesTheClassAttribute()`).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_tabs')]
#[RunTestsInSeparateProcesses]
final class TabsRenderTest extends ApexThemeBrowserTestBase {

  use ApexTabsDeclarationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_tabs', 'block'];

  /**
   * A path that renders primary local tasks for an anonymous visitor.
   *
   * The three tabs here — Log in, Create new account, Reset your password —
   * are the three tab types `detectTabType()` checks *before* its generic
   * patterns, so this one path exercises the route branch's precedence rules.
   */
  private const TABBED_PATH = 'user/login';

  /**
   * The primary tab list apex_theme renders.
   */
  private const PRIMARY_TABS = 'ul.tabs.primary';

  /**
   * The secondary tab list apex_theme renders.
   */
  private const SECONDARY_TABS = 'ul.tabs.secondary';

  /**
   * A path that renders a secondary local task row as well as a primary one.
   *
   * Core's theme settings page: `system.theme_settings` is a primary tab of
   * `system.themes_page`, with `system.theme_settings_global` and the
   * ThemeLocalTask deriver as secondary tasks (`system.links.task.yml:12-30`).
   * It needs an authenticated user, but it is the only stock page rendering
   * both rows, and admin pages render in apex_theme because core ships
   * `system.theme` with an empty `admin` key.
   */
  private const SECONDARY_TABBED_PATH = 'admin/appearance/settings';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Registration open, so the user.register tab is deterministic.
    $this->config('user.settings')->set('register', 'visitors')->save();
    $this->rebuildAll();
  }

  /**
   * The default style becomes a class and loads exactly its own CSS.
   *
   * `base` arrives as a dependency of the style library, so seeing it proves
   * the dependency edge as well as the attachment.
   */
  public function testTheDefaultStyleBecomesAClassAndLoadsItsCss(): void {
    $this->drupalGet(self::TABBED_PATH);

    $this->assertSession()->elementExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--default',
    );
    $this->assertStyleSheetLoaded('apex-tabs-default.css');
    $this->assertStyleSheetLoaded('apex-tabs-base.css');
    $this->assertStyleSheetNotLoaded('apex-tabs-align.css');
  }

  /**
   * A chosen style replaces both the class and the stylesheet.
   *
   * The negative half matters more: loading the chosen style while still
   * loading the default would look correct and double the CSS on every page
   * with tabs.
   *
   * Both settings are moved: changing only the primary leaves the secondary on
   * `default`, which the template correctly loads, so "the default CSS is
   * gone" means something only once nothing asks for it.
   */
  public function testAChosenStyleReplacesTheDefaultClassAndCss(): void {
    $this->setTabsSettings([
      ['tabs__style_value', 'pills'],
      ['tabs__secondary_style_value', 'pills'],
    ]);

    $this->drupalGet(self::TABBED_PATH);

    $this->assertSession()->elementExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--pills',
    );
    $this->assertSession()->elementNotExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--default',
    );
    $this->assertStyleSheetLoaded('apex-tabs-pills.css');
    $this->assertStyleSheetNotLoaded('apex-tabs-default.css');
  }

  /**
   * The secondary style's CSS loads only where a secondary row is rendered.
   *
   * `menu-local-tasks.html.twig` attaches the secondary library only when a
   * secondary row renders (`{% if secondary and ... != ... %}`). A page with
   * primary tabs only, such as `/user/login`, must not link a stylesheet for a
   * `<ul class="tabs secondary">` that never renders.
   *
   * An absent stylesheet is the same observation whether the guard worked or
   * the library never attaches, so there is a control: the identical settings
   * load `neon` on a page that renders a secondary row.
   *
   * The condition's `!=` half is not observable in markup and is not pinned:
   * `AttachedAssets::setLibraries()` runs `array_unique()` on the collected
   * list (`AttachedAssets.php:53`), so a second attach of `apex_tabs/pills`
   * collapses before any asset resolves. The final step is therefore an
   * outcome assertion (equal settings style both rows from one stylesheet),
   * not a control.
   */
  public function testTheSecondaryStyleCssLoadsOnlyWhereASecondaryRowIsRendered(): void {
    $this->setTabsSettings([
      ['tabs__style_value', 'pills'],
      ['tabs__secondary_style_value', 'neon'],
    ]);

    // A page with primary tabs only; `neon` must not load for a row that
    // never renders.
    $this->drupalGet(self::TABBED_PATH);
    $assert = $this->assertSession();
    $assert->elementExists('css', self::PRIMARY_TABS);
    $assert->elementNotExists('css', self::SECONDARY_TABS);
    $this->assertStyleSheetLoaded('apex-tabs-pills.css');
    $this->assertStyleSheetNotLoaded('apex-tabs-neon.css');

    // The state a site builder reaches: primary changed, secondary left at
    // `default`, which must not load a second stylesheet on a primary-only
    // page.
    $this->setTabsSettings([['tabs__secondary_style_value', 'default']]);
    $this->drupalGet(self::TABBED_PATH);
    $this->assertStyleSheetLoaded('apex-tabs-pills.css');
    $this->assertStyleSheetNotLoaded('apex-tabs-default.css');

    // Control: the same differing pair on a page that renders a secondary row,
    // or "neon is absent" would also be true of a library that never attaches.
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->setTabsSettings([['tabs__secondary_style_value', 'neon']]);
    $this->drupalGet(self::SECONDARY_TABBED_PATH);
    $assert->elementExists('css', self::SECONDARY_TABS . '.apex-tabs--neon');
    $this->assertStyleSheetLoaded('apex-tabs-pills.css');
    $this->assertStyleSheetLoaded('apex-tabs-neon.css');

    // Outcome, not a control: stays green with or without the template's `!=`
    // half, because core deduplicates the list.
    $this->setTabsSettings([['tabs__secondary_style_value', 'pills']]);
    $this->drupalGet(self::SECONDARY_TABBED_PATH);
    $assert->elementExists('css', self::SECONDARY_TABS . '.apex-tabs--pills');
    $this->assertStyleSheetLoaded('apex-tabs-pills.css');
    $this->assertStyleSheetNotLoaded('apex-tabs-neon.css');
  }

  /**
   * Alignment adds one modifier to both lists, and only when it is not start.
   *
   * `start` is the browser's own behavior, so the hook emits nothing for it
   * and the alignment stylesheet never loads. The modifier is the same class
   * on primary and secondary.
   */
  public function testAlignmentAddsAModifierOnlyWhenItIsNotTheDefault(): void {
    $this->setTabsSettings([['tabs__align_value', 'end']]);
    $this->drupalGet(self::TABBED_PATH);
    $this->assertSession()->elementExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--align-end',
    );
    $this->assertStyleSheetLoaded('apex-tabs-align.css');

    $this->setTabsSettings([['tabs__align_value', 'start']]);
    $this->drupalGet(self::TABBED_PATH);
    $this->assertSession()->elementNotExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--align-start',
    );
    $this->assertStyleSheetNotLoaded('apex-tabs-align.css');
  }

  /**
   * Each local task carries the type detected from its own route.
   *
   * The three user-authentication types are checked before every generic
   * pattern in `detectTabType()`: `user.pass` would fall through to the path
   * branch, where `/user/password` matches nothing, and `user.register`
   * contains none of the generic substrings.
   */
  public function testEachLocalTaskCarriesItsDetectedType(): void {
    $this->drupalGet(self::TABBED_PATH);

    $assert = $this->assertSession();
    foreach (['login', 'register', 'reset-password'] as $type) {
      $assert->elementExists(
        'css',
        self::PRIMARY_TABS . ' li.apex-style-tabs__item--' . $type,
      );
    }
    // Every typed item also gets the shared item class the styles hang on.
    $this->assertCount(
      3,
      $this->getSession()->getPage()->findAll(
        'css',
        self::PRIMARY_TABS . ' li.apex-style-tabs__item',
      ),
    );
  }

  /**
   * The canonical and edit tabs of an entity are typed too.
   *
   * `entity.user.canonical` and `entity.user.edit_form` reach the generic
   * `.canonical` / `.edit` patterns every content entity's tabs go through.
   */
  public function testTheViewAndEditTabsOfAnEntityAreTyped(): void {
    $account = $this->drupalCreateUser();
    $this->drupalLogin($account);

    $this->drupalGet('user/' . $account->id());

    $assert = $this->assertSession();
    $assert->elementExists(
      'css',
      self::PRIMARY_TABS . ' li.apex-style-tabs__item--view',
    );
    $assert->elementExists(
      'css',
      self::PRIMARY_TABS . ' li.apex-style-tabs__item--edit',
    );
  }

  /**
   * Changing the setting changes the next render.
   *
   * `preprocessMenuLocalTasks()` is the only place the theme-settings cache
   * tag is declared for these variables; without it the tab list keeps its old
   * class and stylesheet until an unrelated cache clear. The assertions above
   * all start from a cold cache and cannot see that.
   */
  public function testChangingTheStyleInvalidatesTheRenderedTabs(): void {
    $this->drupalGet(self::TABBED_PATH);
    $this->assertSession()->elementExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--default',
    );

    // Saved the way the settings form saves it, with no cache rebuild.
    $this->config('apex_theme.settings')
      ->set('tabs__style_value', 'boxed')
      ->save();

    $this->drupalGet(self::TABBED_PATH);
    $this->assertSession()->elementExists(
      'css',
      self::PRIMARY_TABS . '.apex-tabs--boxed',
    );
    $this->assertStyleSheetLoaded('apex-tabs-boxed.css');
  }

  /**
   * No APEX classes appear under a non-APEX theme.
   *
   * Both hooks check `isApexTheme()`; markup is correct either way, so this
   * asserts the observable outcome.
   */
  public function testNoApexClassesAppearUnderANonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet(self::TABBED_PATH);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', '[class*="apex-tabs--"]');
    $assert->elementNotExists('css', '[class*="apex-style-tabs__item"]');
  }

  /**
   * An imported style name is REFUSED before it can reach the class attribute.
   *
   * The schema's `Choice` constraint never runs on `drush config:set`, so an
   * imported value would otherwise reach `apex-tabs--<value>` and
   * `attach_library('apex_tabs/<value>')`. Twig escapes the class, but the
   * library call would silently attach nothing.
   * `ApexTabsHooks::preprocessMenuLocalTasks()` resolves the keyword through
   * the `ApexTabsDefaults::keyword()` allowlist, so an unrecognized value
   * becomes `default` and never reaches the attribute in any form. Every
   * other method here asks for a legal value.
   *
   * A legal case is asserted as the control: a `keyword()` returning `default`
   * for everything would pass every other assertion.
   */
  public function testAnImportedStyleNameIsRefusedBeforeItReachesTheClassAttribute(): void {
    $payload = 'x" onmouseover="apexTabsProbe()';
    $this->setTabsSettings([['tabs__style_value', $payload]]);

    $this->drupalGet(self::TABBED_PATH);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementExists('css', self::PRIMARY_TABS);

    // Absent, not merely escaped: neither the break-out nor the payload's
    // identifier survives the allowlist.
    $assert->responseNotContains('onmouseover="apexTabsProbe()');
    $assert->responseNotContains('apexTabsProbe()');
    $assert->elementNotExists('css', '[class*="onmouseover"]');

    // It resolves to the canonical default, not a library that cannot exist.
    $assert->elementExists('css', '.apex-tabs--' . ApexTabsDefaults::STYLE);

    // Control: a legal member survives, so refusing everything cannot pass.
    $this->setTabsSettings([['tabs__style_value', 'neon']]);
    $this->drupalGet(self::TABBED_PATH);
    $assert->elementExists('css', '.apex-tabs--neon');
    $assert->elementNotExists('css', '.apex-tabs--' . ApexTabsDefaults::STYLE);
  }

  /**
   * Writes theme settings the way the settings form does.
   *
   * Takes pairs rather than a keyed map: the recursive-domain-guard sniff
   * fires on `$key => $value`, and a guard over a call-site literal would be
   * dead.
   *
   * @param list<array{string, string}> $settings
   *   Setting name / value pairs.
   */
  private function setTabsSettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();
  }

  /**
   * Asserts the page links a stylesheet whose path contains a file name.
   *
   * @param string $fileName
   *   The CSS file name.
   */
  private function assertStyleSheetLoaded(string $fileName): void {
    $this->assertNotEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="' . $fileName . '"]',
      ),
      sprintf('%s was not loaded.', $fileName),
    );
  }

  /**
   * Asserts the page links no stylesheet containing a file name.
   *
   * @param string $fileName
   *   The CSS file name.
   */
  private function assertStyleSheetNotLoaded(string $fileName): void {
    $this->assertEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="' . $fileName . '"]',
      ),
      sprintf('%s was loaded when nothing should have asked for it.', $fileName),
    );
  }

}
