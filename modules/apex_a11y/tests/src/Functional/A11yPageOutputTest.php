<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Functional;

use Drupal\apex_a11y\ApexA11yDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_a11y\Traits\ApexA11yFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what reaches the page, and when it does not.
 *
 * This module owns no markup: it edits what the theme already renders, so
 * every assertion here is about a contract between this module and the theme
 * (skip links from `html.html.twig` and their anchors from region partials,
 * `aria-label`s interpolated into hardcoded attributes, `role` / `aria-label`
 * on a region's Attribute object). A renamed variable in either tree passes
 * its own gates while a screen-reader user loses a landmark.
 *
 * A region with no enabled block renders no element to label, so hero,
 * highlight and the three grouped containers need a block placed first.
 *
 * Known split: `apex_theme` ships all four skip-link keys TRUE in its install
 * config, which wins over `ApexA11yDefaults::SKIP_LINK_DEFAULTS` (only skip to
 * main on), so no APEX site is in the state the constants describe. Two tests
 * pin it, one per half. `ARIA_SEMANTIC_LABELS` `default` entries are unread;
 * the Twig `|default()` owns those strings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
#[RunTestsInSeparateProcesses]
final class A11yPageOutputTest extends ApexThemeBrowserTestBase {

  use ApexA11yFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_a11y'];

  /**
   * The four skip-link keys, in the order the template emits them.
   *
   * @var list<string>
   */
  private const SKIP_KEYS = [
    'a11y__skip_header_on',
    'a11y__skip_navigation_on',
    'a11y__skip_main_on',
    'a11y__skip_footer_on',
  ];

  /**
   * A stock install emits all four skip links, three against the module.
   *
   * The module declares one skip link on by default; an APEX site gets four
   * because apex_theme's install config ships all four TRUE. Asserted for an
   * anonymous visitor, whose first Tab lands on these.
   */
  public function testAStockInstallEmitsAllFourSkipLinks(): void {
    $this->drupalGet('<front>');

    self::assertSame(
      [
        '#header-content',
        '#main-navigation-content',
        '#main-content',
        '#footer-content',
      ],
      $this->skipLinkHrefs(),
    );

    // The three the module declares off, shipped on by the theme.
    self::assertTrue((bool) $this->storedSetting('a11y__skip_header_on'));
    self::assertTrue((bool) $this->storedSetting('a11y__skip_navigation_on'));
    self::assertTrue((bool) $this->storedSetting('a11y__skip_footer_on'));
    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_header_on'],
    );
    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_navigation_on'],
    );
    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_footer_on'],
    );
  }

  /**
   * With the keys unset, the module's own defaults are what render.
   *
   * The state `ApexA11yDefaults` describes, reachable only by deleting the keys
   * the theme installs: one skip link renders. The first test shows what
   * ships; this shows the module's own fallback is correct and never
   * consulted.
   */
  public function testWithTheKeysUnsetOnlySkipToMainRenders(): void {
    $this->clearA11ySettings(self::SKIP_KEYS);
    $this->drupalGet('<front>');

    self::assertSame(['#main-content'], $this->skipLinkHrefs());
    self::assertTrue(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_main_on'],
    );
  }

  /**
   * Each skip link is gated by its own key and no other.
   *
   * A map built with the wrong array key would still produce the right number
   * of links, so each is turned on alone and identified by its href.
   */
  public function testEachSkipLinkIsGatedByItsOwnSetting(): void {
    $expected = [
      ['a11y__skip_header_on', '#header-content'],
      ['a11y__skip_navigation_on', '#main-navigation-content'],
      ['a11y__skip_main_on', '#main-content'],
      ['a11y__skip_footer_on', '#footer-content'],
    ];

    foreach ($expected as [$key, $href]) {
      $this->setA11ySettings([
        ['a11y__skip_header_on', FALSE],
        ['a11y__skip_navigation_on', FALSE],
        ['a11y__skip_main_on', FALSE],
        ['a11y__skip_footer_on', FALSE],
        [$key, TRUE],
      ]);
      $this->drupalGet('<front>');

      self::assertSame([$href], $this->skipLinkHrefs(), $key);
    }
  }

  /**
   * All four off leaves no skip link and no skip-link asset.
   *
   * The library is attached lazily in Twig behind a four-way `or`; asserted
   * with the links' absence, because dropping the links but keeping the CSS
   * still costs.
   */
  public function testAllFourOffCostsNothing(): void {
    $this->setA11ySettings([
      ['a11y__skip_header_on', FALSE],
      ['a11y__skip_navigation_on', FALSE],
      ['a11y__skip_main_on', FALSE],
      ['a11y__skip_footer_on', FALSE],
    ]);
    $this->drupalGet('<front>');

    self::assertSame([], $this->skipLinkHrefs());
    self::assertFalse($this->pageHasAsset('skip-links.css'));
    self::assertFalse($this->pageHasAsset('skip-links.js'));
  }

  /**
   * One skip link on is enough to attach the library.
   */
  public function testOneSkipLinkOnAttachesTheLibrary(): void {
    $this->setA11ySettings([
      ['a11y__skip_header_on', FALSE],
      ['a11y__skip_navigation_on', FALSE],
      ['a11y__skip_main_on', FALSE],
      ['a11y__skip_footer_on', TRUE],
    ]);
    $this->drupalGet('<front>');

    self::assertTrue($this->pageHasAsset('skip-links.css'));
    self::assertTrue($this->pageHasAsset('skip-links.js'));
  }

  /**
   * A skip link's target anchor follows the same setting the link does.
   *
   * The link lives in `html.html.twig` and the anchor in a region partial; an
   * anchor gated on a different key would send the keyboard user nowhere.
   */
  public function testTheTargetAnchorsFollowTheirLinks(): void {
    $this->setA11ySettings([
      ['a11y__skip_header_on', TRUE],
      ['a11y__skip_navigation_on', TRUE],
      ['a11y__skip_main_on', TRUE],
      ['a11y__skip_footer_on', TRUE],
    ]);
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementExists('css', '#header a#header-content');
    $assert->elementExists('css', '#nav-primary a#main-navigation-content');
    $assert->elementExists('css', '[role="main"] a#main-content');
    $assert->elementExists('css', '#nav-footer a#footer-content');

    $this->setA11ySettings([
      ['a11y__skip_header_on', FALSE],
      ['a11y__skip_navigation_on', FALSE],
      ['a11y__skip_main_on', FALSE],
      ['a11y__skip_footer_on', FALSE],
    ]);
    $this->drupalGet('<front>');

    $assert->elementNotExists('css', 'a#header-content');
    $assert->elementNotExists('css', 'a#main-navigation-content');
    $assert->elementNotExists('css', 'a#main-content');
    $assert->elementNotExists('css', 'a#footer-content');
  }

  /**
   * The two landmarks that still ship a template default carry it.
   *
   * Only `_header` and `_copyright` still ship a `|default('...'|t)`; the nav
   * partials are conditional (see the companion test) because an unconditional
   * `aria-label` produced nested navigation landmarks with near-identical
   * names (axe `landmark-unique`). Pinning these two makes the "custom label
   * replaces it" tests meaningful and catches a partial losing its
   * `aria-label` entirely.
   */
  public function testTheSemanticLandmarksCarryTheirTemplateDefaults(): void {
    $this->drupalGet('<front>');

    self::assertSame('Site header', $this->ariaLabelOf('header'));
    self::assertSame('Site information', $this->ariaLabelOf('copyright'));
  }

  /**
   * The gated landmarks are UNNAMED until the owner names one.
   *
   * Each of these regions contains a block that is already a correctly named
   * `<nav>`, so a second landmark on the wrapper would be a duplicate; the
   * wrapper takes `role` and `aria-label` together or neither.
   *
   * The element-exists assertion is load-bearing: `ariaLabelOf()` returns NULL
   * for an absent element too, so without it a deleted partial would pass.
   */
  public function testTheGatedLandmarksAreUnnamedUntilTheOwnerNamesOne(): void {
    $assert = $this->assertSession();
    // apex_theme ships its off-canvas block disabled, so the region needs one.
    $this->placeBlockInRegion('nav_offcanvas', 'a11y_nav_offcanvas');
    $this->drupalGet('<front>');

    foreach (['nav-primary', 'nav-footer', 'nav-offcanvas'] as $id) {
      $assert->elementExists('css', '#' . $id);
      self::assertNull(
        $this->ariaLabelOf($id),
        "#$id must not be named until the owner names it.",
      );
      self::assertNull(
        $this->roleOf($id),
        "#$id must not be a landmark while it is unnamed; role and "
        . 'aria-label are emitted together or not at all.',
      );
    }
  }

  /**
   * A custom label needs its checkbox; the label alone changes nothing.
   *
   * The checkbox decides whether the stored string is passed at all; a label
   * set from config with the box unchecked must get the default.
   */
  public function testACustomLabelNeedsItsCheckbox(): void {
    $this->setA11ySettings([
      ['a11y__aria_header_label', 'Top of the site'],
      ['a11y__aria_header_on', FALSE],
    ]);
    $this->drupalGet('<front>');
    self::assertSame('Site header', $this->ariaLabelOf('header'));

    $this->setA11ySettings([['a11y__aria_header_on', TRUE]]);
    $this->drupalGet('<front>');
    self::assertSame('Top of the site', $this->ariaLabelOf('header'));
  }

  /**
   * An enabled checkbox with an empty label still gets the default.
   *
   * The `!empty()` branch: without it an empty saved field would strip the
   * landmark's accessible name. Uses `header` because only templates that
   * still ship a `|default()` can show the result.
   */
  public function testAnEnabledCheckboxWithNoLabelKeepsTheDefault(): void {
    $this->setA11ySettings([
      ['a11y__aria_header_on', TRUE],
      ['a11y__aria_header_label', ''],
    ]);
    $this->drupalGet('<front>');

    self::assertSame('Site header', $this->ariaLabelOf('header'));
  }

  /**
   * On a GATED region, an enabled checkbox with no label names nothing.
   *
   * The same module state as the test above, read through a template that
   * gates instead of defaulting: ticking the box is not enough to create a
   * duplicate landmark, a name is required.
   */
  public function testAnEnabledCheckboxWithNoLabelNamesNoGatedLandmark(): void {
    $this->setA11ySettings([
      ['a11y__aria_nav_primary_on', TRUE],
      ['a11y__aria_nav_primary_label', ''],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '#nav-primary');
    self::assertNull($this->ariaLabelOf('nav-primary'));
    self::assertNull($this->roleOf('nav-primary'));
  }

  /**
   * Each semantic region takes its own label and leaves the others alone.
   *
   * A mismatched pair would label the wrong landmark, which no automated a11y
   * checker flags.
   */
  public function testEachSemanticRegionTakesItsOwnLabel(): void {
    $this->setA11ySettings([
      ['a11y__aria_header_on', TRUE],
      ['a11y__aria_header_label', 'Header label'],
      ['a11y__aria_nav_primary_on', TRUE],
      ['a11y__aria_nav_primary_label', 'Primary label'],
      ['a11y__aria_nav_footer_on', TRUE],
      ['a11y__aria_nav_footer_label', 'Footer nav label'],
      ['a11y__aria_nav_offcanvas_on', TRUE],
      ['a11y__aria_nav_offcanvas_label', 'Off-canvas label'],
      ['a11y__aria_copyright_on', TRUE],
      ['a11y__aria_copyright_label', 'Copyright label'],
    ]);
    // apex_theme ships its off-canvas block disabled, so the region needs one.
    $this->placeBlockInRegion('nav_offcanvas', 'a11y_nav_offcanvas');
    $this->drupalGet('<front>');

    self::assertSame('Header label', $this->ariaLabelOf('header'));
    self::assertSame('Primary label', $this->ariaLabelOf('nav-primary'));
    self::assertSame('Footer nav label', $this->ariaLabelOf('nav-footer'));
    self::assertSame('Off-canvas label', $this->ariaLabelOf('nav-offcanvas'));
    self::assertSame('Copyright label', $this->ariaLabelOf('copyright'));
  }

  /**
   * The main landmark has no accessible name until one is configured.
   *
   * `<main role="main">` gets no default label on purpose: the role alone is
   * sufficient and a redundant name is noise in a landmark list.
   */
  public function testTheMainLandmarkIsUnnamedUntilConfigured(): void {
    $this->drupalGet('<front>');
    self::assertNull($this->ariaLabelOf('main-middle'));

    $this->setA11ySettings([
      ['a11y__aria_main_on', TRUE],
      ['a11y__aria_main_label', 'Article body'],
    ]);
    $this->drupalGet('<front>');
    self::assertSame('Article body', $this->ariaLabelOf('main-middle'));
  }

  /**
   * The sidebar labels apply once the sidebars have something in them.
   *
   * Both `<aside role="complementary">` elements are gated on their region
   * having content.
   *
   * This test cannot use `<front>`: the test profile's front page is
   * `/user/login`, apex_theme ships `style__login_centered_on: true`, and
   * `StylePreprocessor::processPageVariables()` unsets both sidebar regions on
   * the user-auth paths.
   */
  public function testTheSidebarLabelsApplyWhenTheSidebarsRender(): void {
    $this->placeBlockInRegion('sidebar_first', 'a11y_sidebar_first');
    $this->placeBlockInRegion('sidebar_second', 'a11y_sidebar_second');
    $account = $this->drupalCreateUser();
    $this->drupalLogin($account);
    $path = 'user/' . $account->id();
    $this->drupalGet($path);

    self::assertSame('Sidebar First', $this->ariaLabelOf('sidebar-first'));
    self::assertSame('Sidebar Second', $this->ariaLabelOf('sidebar-second'));

    $this->setA11ySettings([
      ['a11y__aria_sidebar_first_on', TRUE],
      ['a11y__aria_sidebar_first_label', 'Related links'],
      ['a11y__aria_sidebar_second_on', TRUE],
      ['a11y__aria_sidebar_second_label', 'Further reading'],
    ]);
    $this->drupalGet($path);

    self::assertSame('Related links', $this->ariaLabelOf('sidebar-first'));
    self::assertSame('Further reading', $this->ariaLabelOf('sidebar-second'));
  }

  /**
   * A configurable region gets no landmark until the landmark is enabled.
   *
   * A block has to be placed before the region exists at all; once it does,
   * the element carries no `role` until the setting says so. Both steps are
   * asserted because a missing landmark has two different causes.
   */
  public function testAConfigurableRegionGetsNoLandmarkUntilEnabled(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->elementNotExists('css', '#hero');

    $this->placeBlockInRegion('hero', 'a11y_hero');
    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', '#hero');
    self::assertNull($this->roleOf('hero'));
    self::assertNull($this->ariaLabelOf('hero'));

    $this->setA11ySettings([['a11y__aria_hero_on', TRUE]]);
    $this->drupalGet('<front>');
    self::assertSame('region', $this->roleOf('hero'));
    self::assertSame('Hero Section', $this->ariaLabelOf('hero'));
  }

  /**
   * All five configurable regions carry their own role and default label.
   *
   * The default strings are read from `ARIA_REGION_LANDMARKS`, so this is
   * where that constant's third element is under test.
   */
  public function testEveryConfigurableRegionTakesItsOwnLandmark(): void {
    $this->placeBlockInRegion('hero', 'a11y_hero');
    $this->placeBlockInRegion('highlight', 'a11y_highlight');
    $this->placeBlockInRegion('top_first', 'a11y_top');
    $this->placeBlockInRegion('bottom_first', 'a11y_bottom');
    $this->placeBlockInRegion('footer_first', 'a11y_footer');

    $this->setA11ySettings([
      ['a11y__aria_hero_on', TRUE],
      ['a11y__aria_highlight_on', TRUE],
      ['a11y__aria_top_on', TRUE],
      ['a11y__aria_bottom_on', TRUE],
      ['a11y__aria_footer_on', TRUE],
    ]);
    $this->drupalGet('<front>');

    $expected = [
      ['hero', 'Hero Section'],
      ['highlight', 'Highlight Section'],
      ['top-container', 'Top Section'],
      ['bottom-container', 'Bottom Section'],
      ['footer-container', 'Footer Section'],
    ];
    foreach ($expected as [$id, $label]) {
      self::assertSame('region', $this->roleOf($id), $id);
      self::assertSame($label, $this->ariaLabelOf($id), $id);
    }
  }

  /**
   * A custom landmark label replaces the constant's default.
   */
  public function testACustomLandmarkLabelReplacesTheDefault(): void {
    $this->placeBlockInRegion('highlight', 'a11y_highlight');
    $this->setA11ySettings([
      ['a11y__aria_highlight_on', TRUE],
      ['a11y__aria_highlight_label', 'Emergency notice'],
    ]);
    $this->drupalGet('<front>');

    self::assertSame('Emergency notice', $this->ariaLabelOf('highlight'));
  }

  /**
   * A landmark whose label is empty still gets the translated default.
   *
   * Here the module owns the whole attribute, so dropping the `!empty()` guard
   * would emit `aria-label=""` on a `role="region"`, an unnamed landmark.
   */
  public function testAnEmptyLandmarkLabelFallsBackToTheDefault(): void {
    $this->placeBlockInRegion('hero', 'a11y_hero');
    $this->setA11ySettings([
      ['a11y__aria_hero_on', TRUE],
      ['a11y__aria_hero_label', ''],
    ]);
    $this->drupalGet('<front>');

    self::assertSame('Hero Section', $this->ariaLabelOf('hero'));
  }

  /**
   * A label that tries to break out of its attribute is escaped, not rendered.
   *
   * Both label paths (Attribute object, Twig interpolation) hand a stored
   * string to output and the module does no escaping of its own, to avoid
   * double escaping. This asserts the layer below does it, on both paths.
   */
  public function testALabelCannotBreakOutOfItsAttribute(): void {
    $payload = '" onmouseover="alert(1)';
    $this->placeBlockInRegion('hero', 'a11y_hero');
    $this->setA11ySettings([
      ['a11y__aria_header_on', TRUE],
      ['a11y__aria_header_label', $payload],
      ['a11y__aria_hero_on', TRUE],
      ['a11y__aria_hero_label', $payload],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    // The payload survives intact as a value, so it never became markup.
    self::assertSame($payload, $this->ariaLabelOf('header'));
    self::assertSame($payload, $this->ariaLabelOf('hero'));
    $this->assertSession()->elementNotExists('css', '#header[onmouseover]');
    $this->assertSession()->elementNotExists('css', '#hero[onmouseover]');
  }

  /**
   * The AAA bundle is absent until the admin opts in.
   *
   * Zero CSS cost when off is the feature; touch devices and
   * `prefers-contrast: more` users are served by component CSS instead.
   */
  public function testTheAaaBundleIsAbsentUntilTheAdminOptsIn(): void {
    $this->drupalGet('<front>');
    self::assertFalse($this->pageHasAsset('apex-a11y-aaa.css'));

    $this->setA11ySettings([['a11y__aaa_on', TRUE]]);
    $this->drupalGet('<front>');
    self::assertTrue($this->pageHasAsset('apex-a11y-aaa.css'));
  }

  /**
   * The broken-image library follows its toggle in both directions.
   */
  public function testTheBrokenImageLibraryFollowsItsToggle(): void {
    $this->drupalGet('<front>');
    self::assertFalse($this->pageHasAsset('broken-images.js'));

    $this->setA11ySettings([
      ['a11y__broken_image_placeholder_on', TRUE],
    ]);
    $this->drupalGet('<front>');
    self::assertTrue($this->pageHasAsset('broken-images.css'));
    self::assertTrue($this->pageHasAsset('broken-images.js'));

    $this->setA11ySettings([
      ['a11y__broken_image_placeholder_on', FALSE],
    ]);
    $this->drupalGet('<front>');
    self::assertFalse($this->pageHasAsset('broken-images.css'));
    self::assertFalse($this->pageHasAsset('broken-images.js'));
  }

  /**
   * The custom placeholder message needs the toggle and a non-empty value.
   *
   * A message stored while the feature is off must not be published to every
   * page, and an empty string would overwrite the JS default, so the key is
   * not emitted at all.
   */
  public function testTheCustomMessageNeedsBothTheToggleAndAValue(): void {
    $this->setA11ySettings([
      ['a11y__broken_image_placeholder_on', FALSE],
      ['a11y__broken_image_placeholder_message', 'Picture missing'],
    ]);
    $this->drupalGet('<front>');
    self::assertArrayNotHasKey('brokenImageMessage', $this->a11yJsSettings());

    $this->setA11ySettings([
      ['a11y__broken_image_placeholder_on', TRUE],
      ['a11y__broken_image_placeholder_message', ''],
    ]);
    $this->drupalGet('<front>');
    self::assertArrayNotHasKey('brokenImageMessage', $this->a11yJsSettings());

    $this->setA11ySettings([
      ['a11y__broken_image_placeholder_message', 'Picture missing'],
    ]);
    $this->drupalGet('<front>');
    self::assertSame(
      'Picture missing',
      $this->a11yJsSettings()['brokenImageMessage'] ?? NULL,
    );
  }

  /**
   * A non-APEX theme gets none of it, however the settings are stored.
   *
   * Both hooks open with `isApexTheme()` and the settings live in
   * `apex_theme.settings`, so a site that switches away from APEX must not keep
   * paying for them. The only test here that would catch a missing gate.
   */
  public function testANonApexThemeGetsNothing(): void {
    $this->setA11ySettings([
      ['a11y__skip_main_on', TRUE],
      ['a11y__aaa_on', TRUE],
      ['a11y__broken_image_placeholder_on', TRUE],
    ]);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    self::assertSame([], $this->skipLinkHrefs());
    self::assertFalse($this->pageHasAsset('apex-a11y-aaa.css'));
    self::assertFalse($this->pageHasAsset('broken-images.js'));
  }

}
