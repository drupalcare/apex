<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The whole apex_color product, end to end: a stored color reaching the page.
 *
 * The module has no UI of its own (the Live Editor is apex_color_editor's).
 * It ships a CSS publication pipeline: per-region colors are read from the
 * APEX theme's settings, rendered through the parent's shared
 * RegionVariableCssRenderer, written to public://apex/region-colors.css and
 * swapped into the `region-colors` library in place of a placeholder. Each
 * step only exists once a page is assembled:
 *
 *   1. The swap is a hook_library_info_alter() run inside
 *      LibraryDiscoveryParser::parseLibraryInfo(), before core normalizes
 *      entries; only a real request proves the raw entry (no 'data' or
 *      'type') renders as a <link>.
 *   2. RegionColorCssService::attach() regenerates a missing file within one
 *      request: page_attachments_alter writes it, library discovery is
 *      cleared and the asset resolver must then see the new URL.
 *   3. hook_css_alter() moves the sheet to CSS_AGGREGATE_THEME weight 999 so
 *      it overrides predefined schemes.
 *   4. All three hooks are gated on ThemeDetectionService, which keeps APEX
 *      CSS off other themes' pages.
 *
 * Expectations are read back from RegionsProviderInterface, the owner of the
 * selectors and variables; a restated copy would pass while the product
 * painted the wrong element.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color')]
#[RunTestsInSeparateProcesses]
final class RegionColorCssPipelineTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * Declared even though the APEX theme already depends on apex_color, so a
   * theme that dropped the dependency cannot leave the negative assertions
   * passing for the wrong reason.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color'];

  /**
   * The generated stylesheet's URI, as RegionColorCssService writes it.
   */
  private const CSS_URI = 'public://apex/region-colors.css';

  /**
   * A region to paint. Any 'individual' region with no parent group would do.
   */
  private const REGION = 'header';

  /**
   * Colors to store, as [attribute, value] pairs.
   *
   * Two, from different UI categories, so the assertions cover the attribute
   * to CSS variable mapping. A list of pairs rather than a keyed map because
   * the recursive-domain-guard sniff would demand a dead is_string() guard.
   */
  private const COLORS = [
    ['background', '#123456'],
    ['link', '#abcdef'],
  ];

  /**
   * Nothing is published while no region color is stored.
   *
   * RegionColorCssService::regenerate() returns early on empty CSS and
   * attach() adds no library when the file is absent. The placeholder exists
   * only to give hook_library_info_alter() a key to replace, so it must never
   * ship either.
   */
  public function testNoStoredColorsPublishNothing(): void {
    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertFalse(
      $this->cssFileExists(),
      'An empty color set wrote a stylesheet anyway.',
    );
    $this->assertSame(
      [],
      $this->regionColorStylesheetHrefs(),
      'A stylesheet was linked with no region colors stored.',
    );
    $this->assertSession()->responseNotContains('region-colors-placeholder.css');
  }

  /**
   * A stored color reaches the page on the very next request.
   *
   * This is the self-heal path in RegionColorCssService::attach(): config
   * exists, the file does not, and the request must produce it. No
   * rebuildAll() after the write, which would fire apex_color_cache_flush()
   * and regenerate the file before the browser asks.
   */
  public function testTheFirstRequestSelfHealsTheMissingStylesheet(): void {
    $this->storeRegionColors();
    $this->assertFalse(
      $this->cssFileExists(),
      'The stylesheet existed before any request generated it.',
    );

    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertTrue(
      $this->cssFileExists(),
      'The request did not regenerate the missing stylesheet.',
    );

    $hrefs = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $hrefs, 'Expected exactly one region-colors sheet.');
    // Busting is core's `AssetQueryStringInterface` alone (a query string in
    // the path made core refuse to aggregate the file; see
    // ApexCssFileManagerInterface). Asserting the value core currently holds
    // pins the mechanism, not a timestamp.
    $this->assertStringEndsWith(
      '?' . $this->container->get('asset.query_string')->get(),
      $hrefs[0],
      'The self-healed stylesheet is served without core\'s cache buster, so '
      . 'a browser holding the previous copy will not re-fetch it.',
    );
    $this->assertSession()->responseNotContains('region-colors-placeholder.css');
  }

  /**
   * The published CSS paints the selectors and variables the providers own.
   *
   * Fetched over HTTP rather than read off disk: a file that exists but is not
   * served (wrong stream wrapper, .htaccess or library path) is what a disk
   * read would miss.
   *
   * The layer matters as much as the values: `apex.region-colors` is the last
   * rung of the ladder declared by apex/layers, which is how admin colors beat
   * a predefined scheme without `!important`.
   */
  public function testThePublishedCssPaintsTheCanonicalSelectorsAndVariables(): void {
    $this->storeRegionColors();
    $this->drupalGet('user/login');

    $hrefs = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $hrefs);

    $this->drupalGet($this->getAbsoluteUrl($hrefs[0]));
    $this->assertSession()->statusCodeEquals(200);
    $css = $this->getSession()->getPage()->getContent();

    $this->assertStringContainsString('@layer apex.region-colors {', $css);

    $regions = $this->container->get('apex.regions_provider');
    foreach ($regions->buildRegionSelectors(self::REGION) as $selector) {
      $this->assertStringContainsString(
        $selector,
        $css,
        sprintf('The published CSS never paints %s.', $selector),
      );
    }
    foreach (self::COLORS as [$attribute, $value]) {
      $this->assertStringContainsString(
        $regions->getColorAttributeCssVar($attribute) . ': ' . $value . ';',
        $css,
        sprintf('The %s color was not published.', $attribute),
      );
    }
  }

  /**
   * A stored background also paints real properties, so it beats a gradient.
   *
   * The variable alone is not enough: `--r-background` feeds
   * `background-color`, but a gradient scheme emits `background-image`
   * with `background-color: transparent`, hiding the chosen color under an
   * opaque image. So `RegionColorCssService` also emits `background-color` and
   * `background-image: none`, as `apex_region_backgrounds` does. Precedence
   * comes from the ladder: `apex.schemes` (6) < `apex.region-colors` (7) <
   * `apex.region-backgrounds` (8).
   *
   * Both halves matter: `background` must produce the properties and `link`
   * must not, or a service emitting `background-color` for every attribute
   * would pass.
   */
  public function testAStoredBackgroundAlsoPaintsRealProperties(): void {
    $this->storeRegionColors();
    $this->drupalGet('user/login');

    $hrefs = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $hrefs);

    $this->drupalGet($this->getAbsoluteUrl($hrefs[0]));
    $this->assertSession()->statusCodeEquals(200);
    $css = $this->getSession()->getPage()->getContent();

    // Read the expected values from the fixture rather than restating them.
    $background = NULL;
    $link = NULL;
    foreach (self::COLORS as [$attribute, $value]) {
      if ($attribute === 'background') {
        $background = $value;
      }
      if ($attribute === 'link') {
        $link = $value;
      }
    }
    $this->assertIsString($background, 'The fixture must store a background.');
    $this->assertIsString($link, 'The fixture must store a non-background.');

    $this->assertStringContainsString(
      'background-color: ' . $background . ';',
      $css,
      'A stored background must paint background-color, not only the variable.',
    );
    $this->assertStringContainsString(
      'background-image: none;',
      $css,
      'A stored background must clear a scheme gradient.',
    );

    // The negative half: no other attribute gets property treatment.
    $this->assertStringNotContainsString(
      'background-color: ' . $link . ';',
      $css,
      sprintf(
        'Only the background attribute may paint properties; %s must stay a '
        . 'variable.',
        $link,
      ),
    );

    // The override sits on the region's selectors inside the same layer.
    $regions = $this->container->get('apex.regions_provider');
    $selector = $regions->getRegionSelector(self::REGION);
    $this->assertStringContainsString(
      $selector . ",\n" . $selector . ' > .apex-container__inner {',
      $css,
      'The override must paint the region and the inner wrapper the scheme '
      . 'gradient clears.',
    );
    $this->assertSame(
      1,
      substr_count($css, '@layer apex.region-colors {'),
      'The override belongs in the existing layer block, not a second one.',
    );
  }

  /**
   * A color stored without ever meeting the form's validator is dropped.
   *
   * `RegionColorStateWriter` guards one POST endpoint only; `drush
   * config:set`, config import, snapshots, migrations and form alters write
   * `color__*` without it, and the value is served to every anonymous visitor.
   * This test writes straight to config and asserts the published stylesheet
   * is clean.
   *
   * A good color is stored beside the hostile one: otherwise nothing would be
   * published and every assertion would pass on an empty page, and one bad
   * value must not cost the site its legitimate colors.
   */
  public function testAConfigWriteThatBypassedTheFormCannotInjectCss(): void {
    $payload = 'red;} html{display:none} .x{a:b';
    $this->config('apex_theme.settings')
      ->set('color__' . self::REGION . '_background', '#123456')
      ->set('color__' . self::REGION . '_link', $payload)
      ->save();

    $this->drupalGet('user/login');
    $hrefs = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $hrefs, 'The stylesheet was not published.');

    $this->drupalGet($this->getAbsoluteUrl($hrefs[0]));
    $this->assertSession()->statusCodeEquals(200);
    $css = $this->getSession()->getPage()->getContent();

    $regions = $this->container->get('apex.regions_provider');
    $this->assertStringContainsString(
      $regions->getColorAttributeCssVar('background') . ': #123456;',
      $css,
      'A hostile sibling value cost the region its valid color.',
    );
    $this->assertStringNotContainsString(
      'display:none',
      $css,
      'Attacker-chosen CSS reached the public stylesheet.',
    );
    $this->assertStringNotContainsString(
      $regions->getColorAttributeCssVar('link'),
      $css,
      'The unvalidated value was emitted instead of being dropped.',
    );
  }

  /**
   * A cache flush republishes changed colors behind a new cache buster.
   *
   * Two halves: writing config alone must not rewrite the file (regeneration
   * is explicit: the editor's save handler and hook_cache_flush), and once
   * rewritten the URL must change or visitors keep the old colors.
   * ApexCssFileManager::write() calls AssetQueryStringInterface::reset(),
   * which moves core's global query string on every asset URL.
   */
  public function testCacheFlushRepublishesChangedColorsWithFreshCacheBuster(): void {
    $this->storeRegionColors();
    $this->drupalGet('user/login');
    $before = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $before);

    // A config write on its own leaves the published file alone.
    $this->config('apex_theme.settings')
      ->set('color__' . self::REGION . '_background', '#0f0f0f')
      ->save();
    $this->drupalGet('user/login');
    $this->assertSame(
      $before,
      $this->regionColorStylesheetHrefs(),
      'A config write republished the stylesheet on its own.',
    );

    // The flush is what republishes it.
    $this->rebuildAll();
    $this->drupalGet('user/login');
    $after = $this->regionColorStylesheetHrefs();
    $this->assertCount(1, $after);
    $this->assertNotSame(
      $before[0],
      $after[0],
      'The republished stylesheet kept the old cache buster.',
    );

    $this->drupalGet($this->getAbsoluteUrl($after[0]));
    $this->assertStringContainsString(
      '#0f0f0f',
      $this->getSession()->getPage()->getContent(),
      'The republished stylesheet does not carry the new color.',
    );
  }

  /**
   * The published stylesheet is not attached under a non-APEX theme.
   *
   * The file stays on disk (switching back must restore the colors), so the
   * only thing between another theme's pages and APEX's CSS is the
   * ThemeDetectionService gate in all three hooks, which this asserts.
   */
  public function testRegionColorsAreSkippedUnderNonApexTheme(): void {
    $this->storeRegionColors();
    $this->drupalGet('user/login');
    $this->assertCount(1, $this->regionColorStylesheetHrefs());

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertTrue(
      $this->cssFileExists(),
      'Switching themes deleted the published stylesheet.',
    );
    $this->assertSame(
      [],
      $this->regionColorStylesheetHrefs(),
      'Region colors were pushed onto a page another theme rendered.',
    );
  }

  /**
   * Region colors are the last stylesheet the page loads.
   *
   * The library declares weight 999 and hook_css_alter() moves the sheet into
   * CSS_AGGREGATE_THEME, because LibraryDiscoveryParser::buildByExtension()
   * stamps every module sheet CSS_AGGREGATE_DEFAULT, which would sort admin
   * colors before the theme's CSS and the predefined schemes.
   */
  public function testRegionColorsAreTheLastStylesheetOnThePage(): void {
    $this->storeRegionColors();
    $this->drupalGet('user/login');

    $all = $this->stylesheetHrefs();
    // More than one, or "last" proves no ordering.
    $this->assertGreaterThan(1, count($all));
    $this->assertStringContainsString(
      'region-colors.css',
      end($all),
      'A stylesheet loads after the region colors and can override them.',
    );
  }

  /**
   * Stores the test's colors in the APEX theme's settings.
   *
   * Written straight to config; the form is apex_color_editor's.
   */
  private function storeRegionColors(): void {
    $config = $this->config('apex_theme.settings');
    foreach (self::COLORS as [$attribute, $value]) {
      $config->set('color__' . self::REGION . '_' . $attribute, $value);
    }
    $config->save();
  }

  /**
   * Whether the generated stylesheet is currently on disk.
   */
  private function cssFileExists(): bool {
    $path = $this->container->get('file_system')->realpath(self::CSS_URI);
    // Writes happen in the browser's process, so drop stale stat results.
    clearstatcache(TRUE, (string) $path);

    return is_string($path) && is_file($path);
  }

  /**
   * Returns the href of every region-colors stylesheet on the current page.
   *
   * @return list<string>
   *   Hrefs in document order; empty when none is linked.
   */
  private function regionColorStylesheetHrefs(): array {
    $hrefs = [];
    foreach ($this->stylesheetHrefs() as $href) {
      // The placeholder matches too: shipping it is a failed swap, not an
      // absence.
      if (str_contains($href, 'region-colors')) {
        $hrefs[] = $href;
      }
    }

    return $hrefs;
  }

  /**
   * Returns every stylesheet URL on the current page, in document order.
   *
   * @return list<string>
   *   The href attribute of each <link rel="stylesheet">.
   */
  private function stylesheetHrefs(): array {
    $hrefs = [];
    $links = $this->getSession()->getPage()->findAll(
      'css',
      'link[rel="stylesheet"]',
    );
    foreach ($links as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }

    return $hrefs;
  }

}
