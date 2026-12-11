<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Functional;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_style\Traits\ApexStyleFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: settings that become body classes, CSS files and variables.
 *
 * `apex_style` ships one small JavaScript file and no markup, so its whole
 * product is observable in the server's HTML. Proved here:
 *
 * 1. Border styling is scoped CSS in the head, never an inline style:
 *    `RegionStyle::buildBorderCss()` emits `#<container>-container{…}`
 *    properties and `ApexInlineCssInjector` writes them into one `<style>` tag
 *    (the `data-apex-style` attribute this class reads).
 * 2. Every feature stylesheet is conditional, asserted on the `<link>`s the
 *    page emits rather than on the code that decides.
 * 3. The body-class builder is per-toggle and route-aware; the user-ID class
 *    defaults off for privacy.
 *
 * `testEnablingABorderOnTheStockThemeRendersTheOwnerDefaults()` pins that
 * `apex_theme.settings.yml` seeds the owner's border width and style, so a
 * ticked border is visible. It once pinned the opposite (a `0px` / `none`
 * seed), fixed in the theme by f4e38145.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_style')]
#[RunTestsInSeparateProcesses]
final class StyleRenderTest extends ApexThemeBrowserTestBase {

  use ApexStyleFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_style', 'block', 'node'];

  /**
   * A path that is a user-authentication page.
   *
   * Also the front page under the testing profile, so auth-only assertions use
   * a node page as the counterpart, not `<front>`.
   */
  private const AUTH_PATH = 'user/login';

  /**
   * The container whose border settings are reachable in this fixture.
   *
   * `#top-container` and the rest only render once a region inside them holds
   * a block; `content` is the one region `apex_theme` fills by default.
   */
  private const CONTAINER = 'main';

