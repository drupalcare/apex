<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: one settings payload, one library, and one SVG.
 *
 * The module's runtime surface is `hook_preprocess_page()` publishing
 * `overlay_search_trigger_svg` and conditionally attaching a
 * `drupalSettings.apexOverlaySearch` object; the overlay, close button and
 * trigger belong to `apex_theme`.
 *
 * The theme seeds a search block into the overlay region, so these tests run
 * against that placement (see the fixture trait). The library
 * (`attach_library()` in `_overlay-search.html.twig`) and the settings payload
 * (`ApexOverlaySearchHooks::preprocessPage()`) share the `page.overlay_search`
 * gate. The theme seeds all eighteen `overlay_search__*` keys, so assertions
 * read the stored layer.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlaySearchRenderTest extends ApexThemeBrowserTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * `dynamic_page_cache` is installed only for the `X-Drupal-Cache-Tags`
   * header assertion.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    'dynamic_page_cache',
    // apex_search: the block apex_theme seeds is `apex_search_form` with
    // `dependencies.module: [apex_search]`; core skips optional config with
    // unmet dependencies, so without it the block is never created.
    'apex_search',
    // The engine: apex_search prefers Search API, falls back to core Search,
    // and otherwise renders nothing.
    'search_api',
    // `search_api_db` is separate from `search_api`: apex_search's shipped
    // server declares that backend; without it core's optional-config
    // dependency check skips the server and index (see
    // SearchApiEngineFixtureTrait).
    'search_api_db',
    // Views: the search box renders only when a results page exists.
    'views',
  ];

  /**
   * Every key `overlay-search.js` reads is present, with the seeded values.
   *
   * `overlay-search.js` has no `defaults` literal, so a key missing here
   * breaks visibly; the fifteen names are the contract.
   */
  public function testThePayloadCarriesEveryKeyTheJsReads(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $payload = $this->overlaySearchPayload();
    $expected = [
      'animationDuration',
      'announceToScreenReaders',
      'autoFocusInput',
      'backgroundOpacity',
      'closeOnEscape',
      'closeOnOutsideClick',
      'contentMarginTop',
      'contentMaxHeight',
      'contentMaxWidth',
      'customTriggers',
      'focusTrap',
      'returnFocusOnClose',
      'triggerSvg',
      'useDefaultTrigger',
      'zIndex',
    ];
    $actual = array_keys($payload);
    sort($actual);

    $this->assertSame($expected, $actual);
  }

  /**
   * A seeded install hands the JS the theme's own numbers.
   *
   * The base case: what a site builder sees before touching anything.
   */
  public function testASeededInstallEmitsTheThemesValues(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $payload = $this->overlaySearchPayload();

    $this->assertTrue($payload['useDefaultTrigger']);
    $this->assertSame('', $payload['customTriggers']);
    $this->assertSame(300, $payload['animationDuration']);
    $this->assertSame(5000, $payload['zIndex']);
    $this->assertSame(100, $payload['backgroundOpacity']);
    $this->assertSame('1100px', $payload['contentMaxWidth']);
    $this->assertSame('500px', $payload['contentMaxHeight']);
    $this->assertSame('74px', $payload['contentMarginTop']);
  }

  /**
   * The payload is not attached on pages whose overlay region is empty.
   *
   * The settings attachment lives in `hook_preprocess_page()`, which sees
   * `$variables['page']`, and uses the same region-content check as the
   * library's Twig partial.
   */
  public function testThePayloadIsAttachedWithNoOverlay(): void {
    $this->emptyOverlaySearchRegion();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertFalse($this->hasOverlaySearchPayload());
    $this->assertSame([], $this->overlaySearchAssets());
    $this->assertSession()->elementNotExists('css', '#overlay-search');
  }

  /**
   * A stock install renders the overlay and loads both asset files.
   *
   * No fixture setup: the theme's seeded search block makes the region
   * non-empty.
   */
  public function testAStockInstallAttachesTheLibrary(): void {
    $this->enableSearchEngine();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $assets = $this->overlaySearchAssets();
    $this->assertContains('overlay-search.css', $assets);
    $this->assertContains('overlay-search.js', $assets);
  }

  /**
   * The overlay is gated on rendering, not on placement, and the two differ.
   *
   * A block assigned to the region makes the module configurable; a block that
   * renders makes the overlay appear. The gate is the engine:
   * `ApexSearchFormBlock::blockAccess()` is
   * `AccessResult::allowedIf($this->engine->isActive())` with no permission
   * check (`ApexSearchFormBlock.php:137-138`), so the block stays placed and
   * the engine is switched off.
   */
  public function testTheOverlayFollowsRenderAccessNotBlockPlacement(): void {
    $this->assertNotEmpty($this->overlaySearchBlockIds());

    // The engine, not a permission, is what this block's access depends on.
    $this->disableSearchEngine();

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet('<front>');

    $this->assertNotEmpty(
      $this->overlaySearchBlockIds(),
      'The block is still placed; only its ability to render changed.',
    );
    $this->assertSession()->elementNotExists('css', '#overlay-search');
    $this->assertSame([], $this->overlaySearchAssets());
  }

  /**
   * The same user, with the engine up, DOES get the overlay.
   *
   * The control for the test above: an absence proves nothing until the same
   * conditions with the gate open produce it.
   */
  public function testTheSameUserGetsTheOverlayOnceTheEngineIsUp(): void {
    $this->enableSearchEngine();

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '#overlay-search');
    $this->assertContains('overlay-search.js', $this->overlaySearchAssets());
  }

  /**
   * The overlay opens closed: hidden from assistive tech and inert.
   *
   * The markup is the theme's, but only the module's JS removes either
   * attribute; without them the form would be permanently focusable.
   */
  public function testTheOverlayRendersHiddenAndInert(): void {
    $this->enableSearchEngine();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $overlay = $this->getSession()->getPage()->find('css', '#overlay-search');
    $this->assertNotNull($overlay);
    $this->assertSame('true', $overlay->getAttribute('aria-hidden'));
    $this->assertTrue($overlay->hasAttribute('inert'));
    $this->assertSame('search', $overlay->getAttribute('role'));
  }

  /**
   * The three elements the JS looks up by selector all exist.
   *
   * `overlay-search.js` finds the inner panel by `.apex-overlay-search__inner`,
   * the close button by its `data-drupal-selector`, and triggers by
   * `[aria-controls="overlay-search"]`; all three live in the theme's
   * templates.
   */
  public function testTheSelectorsTheJsDependsOnAreInTheMarkup(): void {
    $this->enableSearchEngine();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementExists('css', '#overlay-search .apex-overlay-search__inner');
    $assert->elementExists(
      'css',
      '#overlay-search [data-drupal-selector="search-block-button-close-inner"]',
    );
    $assert->elementExists('css', '[aria-controls="overlay-search"]');
  }

  /**
   * Turning the default trigger off removes the button.
   *
   * The button is markup in apex_theme's `_header.html.twig`; the module
   * publishes the flag from `preprocessPage()` and the partial gates on it.
   */
  public function testTheTriggerButtonFollowsItsToggle(): void {
    $this->enableSearchEngine();
    $this->setOverlaySearchSettings([
      ['overlay_search__use_default_trigger', FALSE],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertFalse($this->overlaySearchPayload()['useDefaultTrigger']);
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-overlay-search__trigger--open button',
    );
    // The overlay itself still renders, so custom triggers have a target.
    $this->assertSession()->elementExists('css', '#overlay-search');
  }

  /**
   * With no custom SVG stored, the built-in icon reaches both consumers.
   *
   * Two paths read the empty setting: `getTriggerSvg()` falls back to the
   * hook's constant for the JS-created button, and `preprocess_page`
   * publishes nothing so the theme's `|default()` supplies `svg_search`.
   */
  public function testTheBuiltInIconIsUsedWhenNoSvgIsStored(): void {
    $this->enableSearchEngine();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $svg = $this->overlaySearchPayload()['triggerSvg'];
    $this->assertStringContainsString('<svg', $svg);
    $this->assertStringContainsString('viewBox="0 0 24 24"', $svg);

    $this->assertSession()->elementExists(
      'css',
      '.apex-overlay-search__trigger--open button svg',
    );
  }

  /**
   * A stored SVG replaces the icon in the markup and in the payload.
   *
   * `preprocess_page` and `getTriggerSvg()` sanitize the same setting
   * separately, so both are read back.
   */
  public function testAStoredSvgReachesTheMarkupAndThePayload(): void {
    $this->enableSearchEngine();
    $this->setOverlaySearchSettings([
      [
        'overlay_search__trigger_svg',
        '<svg viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"></circle></svg>',
      ],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      'viewBox="0 0 10 10"',
      $this->overlaySearchPayload()['triggerSvg'],
    );
    $this->assertSession()->elementExists(
      'css',
      '.apex-overlay-search__trigger--open button svg circle',
    );
  }

  /**
   * A hostile SVG is stripped before it reaches the page or the payload.
   *
   * Both consumers print the setting unescaped (the payload becomes
   * `button.innerHTML`; the variable goes through Twig's `|raw`), so the
   * sanitizer is the only guard on both paths.
   */
  public function testAHostileSvgIsSanitizedOnBothPaths(): void {
    $this->setOverlaySearchSettings([
      [
        'overlay_search__trigger_svg',
        '<svg onload="alert(1)"><script>alert(2)</script>'
          . '<circle cx="5" cy="5" r="4"></circle></svg>',
      ],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $svg = $this->overlaySearchPayload()['triggerSvg'];
    $this->assertStringNotContainsString('onload', $svg);
    $this->assertStringNotContainsString('<script', $svg);
    $this->assertStringContainsString('<svg', $svg);

    $this->assertSession()->responseNotContains('alert(1)');
    $this->assertSession()->responseNotContains('alert(2)');
  }

  /**
   * A stored length inside the bounds reaches the JS unchanged.
   */
  public function testAnInRangeLengthIsPassedThrough(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_max_width_value', 900.0],
      ['overlay_search__content_max_width_unit', 'px'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '900px',
      $this->overlaySearchPayload()['contentMaxWidth'],
    );
  }

  /**
   * A stored length past the cap is clamped before it reaches the JS.
   *
   * The JS assigns these strings straight onto `element.style` and config can
   * arrive by import, so the render path is the last place to enforce the
   * bound.
   */
  public function testAnOverCapLengthIsClampedOnTheWayOut(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_max_width_value', 9000.0],
      ['overlay_search__content_max_width_unit', 'px'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '2000px',
      $this->overlaySearchPayload()['contentMaxWidth'],
    );
  }

  /**
   * A rem length is clamped against the rem bound, not the px one.
   *
   * 200rem is 3200px; the clamp must read the bound for the stored unit.
   * `FIELD_CATEGORIES` maps panel width and overlay height to `dimension`
   * (100-2000px, 6.25-125rem) and only top spacing to `spacing_top`
   * (74-500px, 4.625-31.25rem).
   */
  public function testARemLengthIsClampedAgainstTheRemBound(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_max_height_value', 200.0],
      ['overlay_search__content_max_height_unit', 'rem'],
      ['overlay_search__content_margin_top_value', 200.0],
      ['overlay_search__content_margin_top_unit', 'rem'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $payload = $this->overlaySearchPayload();
    $this->assertSame('125rem', $payload['contentMaxHeight']);
    $this->assertSame('31.25rem', $payload['contentMarginTop']);
  }

  /**
   * The panel's top spacing has a floor, and it is not zero.
   *
   * 74px is the header height to clear, declared as a minimum, so a stored 0
   * is raised to 74px on the way out (the schema declares `Range: min: 0`).
   */
  public function testTheTopSpacingFloorIsAppliedNotZero(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_margin_top_value', 0.0],
      ['overlay_search__content_margin_top_unit', 'px'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '74px',
      $this->overlaySearchPayload()['contentMarginTop'],
    );
  }

  /**
   * A unit the form cannot produce collapses to the known-safe default.
   *
   * `vh` is a valid CSS length but is rejected by policy: the overlay's
   * `parseCssValueToPx()` only understands px and rem, and an unmeasurable
   * height breaks the open animation.
   */
  public function testADisallowedUnitFallsBackToTheDefaultLength(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_max_height_value', 80.0],
      ['overlay_search__content_max_height_unit', 'vh'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '500px',
      $this->overlaySearchPayload()['contentMaxHeight'],
    );
  }

  /**
   * A fractional rem value survives the round trip intact.
   *
   * 74px is 4.625rem; an int read would truncate it to 4 and drop the panel
   * behind the header.
   */
  public function testAFractionalRemValueIsNotTruncated(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__content_margin_top_value', 4.625],
      ['overlay_search__content_margin_top_unit', 'rem'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '4.625rem',
      $this->overlaySearchPayload()['contentMarginTop'],
    );
  }

  /**
   * The three booleans the JS branches on arrive as booleans.
   *
   * `getBoolSetting()` avoids the "0" / "" shape a raw config read can give;
   * the JS tests truthiness, so a stringified FALSE would read as ON and trap
   * keyboard users in a closed overlay.
   */
  public function testTheBehaviorFlagsArriveAsRealBooleans(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__close_on_escape', FALSE],
      ['overlay_search__focus_trap', FALSE],
      ['overlay_search__auto_focus_input', FALSE],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $payload = $this->overlaySearchPayload();
    $this->assertFalse($payload['closeOnEscape']);
    $this->assertFalse($payload['focusTrap']);
    $this->assertFalse($payload['autoFocusInput']);
    $this->assertTrue($payload['closeOnOutsideClick']);
  }

  /**
   * Custom trigger selectors reach the JS verbatim.
   *
   * The JS splits on commas and calls `document.querySelectorAll` in a
   * try/catch, so the server does not validate it.
   */
  public function testCustomTriggerSelectorsReachTheJsVerbatim(): void {
    $this->setOverlaySearchSettings([
      ['overlay_search__custom_triggers', '.my-search, #open-search'],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '.my-search, #open-search',
      $this->overlaySearchPayload()['customTriggers'],
    );
  }

  /**
   * Under a non-APEX theme the module attaches nothing at all.
   *
   * Both hooks open with `isApexTheme()`; the CSS is scoped to APEX markup, so
   * attaching under another theme would be pure weight.
   */
  public function testNothingIsAttachedUnderANonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertFalse($this->hasOverlaySearchPayload());
    $this->assertSame([], $this->overlaySearchAssets());
  }

  /**
   * The page carries the theme-settings cache tag the hook declares.
   *
   * Without it a settings change would reach the JS only after a cache clear.
   */
  public function testThePageCarriesTheThemeSettingsCacheTag(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSession()->responseHeaderContains(
      'X-Drupal-Cache-Tags',
      'config:apex_theme.settings',
    );
  }

  /**
   * A settings save alone changes the next render, with no rebuild.
   *
   * Writes config without rebuilding and re-reads the page to prove the tag's
   * invalidation reaches the payload.
   */
  public function testASettingsSaveAppliesWithoutACacheRebuild(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');
    $this->assertSame(
      300,
      $this->overlaySearchPayload()['animationDuration'],
    );

    $this->setOverlaySearchSettings(
      [['overlay_search__animation_duration', 900]],
      FALSE,
    );

    $this->drupalGet('<front>');
    $this->assertSame(
      900,
      $this->overlaySearchPayload()['animationDuration'],
    );
  }

}
