<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Functional;

use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_display\Traits\ApexDisplayFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: what a visibility mode actually removes from the page.
 *
 * `apex_display` emits no CSS, no JS and no markup of its own. Its whole
 * runtime effect is one `preprocess_page` hook that **unsets render arrays** —
 * `unset($variables['page'][$region])` for every region a mode hides — plus one
 * `preprocess_html` hook that flips two booleans the theme lazily attaches
 * libraries on. Both are gated on `ThemeDetectionService::isApexTheme()`, so
 * neither does anything under a non-APEX theme.
 *
 * Two structural facts shape every assertion below.
 *
 * **The hook exposes five booleans that no APEX template reads.** It sets
 * `show_top_region` … `show_hero_region` and then, separately, unsets the
 * hidden regions. `apex_theme`'s `page.html.twig` decides purely on region
 * content — `{% if page.top_first or page.top_second or page.top_third %}` —
 * so the removal is what enforces visibility and the booleans are an unused
 * convenience API (the hook's own comment says as much). Every assertion here
 * is therefore on markup, not on a variable.
 *
 * **A grouped mode expands to member regions, never to the container.**
 * `getHiddenRegions()` asks `RegionsProviderInterface::getRegionsByGroup()` and
 * unsets `top_first`/`top_second`/`top_third` — not `top_container`, which is a
 * layout-metadata region in `apex.regions.yml` that the theme does not offer
 * for block placement at all. Nothing can be stranded in it, which is why the
 * container wrapper vanishing is a *consequence* of its columns emptying rather
 * than a second removal.
 *
 * The front page is a node created by this fixture, deliberately not `<front>`.
 * Under the testing profile the front page is `/user/login`, where `apex_style`
 * unsets both sidebars and `apex_overlay_login` is in play — measuring region
 * removal there would measure other modules' deliberate overrides.
 *
 * NO FIX. One finding, filed not fixed — the maintainer's call:
 *
 * FINDING (c): **both hooks' cache metadata is inert.** Each builds a
 * `CacheableMetadata` and calls `applyTo($variables)`, but `$variables` in a
 * preprocess hook is the template variable bag, not a render array awaiting
 * bubbling — the renderer collected this element's cacheability before
 * preprocessing ran. `url.path.is_front` is declared by no other file in
 * `modules/apex` or `themes/apex_theme`, and it is absent from the response, so
 * this is measured rather than inferred. Nothing mis-renders today: `url.path`
 * is on the page and is strictly finer than `url.path.is_front`, and other APEX
 * modules put `config:apex_theme.settings` there. But both guarantees belong to
 * someone else, and a module whose entire behavior varies by front-page status
 * currently declares nothing about it.
 * `testTheHooksDeclaredCacheContextNeverReachesTheResponse()` pins it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_display')]
#[RunTestsInSeparateProcesses]
final class RegionVisibilityRenderTest extends ApexThemeBrowserTestBase {

  use ApexDisplayFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_display', 'block', 'node'];

  /**
   * The content type both fixture pages use.
   */
  private const FIXTURE_TYPE = 'display_fixture';

  /**
   * The five features, as setting key / wrapper / source region triples.
   *
   * One list rather than three parallel maps, so the three facts about a
   * feature cannot drift apart — and a list of tuples rather than a keyed map
   * so every loop below destructures instead of iterating `$key => $value`. The
   * APEX recursive-domain-guard sniff fires on that shape, and an
   * `is_string($key)` gate over literal keys declared six lines above would be
   * a guard that can never do anything. Rule 23 is about Form / Render / YAML
   * arrays, not this.
   *
   * @var list<array{string, string, string}>
   */
  private const FEATURES = [
    ['display__top_visibility', '#top-container', 'top_first'],
    ['display__bottom_visibility', '#bottom-container', 'bottom_first'],
    ['display__footer_visibility', '#footer-container', 'footer_first'],
    ['display__highlight_visibility', '#highlight', 'highlight'],
    ['display__hero_visibility', '#hero', 'hero'],
  ];

  /**
   * The path of the page that is the site front page.
   */
  private string $frontPage;

  /**
   * The path of an ordinary content page.
   */
  private string $otherPage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType([
      'type' => self::FIXTURE_TYPE,
      'name' => 'Display fixture',
    ]);
    $front = $this->drupalCreateNode(['type' => self::FIXTURE_TYPE]);
    $other = $this->drupalCreateNode(['type' => self::FIXTURE_TYPE]);

    $this->frontPage = $front->toUrl()->toString();
    $this->otherPage = $other->toUrl()->toString();

    $this->config('system.site')
      ->set('page.front', '/node/' . $front->id())
      ->save();

    foreach (self::FEATURES as [, , $region]) {
      $this->placeRegionBlock($region, $this->probeId($region));
    }
    $this->rebuildAll();
  }

  /**
   * The block entity ID this fixture places in a given region.
   *
   * @param string $region
   *   The APEX region machine name.
   *
   * @return string
   *   The block entity ID.
   */
  private function probeId(string $region): string {
    return 'apex_display_probe_' . $region;
  }

  /**
   * Asserts a wrapper's presence on both fixture pages.
   *
   * @param string $wrapper
   *   The CSS selector to look for.
   * @param bool $onFront
   *   Whether it should exist on the front page.
   * @param bool $elsewhere
   *   Whether it should exist on the ordinary page.
   */
  private function assertWrapper(
    string $wrapper,
    bool $onFront,
    bool $elsewhere,
  ): void {
    $assert = $this->assertSession();

    $this->drupalGet($this->frontPage);
    $onFront
      ? $assert->elementExists('css', $wrapper)
      : $assert->elementNotExists('css', $wrapper);

    $this->drupalGet($this->otherPage);
    $elsewhere
      ? $assert->elementExists('css', $wrapper)
      : $assert->elementNotExists('css', $wrapper);
  }

  /**
   * With nothing stored, every grouped region renders on every page.
   *
   * The baseline, and it is the fallback branch rather than a stored value:
   * `apex_theme` seeds none of the five keys, so `readVisibility()` reads NULL
   * and returns `VISIBLE_ALL` for all of them. A default install therefore
   * hides nothing, which is the only acceptable behavior for a module the theme
   * hard-depends on.
   */
  public function testNothingIsHiddenWhenNothingIsStored(): void {
    $settings = $this->config('apex_theme.settings');
    foreach (self::FEATURES as [$key, $wrapper]) {
      $this->assertNull($settings->get($key), $key . ' is seeded.');
      $this->assertWrapper($wrapper, TRUE, TRUE);
    }
  }

  /**
   * Home-only keeps each region on the front page and drops it elsewhere.
   *
   * All five modes at once, because the interesting failure is a mis-mapped
   * setting rather than a broken match arm — `getHiddenRegions()` hard-codes
   * which key expands to which region group, and a copy-paste there would show
   * up as one region following another's setting.
   */
  public function testHomeOnlyKeepsEachRegionOnTheFrontPageOnly(): void {
    foreach (self::FEATURES as [$key, $wrapper]) {
      $this->setDisplaySettings([
        [$key, RegionVisibilityInterface::VISIBLE_HOME_ONLY],
      ]);
      $this->assertWrapper($wrapper, TRUE, FALSE);
      $this->setDisplaySettings([
        [$key, RegionVisibilityInterface::VISIBLE_ALL],
      ]);
    }
  }

  /**
   * All-pages-except-home is the exact inverse of home-only.
   */
  public function testExceptHomeIsTheExactInverse(): void {
    foreach (self::FEATURES as [$key, $wrapper]) {
      $this->setDisplaySettings([
        [$key, RegionVisibilityInterface::VISIBLE_EXCEPT_HOME],
      ]);
      $this->assertWrapper($wrapper, FALSE, TRUE);
      $this->setDisplaySettings([
        [$key, RegionVisibilityInterface::VISIBLE_ALL],
      ]);
    }
  }

  /**
   * Hiding a group removes every column in it, not just the populated one.
   *
   * The expansion `getRegionsByGroup()` performs, stated as markup: three
   * blocks in three different top columns, one setting, all three gone. A
   * per-region implementation would have hidden only the one the setting was
   * named after.
   */
  public function testHidingGroupRemovesEveryColumnInIt(): void {
    $second = $this->placeRegionBlock('top_second', 'apex_display_top_second');
    $third = $this->placeRegionBlock('top_third', 'apex_display_top_third');
    $this->setDisplaySettings([
      ['display__top_visibility', RegionVisibilityInterface::VISIBLE_HOME_ONLY],
    ]);

    $assert = $this->assertSession();
    $this->drupalGet($this->frontPage);
    $assert->elementExists('css', '#top-container');
    $assert->elementExists('css', $second);
    $assert->elementExists('css', $third);

    $this->drupalGet($this->otherPage);
    $assert->elementNotExists('css', '#top-container');
    $assert->elementNotExists('css', $second);
    $assert->elementNotExists('css', $third);
  }

  /**
   * Hiding one group leaves every other group alone.
   *
   * Isolation, and the cheapest guard against the mistake this hook is shaped
   * to make: it mutates a shared `$variables['page']` array in place, so an
   * over-broad unset would take neighbors with it and every single-region test
   * above would still pass.
   */
  public function testHidingOneGroupLeavesTheOthersAlone(): void {
    $this->setDisplaySettings([
      ['display__top_visibility', RegionVisibilityInterface::VISIBLE_HOME_ONLY],
    ]);

    $this->drupalGet($this->otherPage);
    $assert = $this->assertSession();
    $assert->elementNotExists('css', '#top-container');
    $assert->elementExists('css', '#bottom-container');
    $assert->elementExists('css', '#footer-container');
    $assert->elementExists('css', '#highlight');
    $assert->elementExists('css', '#hero');
  }

  /**
   * A hidden region leaves no wrapper, no inner and no block behind.
   *
   * "Hidden" here means removed from the render array, not styled away — the
   * hook's own comment claims exactly this and it is worth pinning, because an
   * empty `<div id="top-container">` would still take grid space, still be read
   * by assistive technology, and still satisfy a laxer assertion.
   */
  public function testHiddenRegionLeavesNothingBehind(): void {
    $this->setDisplaySettings([
      ['display__highlight_visibility', RegionVisibilityInterface::VISIBLE_HOME_ONLY],
    ]);

    $this->drupalGet($this->otherPage);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', '#highlight');
    $assert->elementNotExists('css', '#highlight-inner');
    $assert->elementNotExists('css', '#block-apex-display-probe-highlight');
  }

  /**
   * The hero region obeys `display__hero_visibility`.
   *
   * The render-side half of the form class's FINDING (a). The enforcement was
   * always complete — `display__hero_visibility` expands to the `hero`
   * region and the markup goes — and what was missing until the Stage 1 walk of
   * 2026-08-13 was any way to reach it but the config write this test performs.
   * The form now carries the select; this half is unchanged and stays as the
   * proof the two ends still meet.
   */
  public function testTheHeroRegionObeysTheWelcomeSetting(): void {
    $this->setDisplaySettings([
      ['display__hero_visibility', RegionVisibilityInterface::VISIBLE_EXCEPT_HOME],
    ]);

    $this->drupalGet($this->frontPage);
    $this->assertSession()->elementNotExists('css', '#hero');

    $this->drupalGet($this->otherPage);
    $this->assertSession()->elementExists('css', '#hero');
  }

  /**
   * An unknown stored value falls back to visible rather than to hidden.
   *
   * `isRegionVisible()`'s `default => TRUE` arm, reached through config that no
   * form could produce — a stale import, a hand-edited YAML, a widened Range.
   * The direction matters: failing open means a bad value shows content that
   * should be hidden, failing closed would silently delete a site's footer.
   */
  public function testAnUnknownStoredValueFallsBackToVisible(): void {
    $this->setDisplaySettings([['display__footer_visibility', 99]]);

    $this->assertWrapper('#footer-container', TRUE, TRUE);
  }

  /**
   * FINDING (c): the hook's cache metadata never reaches the response.
   *
   * `preprocessPage()` builds a `CacheableMetadata` with
   * `['theme', 'url.path.is_front']` and `config:apex_theme.settings` and calls
   * `applyTo($variables)`. That is a no-op. `$variables` in a preprocess hook
   * is the template variable bag, not a render array awaiting bubbling — the
   * renderer collected this element's cacheability before preprocessing ran and
   * never reads `$variables['#cache']` again. `preprocessHtml()` does the same
   * thing with the same result.
   *
   * `url.path.is_front` is declared by no other file in `modules/apex` or
   * `themes/apex_theme`, so its absence from the response is proof rather than
   * inference. The assertion is written the way it is — pinning the *absence* —
   * because that is today's behavior; when the metadata is moved somewhere that
   * bubbles, this is the test that turns red and says so.
   *
   * **Correctness today is accidental, not absent.** `url.path` is in the
   * response, and it is strictly finer than `url.path.is_front`, so the front
   * page and every other page already land in different cache entries — the
   * feature cannot mis-serve. The tag half is covered the same way, by other
   * APEX modules putting `config:apex_theme.settings` on the page, which is why
   * `testSavingSettingInvalidatesTheRenderedPages()` below passes. Neither
   * guarantee is this module's, and neither is declared by it.
   */
  public function testTheHooksDeclaredCacheContextNeverReachesTheResponse(): void {
    $this->drupalGet($this->otherPage);

    $contexts = explode(
      ' ',
      (string) $this->getSession()->getResponseHeader(
        'X-Drupal-Cache-Contexts',
      ),
    );

    $this->assertNotContains('url.path.is_front', $contexts);
    $this->assertContains(
      'url.path',
      $contexts,
      'Nothing separates the front page from the rest any more.',
    );
  }

  /**
   * Changing a setting takes effect without a manual cache clear.
   *
   * The behavior a site builder depends on, asserted end to end: this writes
   * config *without* the fixture's `rebuildAll()`, so only cache invalidation
   * can produce the new markup. Read it together with FINDING (c) above — the
   * `config:apex_theme.settings` tag that makes this work is on the page
   * courtesy of other APEX modules, not of this hook's inert `applyTo()`.
   */
  public function testSavingSettingInvalidatesTheRenderedPages(): void {
    $this->drupalGet($this->otherPage);
    $this->assertSession()->elementExists('css', '#footer-container');

    $this->config('apex_theme.settings')
      ->set(
        'display__footer_visibility',
        RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      )
      ->save();

    $this->drupalGet($this->otherPage);
    $this->assertSession()->elementNotExists('css', '#footer-container');
  }

  /**
   * File extension icons are off until the setting turns them on.
   *
   * The library is attached from the theme's `html.html.twig`, not from the
   * hook — the hook only sets the boolean the template branches on — so this is
   * the only place the two halves are checked against each other.
   */
  public function testFileExtensionIconsAreOffUntilEnabled(): void {
    $this->drupalGet($this->otherPage);
    $this->assertSession()->responseNotContains(
      'apex_display/js/file-extensions.js',
    );

    $this->setDisplaySettings([['display__file_extensions_on', TRUE]]);
    $this->drupalGet($this->otherPage);
    $this->assertSession()->responseContains(
      'apex_display/js/file-extensions.js',
    );
  }

  /**
   * Clickable image detection is off until the setting turns it on.
   */
  public function testClickableImagesAreOffUntilEnabled(): void {
    $this->drupalGet($this->otherPage);
    $this->assertSession()->responseNotContains(
      'apex_display/js/clickable-images.js',
    );

    $this->setDisplaySettings([['display__clickable_images_on', TRUE]]);
    $this->drupalGet($this->otherPage);
    $this->assertSession()->responseContains(
      'apex_display/js/clickable-images.js',
    );
  }

  /**
   * The module path reaches drupalSettings only when file icons are on.
   *
   * `file-extensions.js` builds the icon's `url()` from this value and sets it
   * as `--apex-file-icon`, so it is the one thing the feature cannot work
   * without — and the
   * hook passes it under the same condition that attaches the library. The
   * second half asserts the negative: the other feature does not drag the
   * setting along with it.
   */
  public function testTheModulePathIsPassedOnlyWithTheFileIconFeature(): void {
    $this->setDisplaySettings([['display__clickable_images_on', TRUE]]);
    $this->drupalGet($this->otherPage);
    $this->assertArrayNotHasKey('apex_display', $this->getDrupalSettings());

    $this->setDisplaySettings([['display__file_extensions_on', TRUE]]);
    $this->drupalGet($this->otherPage);
    // The install path differs by site (modules/apex or modules/contrib/apex),
    // so the expectation comes from the extension list.
    $this->assertSame(
      '/' . $this->container->get('extension.list.module')->getPath('apex_display'),
      $this->getDrupalSettings()['apex_display']['modulePath'],
    );
  }

}