  /**
   * The node the render assertions are made against.
   */
  private ?string $nodePath = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Style probe',
    ]);
    $this->nodePath = 'node/' . $node->id();
  }

  /**
   * A configured border reaches the head as scoped custom properties.
   *
   * Four values in, one `#<container>-container` rule out, read by the
   * component stylesheet. Nothing is written to an element `style` attribute.
   */
  public function testAConfiguredBorderBecomesScopedCssInTheHead(): void {
    $this->setStyleSettings([
      ['style__' . self::CONTAINER . '_border_on', TRUE],
      ['style__' . self::CONTAINER . '_border_width', 3],
      ['style__' . self::CONTAINER . '_border_style', 'dashed'],
      ['style__' . self::CONTAINER . '_border_color', '#336699'],
      ['style__' . self::CONTAINER . '_border_radius', 8],
    ]);

    $this->drupalGet((string) $this->nodePath);

    $css = $this->injectedStyleCss('border');
    $this->assertStringContainsString('#main-container{', $css);
    $this->assertStringContainsString('--apex-region-border-width:3px', $css);
    $this->assertStringContainsString('--apex-region-border-style:dashed', $css);
    $this->assertStringContainsString('--apex-region-border-color:#336699', $css);
    $this->assertStringContainsString('--apex-region-border-radius:8px', $css);
    $this->assertStyleSheetLoaded('apex-region-style.css');
  }

  /**
   * Nothing is injected while no container has its border switched on.
   *
   * Counterpart of the previous test: the gate is the `*_border_on` checkbox
   * alone.
   */
  public function testNoBorderCssExistsWhileNoContainerEnablesOne(): void {
    $this->drupalGet((string) $this->nodePath);

    $this->assertSame('', $this->injectedStyleCss('border'));
    $this->assertStyleSheetNotLoaded('apex-region-style.css');
  }

  /**
   * The stock theme renders a visible border at the owner defaults.
   *
   * Only the gate is flipped; the values stay as `apex_theme.settings.yml`
   * seeded them. INVERTED 2026-10-11: this pinned a `0px` / `none` seed that
   * disagreed with `ApexStyleDefaults`; f4e38145 made the seed the owner
   * default, so the test now pins seed == owner and a visible border.
   */
  public function testEnablingABorderOnTheStockThemeRendersTheOwnerDefaults(): void {
    $settings = $this->config('apex_theme.settings');
    $seededWidth = $settings->get('style__' . self::CONTAINER . '_border_width');
    $seededStyle = $settings->get('style__' . self::CONTAINER . '_border_style');

    $this->setStyleSettings([
      ['style__' . self::CONTAINER . '_border_on', TRUE],
    ]);

    $this->drupalGet((string) $this->nodePath);

    $this->assertSame(
      ApexStyleDefaults::BORDER_WIDTH,
      $seededWidth,
      'apex_theme seeds a border width that is not the owner default.',
    );
    $this->assertSame(
      ApexStyleDefaults::BORDER_STYLE,
      $seededStyle,
      'apex_theme seeds a border style that is not the owner default.',
    );

    $css = $this->injectedStyleCss('border');
    $this->assertStringContainsString(
      '--apex-region-border-width:' . ApexStyleDefaults::BORDER_WIDTH . 'px',
      $css,
    );
    $this->assertStringContainsString(
      '--apex-region-border-style:' . ApexStyleDefaults::BORDER_STYLE,
      $css,
    );
    // Control: the owner default is a border that can be seen.
    $this->assertGreaterThan(0, ApexStyleDefaults::BORDER_WIDTH);
    $this->assertNotSame('none', ApexStyleDefaults::BORDER_STYLE);
  }

  /**
   * An imported border color that is not a color never reaches the CSS.
   *
   * Trust boundary: `#maxlength` and `pattern` are browser-side only, so a
   * value from `drush config:set` or import is sanitized by `RegionStyle` and
   * omitted when NULL, leaving the `var(--r-border)` fallback.
   */
  public function testAnImportedBorderColorIsSanitizedBeforeItReachesCss(): void {
    $this->setStyleSettings([
      ['style__' . self::CONTAINER . '_border_on', TRUE],
      ['style__' . self::CONTAINER . '_border_width', 2],
      ['style__' . self::CONTAINER . '_border_color', 'red;}body{display:none'],
    ]);

    $this->drupalGet((string) $this->nodePath);

    $css = $this->injectedStyleCss('border');
    $this->assertStringNotContainsString('display:none', $css);
    $this->assertStringNotContainsString('--apex-region-border-color:', $css);
    $this->assertStringContainsString(
      'var(--apex-region-border-color,var(--r-border))',
      $css,
      'The composite lost the fallback that makes an omitted color safe.',
    );
  }

  /**
   * The centered-login stylesheet loads on auth pages and nowhere else.
   *
   * `apex_theme` seeds this setting on, so the path is what is tested.
   */
  public function testTheCenteredLoginStylesheetIsScopedToAuthPages(): void {
    $this->drupalGet(self::AUTH_PATH);
    $this->assertStyleSheetLoaded('login-centered.css');

    $this->drupalGet((string) $this->nodePath);
    $this->assertStyleSheetNotLoaded('login-centered.css');
  }

  /**
   * Centered login and sticky navigation render on a site that seeds nothing.
   *
   * Both default to on (`ApexStyleDefaults::LOGIN_CENTERED`, `NAV_STICKY`),
   * but the twelve verticals seed neither key and the default dropper keeps
   * an untouched save from storing them, so an unset key must read as its
   * owner default (rule 34). Asserted before and after an untouched save.
   */
  public function testCenteredLoginAndStickyNavRenderOnASiteThatSeedsNothing(): void {
    $this->assertTrue(ApexStyleDefaults::LOGIN_CENTERED);
    $this->assertTrue(ApexStyleDefaults::NAV_STICKY);
    $this->clearKeysWithPrefix('style__');

    $this->assertCenteredLoginAndStickyNav('before any save');

    $this->loginAsThemeAdmin();
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    $this->drupalLogout();
    // Control: the save stored neither key, so the reads below are defaults.
    $this->assertSame([], array_intersect(
      ['style__login_centered_on', 'style__nav_sticky_on'],
      $this->storedKeysWithPrefix('style__'),
    ));

    $this->assertCenteredLoginAndStickyNav('after an untouched save');
  }

  /**
   * Asserts the centered-login and sticky-nav stylesheets load where expected.
   *
   * @param string $when
   *   When the check runs, for the failure message.
   */
  private function assertCenteredLoginAndStickyNav(string $when): void {
    $this->drupalGet(self::AUTH_PATH);
    $this->assertNotEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="login-centered.css"]',
      ),
      sprintf('The centered login did not render %s.', $when),
    );

    $this->drupalGet((string) $this->nodePath);
    $this->assertNotEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="nav-sticky.css"]',
      ),
      sprintf('The sticky navigation did not render %s.', $when),
    );
  }

  /**
   * Exactly one header-layout stylesheet loads, and it is the chosen one.
   *
   * The layouts are dynamic libraries from
   * `ApexStyleHooks::libraryInfoBuild()`, attached via `header_libraries`;
   * loading all would be invisible, so the others are asserted absent.
   */
  public function testOnlyTheSelectedHeaderLayoutStylesheetLoads(): void {
    $this->setStyleSettings([['style__header_layout', 'stacked']]);

    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementExists(
      'css',
      '.apex-header--layout-stacked',
    );
    $this->assertStyleSheetLoaded('layout-stacked.css');
    $this->assertStyleSheetNotLoaded('layout-default.css');
    $this->assertStyleSheetNotLoaded('layout-nav-center.css');
  }

  /**
   * A legacy header layout value still resolves to a real layout.
   *
   * `normalizeHeaderLayout()` maps the retired `end` to `flipped`, so a site
   * that never re-saved must not render `apex-header--layout-end`, which has
   * no CSS behind it.
   */
  public function testALegacyHeaderLayoutValueResolvesToARealLayout(): void {
    $this->setStyleSettings([['style__header_layout', 'end']]);

    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementExists('css', '.apex-header--layout-flipped');
    $this->assertSession()->elementNotExists('css', '.apex-header--layout-end');
    $this->assertStyleSheetLoaded('layout-flipped.css');
  }

  /**
   * Title alignment costs nothing until it differs from the default.
   *
   * The body class (`StylePreprocessor`) and the stylesheet (`ApexStyleHooks`)
   * are decided by separate comparisons; only this compares the two.
   */
  public function testTitleAlignmentIsFreeUntilItIsNotTheDefault(): void {
    $this->drupalGet((string) $this->nodePath);
    $this->assertNotContains(
      'apex-style-title-align--' . ApexStyleDefaults::TITLE_ALIGN,
      $this->bodyClasses(),
    );
    $this->assertStyleSheetNotLoaded('page-title-align.css');

    $this->setStyleSettings([['style__title_align', 'center']]);
    $this->drupalGet((string) $this->nodePath);

    $this->assertContains('apex-style-title-align--center', $this->bodyClasses());
    $this->assertStyleSheetLoaded('page-title-align.css');
  }

  /**
   * The breadcrumb-before-title body class follows its toggle.
   *
   * Off by default (`ApexStyleDefaults::BREADCRUMB_BEFORE_TITLE`). The order
   * itself is swapped in the theme's page template from the same setting.
   */
  public function testBreadcrumbBeforeTitleClassFollowsItsToggle(): void {
    $this->assertFalse(ApexStyleDefaults::BREADCRUMB_BEFORE_TITLE);
    $this->drupalGet((string) $this->nodePath);
    $this->assertNotContains('apex-style__breadcrumb-before-title', $this->bodyClasses());

    $this->setStyleSettings([['style__breadcrumb_before_title_on', TRUE]]);
    $this->drupalGet((string) $this->nodePath);

    $this->assertContains('apex-style__breadcrumb-before-title', $this->bodyClasses());
  }

  /**
   * Sticky navigation and the flipped header/menu order load together.
   *
   * They are independent: the flip stylesheet no longer cancels the sticky
   * one. Which of the two wins the cascade is CSS (`nav-sticky.css` outranks
   * `flip-header-menu.css` by specificity), so only the loading is asserted
   * here; the cascade is checked on a site.
   */
  public function testStickyNavAndFlipHeaderMenuStylesheetsLoadTogether(): void {
    $this->setStyleSettings([
      ['style__flip_header_menu_on', TRUE],
      ['style__nav_sticky_on', TRUE],
    ]);
    $this->drupalGet((string) $this->nodePath);

    $this->assertContains('apex-style__flip-header-menu', $this->bodyClasses());
    $this->assertStyleSheetLoaded('flip-header-menu.css');
    $this->assertStyleSheetLoaded('nav-sticky.css');
  }

  /**
   * The sticky header applies while the Primary Navigation region is empty.
   *
   * Off by default (`ApexStyleDefaults::HEADER_STICKY`). The class is printed
   * by apex_theme's `_header.html.twig` from `style__header_sticky_on`
   * (`StylePreprocessor`) and `page.nav_primary`; the stylesheet is attached
   * by `ApexStyleHooks` from the setting alone.
   */
  public function testStickyHeaderAppliesWhileThePrimaryNavigationIsEmpty(): void {
    $this->assertFalse(ApexStyleDefaults::HEADER_STICKY);
    $this->emptyPrimaryNavigationAndFillHeader();

    // Control: off by default, no class and no stylesheet.
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementExists('css', 'header#header.apex-header');
    $this->assertSession()->elementNotExists('css', '.apex-header--sticky');
    $this->assertStyleSheetNotLoaded('header-sticky.css');

    $this->setStyleSettings([['style__header_sticky_on', TRUE]]);
    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementNotExists('css', '#nav-primary');
    $this->assertSession()->elementExists('css', 'header#header.apex-header.apex-header--sticky');
    $this->assertStyleSheetLoaded('header-sticky.css');
  }

  /**
   * A block in the Primary Navigation region keeps the header from sticking.
   *
   * The setting is on and its stylesheet still loads (harmless), but no
   * element carries the class, so only the sticky navigation can pin.
   */
  public function testStickyHeaderStandsDownWhenThePrimaryNavigationHasABlock(): void {
    $this->emptyPrimaryNavigationAndFillHeader();
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'nav_primary',
      'theme' => 'apex_theme',
    ]);
    $this->setStyleSettings([['style__header_sticky_on', TRUE]]);

    $this->drupalGet((string) $this->nodePath);

    // Control: the region really has content, and the header rendered.
    $this->assertSession()->elementExists('css', '#nav-primary');
    $this->assertSession()->elementExists('css', 'header#header.apex-header');
    $this->assertSession()->elementNotExists('css', '.apex-header--sticky');
  }

  /**
   * Removes every Primary Navigation block and makes sure the header renders.
   *
   * Apex_theme's optional config may place the main menu in `nav_primary`;
   * the header partial renders only when `page.header` has content, so a
   * branding block is placed there.
   */
  private function emptyPrimaryNavigationAndFillHeader(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('block');
    $storage->delete($storage->loadByProperties([
      'theme' => 'apex_theme',
      'region' => 'nav_primary',
    ]));
    $this->drupalPlaceBlock('system_branding_block', [
      'region' => 'header',
      'theme' => 'apex_theme',
    ]);
  }

  /**
   * Region alignment costs nothing until some region differs.
   *
   * One changed region turns the library on for the whole page; the class
   * lands on the region's inner wrapper, which the alignment CSS targets.
   */
  public function testRegionAlignmentIsFreeUntilSomeRegionDiffers(): void {
    $this->drupalGet((string) $this->nodePath);
    $this->assertStyleSheetNotLoaded('region-alignment.css');

    $this->setStyleSettings([['style__content_align', 'region-center']]);
    $this->drupalGet((string) $this->nodePath);

    $this->assertStyleSheetLoaded('region-alignment.css');
    $this->assertSession()->elementExists(
      'css',
      '.apex-style-region-align--center',
    );
  }

  /**
   * Path body classes describe the page, and only the page they describe.
   *
   * `path-user-auth` covers four routes, so it is pinned against a non-auth
   * page.
   */
  public function testPathBodyClassesDescribeTheCurrentPage(): void {
    $this->drupalGet(self::AUTH_PATH);
    $classes = $this->bodyClasses();
    $this->assertContains('path-user-login', $classes);
    $this->assertContains('path-user-auth', $classes);

    $this->drupalGet((string) $this->nodePath);
    $classes = $this->bodyClasses();
    $this->assertNotContains('path-user-login', $classes);
    $this->assertNotContains('path-user-auth', $classes);
  }

  /**
   * Each entity body class follows its own stored toggle.
   *
   * The six checkboxes are independent. The user-ID one defaults off for
   * privacy, since it can put an account identifier into cacheable markup.
   */
  public function testEntityBodyClassesFollowTheirIndividualToggles(): void {
    $account = $this->drupalCreateUser();
    $this->drupalLogin($account);

    $this->setStyleSettings([
      ['style__body_class_node_id_on', TRUE],
      ['style__body_class_node_type_on', TRUE],
    ]);
    $this->drupalGet((string) $this->nodePath);
    $classes = $this->bodyClasses();
    $this->assertContains('page-node-type-article', $classes);

    $this->drupalGet('user/' . $account->id());
    $this->assertNotContains(
      'page-user-' . $account->id(),
      $this->bodyClasses(),
      'The user-ID class is on by default; it is meant to be opt-in.',
    );
    $this->assertFalse(ApexStyleDefaults::BODY_CLASS_USER_ID);

    $this->setStyleSettings([['style__body_class_user_id_on', TRUE]]);
    $this->drupalGet('user/' . $account->id());
    $this->assertContains('page-user-' . $account->id(), $this->bodyClasses());
  }

  /**
   * Turning one body class off leaves its neighbors alone.
   *
   * The toggles share one fieldset and builder; one switch must not move
   * another.
   */
  public function testSwitchingOneBodyClassOffLeavesTheOthersAlone(): void {
    $this->setStyleSettings([
      ['style__body_class_node_id_on', TRUE],
      ['style__body_class_node_type_on', TRUE],
    ]);
    $this->drupalGet((string) $this->nodePath);
    $this->assertContains('page-node-type-article', $this->bodyClasses());

    $this->setStyleSettings([['style__body_class_node_type_on', FALSE]]);
    $this->drupalGet((string) $this->nodePath);

    $classes = $this->bodyClasses();
    $this->assertNotContains('page-node-type-article', $classes);
    $this->assertContains('page-node-1', $classes);
  }

  /**
   * An unstored body-class toggle renders whatever its owner constant says.
   *
   * `apex_theme.settings.yml` seeds none of the body-class keys and core's
   * `ThemeSettingsProvider` never applies a schema `default_value`, so a fresh
   * site depends on `BodyClassBuilder::isEnabled()` falling back to
   * `ApexStyleDefaults::SCHEMA_DEFAULTS`.
   *
   * Adds what
   * `BodyClassBuilderTest::testUnstoredSettingsFallBackToTheOwnerConstants()`
   * cannot: that test mocks the provider, so only a real request proves the
   * real provider returns NULL for an unseeded key.
   *
   * Both directions are asserted (`node_type` TRUE-defaulted, `user_id`
   * FALSE-defaulted) across two requests, since the routes differ.
   *
   * The form half is
   * `StyleSettingsFormTest::testUnseededSettingsFallBackToTheOwnerConstants()`.
   */
  public function testAnUnstoredBodyClassFollowsItsOwnerConstant(): void {
    $this->assertTrue(ApexStyleDefaults::BODY_CLASS_NODE_TYPE);
    $this->assertFalse(ApexStyleDefaults::BODY_CLASS_USER_ID);

    foreach (['style__body_class_node_type_on', 'style__body_class_user_id_on'] as $key) {
      $this->assertNull(
        $this->config('apex_theme.settings')->get($key),
        "The theme now seeds {$key}; this no longer measures the fallback.",
      );
    }

    $this->drupalGet((string) $this->nodePath);
    $this->assertContains(
      'page-node-type-article',
      $this->bodyClasses(),
      'A TRUE-defaulted body class must render before anything is stored.',
    );

    $account = $this->drupalCreateUser();
    $this->drupalLogin($account);
    $this->drupalGet('user/' . $account->id());
    $this->assertNotContains(
      'page-user-' . $account->id(),
      $this->bodyClasses(),
      'A FALSE-defaulted body class must stay off before anything is stored.',
    );
  }

  /**
   * Reading mode dresses the node, loads its stylesheet, and sets its width.
   *
   * `processNodeVariables()` looks the content type up as a value in the
   * sequence the submit handler flattens to. All three halves must hold: the
   * class on the node, its stylesheet, and the width variable it reads.
   */
  public function testReadingModeDressesTheNodeAndLoadsItsStylesheet(): void {
    $this->setStyleSettings([['style__reading_mode_list', ['article']]]);

    $this->drupalGet((string) $this->nodePath);

    $this->assertStringContainsString(
      '.apex-style-reading-mode{--apex-style-reading-width:'
      . ApexStyleDefaults::READING_MODE_WIDTH . 'ch',
      $this->injectedStyleCss('reading'),
      'The width is declared on the node that reads it, not on :root (rule '
      . '35): a bare element elsewhere on the page must not compute it.',
    );
    $this->assertSession()->elementExists(
      'css',
      '.apex-style-reading-mode',
    );
    $this->assertStyleSheetLoaded('reading-mode.css');
  }

  /**
   * A content type left unticked is not dressed, and pulls no stylesheet.
   *
   * `in_array()` must match the ticked type only; dressing every node would
   * pass the test above.
   */
  public function testAnUntickedContentTypeIsNotDressed(): void {
    $this->setStyleSettings([['style__reading_mode_list', ['memo']]]);

    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementNotExists(
      'css',
      '.apex-style-reading-mode',
    );
    $this->assertStyleSheetNotLoaded('reading-mode.css');
  }

  /**
   * Region CSS classes reach the region, and a payload never does.
   *
   * Config arrives by import as well as by form. The validator rejects the
   * whole string when any part is dangerous, so neither token survives.
   */
  public function testRegionCssClassesAreSanitizedBeforeTheyReachTheRegion(): void {
    $this->setStyleSettings([['style__content_classes', 'apex-probe-class']]);
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementExists('css', '.apex-probe-class');

    $this->setStyleSettings([
      ['style__content_classes', 'apex-probe-class" onmouseover="probe()'],
    ]);
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->responseNotContains('onmouseover="probe()');
    $assert->elementNotExists('css', '.apex-probe-class');
  }

  /**
   * No apex_style class or stylesheet appears under a non-APEX theme.
   *
   * Every hook opens with `isApexTheme()`, so a site on another theme pays
   * nothing for these modules.
   */
  public function testNothingIsEmittedUnderANonApexTheme(): void {
    $this->setStyleSettings([
      ['style__' . self::CONTAINER . '_border_on', TRUE],
      ['style__title_align', 'center'],
    ]);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame('', $this->injectedStyleCss('border'));
    $this->assertNotContains(
      'apex-style-title-align--center',
      $this->bodyClasses(),
    );
  }

}
