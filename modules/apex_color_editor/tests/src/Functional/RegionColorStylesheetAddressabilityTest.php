<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The persisted stylesheet must stay addressable when CSS is aggregated.
 *
 * **Why this test exists, and why it is Functional rather than Unit.** The
 * Live Editor never reloads the page. After a save it swaps the persisted
 * `region-colors.css` `<link>` for a fresh one, and after a wipe it removes
 * that link outright — `swapRegionColorsLink()` in `js/live-editor.js`. Both
 * operations locate the sheet by a **substring of its href**. That is a
 * contract with the rendered DOM, so only an assembled page can hold it, and
 * no amount of Unit or Kernel coverage can see it.
 *
 * **The defect this pins, measured on `dd.local` 2026-08-10 and fixed
 * 2026-08-11.** The generated sheet is registered as a *library asset* —
 * `ApexColorHooks::libraryInfoAlter()` hands it to
 * `ApexCssFileManager::registerCss()`, and `pin()` set group and weight but
 * never `preprocess => FALSE`. With `css.preprocess` on, which is Drupal's
 * production default, core folded its bytes into `css_<hash>.css` and **no
 * `region-colors.css` link existed in the document at all**. The editor's
 * selector then matched zero elements, so:
 *
 * - **Wipe All removed nothing.** The server deleted the file, the panel
 *   emptied, the toast said "All colors wiped" — and the aggregate kept
 *   painting every wiped color until a cache rebuild.
 * - **A cleared color could never be un-painted.** Save only ever *appends* a
 *   sheet; a color the owner cleared is simply absent from the new one, so
 *   the aggregate's declaration survived.
 *
 * **The fix:** `pin()` now takes a `$marker`, which both sets
 * `preprocess => FALSE` — making the sheet ungroupable, so it renders as its
 * own `<link>` — and stamps `data-apex-generated="region-colors"` on that
 * link. `swapRegionColorsLink()` matches the attribute instead of the
 * filename. The cost is one un-aggregated request, and only on sites that
 * have actually saved a region color: with none saved,
 * `getCssAssetUri()` returns NULL and nothing is registered at all.
 *
 * **Why it went unnoticed for so long, which is the part worth carrying
 * forward.** This repo's `settings.local.php` sets `css.preprocess = FALSE`
 * and is included last, while `settings.multisite.php` sets it TRUE. So every
 * *local* site runs un-aggregated and every *production* site runs aggregated
 * — and the only path anyone had ever exercised was the one that works. A
 * live check on a dev site cannot reach this. Turning the setting on inside a
 * test can, which is exactly why the coverage belongs here and not in a
 * manual plan.
 *
 * **The assertion is deliberately fix-agnostic.** It does not require the
 * sheet to be un-aggregated, nor a marker attribute, nor any particular
 * strategy — only that the page expose *something the editor can address*. Any
 * of the candidate fixes satisfies it; none is pre-decided by it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class RegionColorStylesheetAddressabilityTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color_editor'];

  /**
   * A color distinctive enough to find in an aggregate of many files.
   */
  private const COLOR = '#123456';

  /**
   * The selector `swapRegionColorsLink()` matches on.
   *
   * Held here as the *current* contract rather than as a requirement — the
   * question this class asks is "can the editor address the sheet", not "by
   * which handle". It moved from `[href*="region-colors.css"]` to the marker
   * attribute when the fix landed, and the assertions did not change.
   */
  private const EDITOR_SELECTOR =
    'link[rel="stylesheet"][data-apex-generated="region-colors"]';

  /**
   * Under aggregation the editor can still find the sheet it has to replace.
   *
   * This was the acceptance test for the fix — committed red at `e7cf365c6`,
   * green since. It goes red again the moment the sheet rejoins an aggregate
   * or loses its marker, which are the two ways this silently regresses.
   */
  public function testThePersistedSheetIsAddressableWhenCssIsAggregated(): void {
    $this->enableAggregation();
    $this->saveColor();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertNotSame(
      [],
      $this->addressableSheets(),
      'With CSS aggregation on, no element on the page identifies the '
      . 'persisted region-colors stylesheet, so the Live Editor cannot swap '
      . 'or remove it: Wipe All silently leaves every wiped color painting, '
      . 'and a cleared color can never be un-painted without a reload.',
    );
  }

  /**
   * The same page, un-aggregated, is the state every local site runs in.
   *
   * This is the control, and it is the whole reason the defect above survived
   * review: on a development site the contract holds perfectly. Without this
   * assertion beside it, a reader could conclude the editor was simply always
   * broken and "fix" it in the wrong direction.
   */
  public function testThePersistedSheetIsAddressableWhenCssIsNotAggregated(): void {
    $this->config('system.performance')->set('css.preprocess', FALSE)->save();
    $this->resetAll();
    $this->saveColor();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertNotSame(
      [],
      $this->addressableSheets(),
      'The un-aggregated page no longer exposes the stylesheet either; the '
      . 'defect has spread rather than been fixed.',
    );
  }

  /**
   * The color reaches the page in both modes — it is findability that differs.
   *
   * Without this, a green fix could mean "the sheet is addressable" *or* "the
   * sheet stopped being attached at all", and those are opposite outcomes.
   * Asserting that the value is actually served pins which one happened.
   */
  public function testTheColorIsServedUnderAggregationRegardless(): void {
    $this->enableAggregation();
    $this->saveColor();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertStringContainsString(
      self::COLOR,
      $this->allStylesheetBytes(),
      'The saved color is not being served at all, which is a different and '
      . 'larger failure than the one this class is about.',
    );
  }

  /**
   * Turns CSS aggregation on — the Drupal production default.
   */
  private function enableAggregation(): void {
    $this->config('system.performance')->set('css.preprocess', TRUE)->save();
    $this->resetAll();
  }

  /**
   * Saves one region color through the real writer and regenerates the CSS.
   *
   * Goes through the services the save endpoint uses rather than writing
   * config directly, so the test exercises the same validation, the same key
   * composition and the same file write a real save does.
   */
  private function saveColor(): void {
    $region = (string) array_key_first(
      $this->container->get('apex.regions_provider')->getRegions(),
    );

    $this->assertTrue(
      $this->container->get('apex_color.region_state_writer')->writeState(
        [$region => ['background' => self::COLOR]],
        'apex_theme',
      ),
      'The color could not be saved, so nothing below is measuring the '
      . 'stylesheet contract.',
    );

    $this->container->get('config.factory')->reset('apex_theme.settings');
    $this->assertTrue(
      $this->container->get('apex_color.css_generator')
        ->regenerate(TRUE, 'apex_theme'),
      'The stylesheet was not generated.',
    );
    $this->resetAll();
  }

  /**
   * Every element on the page the Live Editor could use to find its sheet.
   *
   * @return list<string>
   *   Matching stylesheet hrefs, in document order.
   */
  private function addressableSheets(): array {
    $hrefs = [];
    $links = $this->getSession()->getPage()
      ->findAll('css', self::EDITOR_SELECTOR);
    foreach ($links as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }

    return $hrefs;
  }

  /**
   * The concatenated bytes of every stylesheet the page links to.
   *
   * @return string
   *   All served CSS, so a color can be found whether it arrived standalone
   *   or folded into an aggregate.
   */
  private function allStylesheetBytes(): string {
    // Collect every href BEFORE fetching any of them. drupalGet() navigates
    // the session, which detaches the NodeElement collection this loop would
    // otherwise still be iterating - the second getAttribute() then throws
    // "no element matching XPath ...[2]". Read first, fetch second.
    $hrefs = [];
    $links = $this->getSession()->getPage()
      ->findAll('css', 'link[rel="stylesheet"]');
    foreach ($links as $link) {
      $href = (string) $link->getAttribute('href');
      if ($href !== '') {
        $hrefs[] = $href;
      }
    }

    $css = '';
    foreach ($hrefs as $href) {
      $css .= (string) $this->drupalGet($this->getAbsoluteUrl($href));
    }

    return $css;
  }

}
