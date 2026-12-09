<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\image\Entity\ImageStyle;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_performance\Traits\PerformanceSchemaTrait;
use Drupal\Tests\image\Kernel\ImageFieldCreationTrait;
use Drupal\Tests\TestFileCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: seven independent features that only exist in a response.
 *
 * Every one of this module's outputs is something a rendered page carries and
 * a render array cannot prove: five libraries whose *files* have to arrive
 * (core resolves library names to URLs, so the name never appears in the HTML),
 * a `<script type="speculationrules">` whose JSON is parsed by the browser, a
 * pair of `<link rel="preconnect">` elements per origin, a `<style>` block that
 * only `HtmlResponseAttachmentsProcessor` turns into markup, a `drupalSettings`
 * payload the facade JS reads, and an LCP `<link rel="preload">` emitted from
 * inside `hook_preprocess_image()` — the only one that depends on what is on
 * the page rather than on a setting.
 *
 * The property this class exists to hold is stated in `ApexPerformanceHooks`
 * and asserted nowhere else: **each feature is independently gated, with no
 * dependencies between features.** A single positive test per feature stays
 * green if a refactor made one toggle switch on two things, so the baseline
 * here is negative — nothing at all with everything off — and each toggle is
 * then asserted to bring exactly its own asset and no other.
 *
 * TWO FINDINGS, both FIXED in the row-24 walk (2026-08-15):
 *
 * FINDING (b), fixed: **`performance__embed_facades_on` alone attached the
 * facade library and payload, even with both providers off and no custom
 * selector.** The attach now also requires a target, and
 * `testNothingShipsUntilSomethingCanBeFaced()` asserts both halves — nothing
 * ships with nothing selected, and each of the three targets independently
 * brings it back.
 *
 * FINDING (c), fixed: **`ResourceHintsBuilder`'s apex_font check could never be
 * FALSE**, because `apex_font` is a hard dependency that ships its own
 * `ApexFontFeatureProvider`. The registry dependency is gone and the filter is
 * unconditional; see `ResourceHintsBuilderTest`, where the old assertion had
 * been exercising only the impossible branch.
 *
 * A non-finding worth recording, because it looked like one:
 * `FontMetricOverridesBuilder` skips any category whose font YAML declares no
 * `metric_overrides`, which reads like a feature that silently does nothing for
 * some fonts. All 133 shipped definitions — 48 global, 34 heading, 26 site-name
 * and 25 special — declare a full set, and every one of the four
 * `--apex-font-*-fallback` variables the builder writes is read by real CSS in
 * `apex_font`, at `@layer apex.base`, which the injected `apex.utilities` block
 * correctly wins over. Checked before it was written up rather than after.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_performance')]
#[RunTestsInSeparateProcesses]
final class PerformanceRenderTest extends ApexThemeBrowserTestBase {

  use ImageFieldCreationTrait;
  use PerformanceSchemaTrait;
  use TestFileCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_performance', 'node', 'image'];

  /**
   * The injected style tag, as ApexInlineCssInjector labels it.
   */
  private const STYLE_TAG = 'style[data-apex-performance="font-metrics"]';

  /**
   * The cascade layer the font metric CSS is injected into.
   */
  private const LAYER_OPEN = '@layer apex.utilities{';

  /**
   * The drupalSettings branch the embed facade JS reads.
   */
  private const PAYLOAD = 'apexPerformance';

  /**
   * The content type this class renders its pages with.
   */
  private const FIXTURE_TYPE = 'performance_fixture';

  /**
   * The image field carrying the LCP candidates.
   */
  private const IMAGE_FIELD = 'field_apex_lcp_image';

  /**
   * The image style the LCP tests flag.
   */
  private const LCP_STYLE = 'large';

  /**
   * A font whose YAML carries a full set of Capsize metric overrides.
   */
  private const METRIC_FONT = 'apex-roboto';

  /**
   * The path of an ordinary content page.
   */
  private string $page;

  /**
   * {@inheritdoc}
   *
   * Deliberately not `<front>`. Under the testing profile the front page is
   * `/user/login`, which several APEX modules treat as a special case; an
   * ordinary node is what a visitor actually sees and what these features are
   * meant to speed up.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType([
      'type' => self::FIXTURE_TYPE,
      'name' => 'Performance fixture',
    ]);
    $node = $this->drupalCreateNode(['type' => self::FIXTURE_TYPE]);
    $this->page = $node->toUrl()->toString();
  }

  /**
   * With every toggle off, this module adds nothing to the page.
   *
   * The baseline every other test is measured against, and the only assertion
   * that can catch a feature that started shipping unconditionally. It is also
   * the state of a fresh install — the schema defaults every toggle to FALSE —
   * so this is what a site that never opened the settings page gets.
   */
  public function testNothingIsAttachedWhenEveryToggleIsOff(): void {
    $this->drupalGet($this->page);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $this->assertSame([], $this->moduleAssetUrls());
    $assert->elementNotExists('css', 'script[type="speculationrules"]');
    $assert->elementNotExists('css', 'link[rel="preconnect"]');
    $assert->elementNotExists('css', self::STYLE_TAG);
    $this->assertArrayNotHasKey(self::PAYLOAD, $this->getDrupalSettings());
  }

  /**
   * Each library toggle brings exactly its own asset and no other.
   *
   * The independence property, stated per feature. A positive-only suite would
   * stay green if one toggle started attaching two libraries; the negative half
   * — every *other* module asset absent — is what actually holds the four
   * features apart.
   *
   * @param string $toggle
   *   The theme setting that gates the library.
   * @param string $asset
   *   The file name the library resolves to.
   */
  #[DataProvider('libraryToggleProvider')]
  public function testEachToggleAttachesExactlyItsOwnLibrary(
    string $toggle,
    string $asset,
  ): void {
    $this->setValues([$toggle => TRUE]);
    $this->drupalGet($this->page);

    $urls = $this->moduleAssetUrls();
    $this->assertNotEmpty(
      array_filter($urls, static fn (string $url): bool => str_contains($url, $asset)),
      sprintf('%s did not attach %s.', $toggle, $asset),
    );
    foreach ($urls as $url) {
      $this->assertStringContainsString(
        $asset,
        $url,
        sprintf('%s attached an asset it does not gate: %s', $toggle, $url),
      );
    }
  }

  /**
   * The two independently gated libraries, with the file each resolves to.
   *
   * The embed facade library is deliberately absent: it ships two files and a
   * payload, and has its own tests below. bfcache and scheduler-yield were
   * deleted 2026-09-27: both toggles gated a library whose entire body
   * dispatched a CustomEvent or exposed a helper that nothing in
   * modules/apex, modules/apex_builder or themes/ ever consumed.
   *
   * @return array<string, array{string, string}>
   *   Toggle and asset file name, keyed by feature.
   */
  public static function libraryToggleProvider(): array {
    return [
      'content visibility' => [
        'performance__content_visibility_on',
        'apex-performance-content-visibility.css',
      ],
      'sizes auto' => [
        'performance__sizes_auto_on',
        'apex-performance-sizes-auto.js',
      ],
    ];
  }

  /**
   * The speculation script carries the mode, the eagerness and the excludes.
   *
   * Decoded rather than matched as a string: core's `Json::encode()` escapes
   * every forward slash to `\/` (and `<`, `>`, `&`, `'`, `"` to their hex
   * escapes) because the payload is emitted verbatim inside an HTML element,
   * so a substring assertion on `/admin/*` would fail against a perfectly
   * correct payload. What has to be true is that the browser's JSON parser
   * gets the right rule, and that is what decoding measures.
   */
  public function testTheSpeculationScriptCarriesTheModeEagernessAndExcludes(): void {
    $this->setValues([
      'performance__speculation_rules_on' => TRUE,
      'performance__speculation_rules_mode' => 'prerender',
      'performance__speculation_rules_eagerness' => 'conservative',
    ]);
    $this->drupalGet($this->page);

    $rules = $this->speculationRules();
    $this->assertSame(['prerender'], array_keys($rules));
    $rule = $rules['prerender'][0];
    $this->assertSame('document', $rule['source']);
    $this->assertSame('conservative', $rule['eagerness']);
    $this->assertSame(['href_matches' => '/*'], $rule['where']['and'][0]);

    $excluded = $rule['where']['and'][1]['not']['href_matches'];
    $this->assertContains('/admin/*', $excluded);
    $this->assertContains('/user/logout', $excluded);
    $this->assertContains('/node/*/edit', $excluded);
  }

  /**
   * User exclude patterns are appended to the defaults, not substituted.
   *
   * The distinction a Unit test on the builder also makes, but here it is the
   * whole safety story of the feature: a site that adds `/cart/*` must not
   * thereby start prerendering `/user/logout`, which for `prerender` means
   * actually executing the logout.
   */
  public function testUserExcludePatternsAreAppendedToTheDefaults(): void {
    $this->setValues([
      'performance__speculation_rules_on' => TRUE,
      'performance__speculation_rules_exclude' => "/cart/*\n\n  /checkout/*  ",
    ]);
    $this->drupalGet($this->page);

    $excluded = $this->speculationRules()['prefetch'][0]['where']['and'][1]['not']['href_matches'];
    $this->assertContains('/admin/*', $excluded);
    $this->assertContains('/cart/*', $excluded);
    // Trimmed, and the blank line dropped rather than stored as an empty
    // pattern — an empty href_matches would match everything and disable the
    // whole rule.
    $this->assertContains('/checkout/*', $excluded);
    $this->assertNotContains('', $excluded);
  }

  /**
   * An exclude pattern cannot break out of the speculation script element.
   *
   * The setting is a free-text area written by anyone with `administer themes`
   * and is emitted verbatim inside a `<script>`, which makes it an HTML sink.
   * `Json::encode()` sets `JSON_HEX_TAG` so `<` and `>` become `<` /
   * `>` and the literal string `</script>` can never appear in the
   * response. Asserted on the raw HTML, because the decoded value is
   * *supposed* to still contain the characters — escaping, not stripping, is
   * the correct behavior.
   */
  public function testAnExcludePatternCannotBreakOutOfTheSpeculationScript(): void {
    $this->setValues([
      'performance__speculation_rules_on' => TRUE,
      'performance__speculation_rules_exclude' => '</script><script>alert(1)</script>',
    ]);
    $this->drupalGet($this->page);

    $script = $this->getSession()->getPage()
      ->find('css', 'script[type="speculationrules"]');
    $this->assertNotNull($script);
    $this->assertStringNotContainsString(
      '</script>',
      (string) $script->getHtml(),
      'The exclude pattern closed the script element.',
    );
    // The pattern still round-trips through the JSON parser intact.
    $excluded = $this->speculationRules()['prefetch'][0]['where']['and'][1]['not']['href_matches'];
    $this->assertContains('</script><script>alert(1)</script>', $excluded);
  }

  /**
   * Each origin emits both a preconnect and a dns-prefetch.
   *
   * Two hints per origin on purpose — `dns-prefetch` is the fallback for
   * browsers without `preconnect` — and the `crossorigin` attribute belongs to
   * the preconnect alone. A refactor that emitted one hint would leave the
   * feature working on every modern browser and silently drop the fallback.
   */
  public function testResourceHintsEmitAPreconnectAndADnsPrefetchPerOrigin(): void {
    $this->setValues([
      'performance__resource_hints_on' => TRUE,
      'performance__resource_hints_origins' => "https://cdn.example.com\nhttps://api.example.org",
    ]);
    $this->drupalGet($this->page);

    $assert = $this->assertSession();
    foreach (['https://cdn.example.com', 'https://api.example.org'] as $origin) {
      $assert->elementExists(
        'css',
        'link[rel="preconnect"][href="' . $origin . '"][crossorigin="anonymous"]',
      );
      $assert->elementExists(
        'css',
        'link[rel="dns-prefetch"][href="' . $origin . '"]',
      );
    }
  }

  /**
   * Nothing that is not an http(s) origin ever reaches a hint href.
   *
   * The trust boundary: the origins list is free text, and every entry lands
   * verbatim in a `href` attribute. `normalizeOrigin()` requires a scheme and a
   * host and allowlists http/https, which is what rejects `javascript:`, a
   * protocol-relative `//evil.example`, and a bare path — and it also *strips*
   * the path, query and fragment, so a pasted full URL becomes a bare origin
   * rather than a hint pointing at one page.
   */
  public function testAnUnsafeOriginNeverReachesAHintHref(): void {
    $this->setValues([
      'performance__resource_hints_on' => TRUE,
      'performance__resource_hints_origins' => implode("\n", [
        'javascript:alert(1)',
        '//evil.example.com',
        '/local/path',
        'data:text/html,<script>alert(1)</script>',
        'https://good.example.com/some/path?q=1#frag',
      ]),
    ]);
    $this->drupalGet($this->page);

    $hrefs = $this->hintHrefs();
    $this->assertSame(
      ['https://good.example.com', 'https://good.example.com'],
      $hrefs,
      'A rejected origin reached a hint href, or the path was not stripped.',
    );
  }

  /**
   * The origins apex_font already owns are never emitted twice.
   *
   * The cross-module half, and the reason `ResourceHintsBuilder` holds the
   * feature registry at all. `apex_font` is a hard dependency of this module,
   * so its origins are always covered; a duplicate `preconnect` to the same
   * host is not merely noise — browsers cap the number of speculative
   * connections, so a wasted one displaces a useful one.
   */
  public function testTheOriginsApexFontOwnsAreNeverDuplicated(): void {
    $this->setValues([
      'performance__resource_hints_on' => TRUE,
      'performance__resource_hints_origins' => implode("\n", [
        'https://fonts.googleapis.com',
        'https://fonts.gstatic.com',
        'https://cdn.example.com',
      ]),
    ]);
    $this->drupalGet($this->page);

    $hrefs = $this->hintHrefs();
    $this->assertSame(
      ['https://cdn.example.com', 'https://cdn.example.com'],
      $hrefs,
      'A hint was emitted for an origin apex_font already handles.',
    );
  }

  /**
   * The font metric CSS stays inside its cascade layer.
   *
   * Unit 18's rule, applied to the second module that goes through
   * `ApexInlineCssInjector`: **when a module's output is wrapped by a shared
   * injector, the module can break the wrapper.** The injector wraps whatever
   * string it is handed in `@layer apex.utilities{ ... }`, so one unbalanced
   * brace in the generated `@font-face` block would close the layer early and
   * push everything after it out of the layer system entirely — where, by the
   * layer contract, it beats every layered rule in APEX. Counting braces on the
   * emitted string is cheap and module-agnostic; the scan below finds the
   * layer's *matching* close rather than the last `}` in the file, because the
   * whole point is that a stray brace can close it early.
   */
  public function testTheFontMetricCssStaysInsideItsCascadeLayer(): void {
    $this->setValues([
      'performance__font_metric_overrides_on' => TRUE,
      'font__global' => self::METRIC_FONT,
    ]);
    $this->drupalGet($this->page);

    $css = $this->styleTagContents();
    $this->assertNotSame('', $css, 'No font metric style tag was emitted.');
    $this->assertSame(
      substr_count($css, '{'),
      substr_count($css, '}'),
      'The emitted stylesheet is not brace-balanced.',
    );

    $body = $this->layerBody($css);
    $this->assertStringContainsString('@font-face{', $body);
    $this->assertStringContainsString(':root{', $body);
    $this->assertSame(
      '',
      trim(substr($css, strpos($css, self::LAYER_OPEN) + strlen(self::LAYER_OPEN) + strlen($body) + 1)),
      'CSS was emitted after the cascade layer closed.',
    );
  }

  /**
   * The emitted metrics are the ones the font's YAML declares.
   *
   * The single-source-of-truth half. The three numbers are extracted by
   * Capsize into `apex_font`'s per-font YAML and read at render time; nothing
   * else in the codebase carries them, so a builder that rounded, re-derived or
   * defaulted them would still emit valid CSS that no longer matches the web
   * font it is standing in for — which is CLS reintroduced silently.
   */
  public function testTheEmittedMetricsAreTheOnesTheFontYamlDeclares(): void {
    $this->setValues([
      'performance__font_metric_overrides_on' => TRUE,
      'font__global' => self::METRIC_FONT,
    ]);
    $this->drupalGet($this->page);

    $css = $this->styleTagContents();
    $this->assertStringContainsString('font-family:"apex-fallback-global"', $css);
    // Roboto is sans-serif, so the system stand-in is Arial.
    $this->assertStringContainsString('src:local("Arial")', $css);
    $this->assertStringContainsString('size-adjust:104.9%', $css);
    $this->assertStringContainsString('ascent-override:92.8%', $css);
    $this->assertStringContainsString('descent-override:24.4%', $css);
    $this->assertStringContainsString(
      '--apex-font-global-fallback:"apex-fallback-global",sans-serif',
      $css,
    );
  }

  /**
   * With no font selected, the toggle emits nothing rather than an empty layer.
   *
   * `buildOverrideCss()` returns '' when no category resolves, and
   * `ApexInlineCssInjector::inject()` returns early on an empty string — so the
   * page gets no `<style>` tag at all. The alternative, an injected tag holding
   * only the layer ladder, would be a byte cost on every page of a site that
   * switched the feature on before choosing a font.
   */
  public function testTheToggleAloneEmitsNoStyleTag(): void {
    $this->setValues(['performance__font_metric_overrides_on' => TRUE]);
    $this->drupalGet($this->page);

    $this->assertSession()->elementNotExists('css', self::STYLE_TAG);
  }

  /**
   * The facade payload carries every setting the JS reads.
   *
   * The contract with `apex-performance-embed-facade.js`, and the shape is the
   * assertion: a renamed key reaches the browser as `undefined` and the facade
   * silently falls back, which no PHP-side test can see.
   */
  public function testTheFacadePayloadCarriesEverySettingTheJsReads(): void {
    $this->setValues([
      'performance__embed_facades_on' => TRUE,
      'performance__embed_facades_youtube_on' => TRUE,
      'performance__embed_facades_vimeo_on' => TRUE,
      'performance__embed_facades_custom_selector' => 'iframe[src*="slideshare.net"]',
      'performance__embed_facades_display' => 'play',
      'performance__embed_facades_play_style' => 'minimal',
    ]);
    $this->drupalGet($this->page);

    $this->assertSame(
      ['youtube', 'vimeo', 'customSelector', 'display', 'playStyle'],
      array_keys($this->facadeSettings()),
      'The payload no longer matches the contract the facade JS reads.',
    );
    $this->assertSame(
      [
        'youtube' => TRUE,
        'vimeo' => TRUE,
        'customSelector' => 'iframe[src*="slideshare.net"]',
        'display' => 'play',
        'playStyle' => 'minimal',
      ],
      $this->facadeSettings(),
    );
  }

  /**
   * The site logo URL is passed only for the displays that show it.
   *
   * The one conditional in the payload, and it is a cost decision: the logo URL
   * is looked up from theme settings and shipped in `drupalSettings` on every
   * page, so passing it for the two displays that never render it would be
   * bytes for nothing. Both branches, because only the negative can tell a
   * working condition from one that is always TRUE.
   *
   * A provider is selected throughout, because since FINDING (b) was fixed the
   * payload only ships when something can actually be faced.
   */
  public function testTheSiteLogoUrlIsPassedOnlyForTheDisplaysThatShowIt(): void {
    foreach (['logo', 'thumbnail_logo'] as $display) {
      $this->setValues([
        'performance__embed_facades_on' => TRUE,
        'performance__embed_facades_youtube_on' => TRUE,
        'performance__embed_facades_display' => $display,
      ]);
      $this->drupalGet($this->page);
      $this->assertArrayHasKey(
        'logoUrl',
        $this->facadeSettings(),
        sprintf('The %s display did not receive the logo URL.', $display),
      );
    }

    foreach (['thumbnail', 'play'] as $display) {
      $this->setValues([
        'performance__embed_facades_on' => TRUE,
        'performance__embed_facades_youtube_on' => TRUE,
        'performance__embed_facades_display' => $display,
      ]);
      $this->drupalGet($this->page);
      $this->assertArrayNotHasKey(
        'logoUrl',
        $this->facadeSettings(),
        sprintf('The %s display shipped a logo URL it never renders.', $display),
      );
    }
  }

  /**
   * With nothing selected, the facade assets do not ship at all. FINDING (b).
   *
   * This assertion used to state the opposite and was headed "filed, not
   * fixed": `pageAttachmentsAlter()` gated the attach on the parent toggle
   * alone, while both provider flags and the custom selector default to
   * FALSE/''. So "facades enabled, nothing selected" — what a site builder gets
   * by checking one box and saving — shipped a 298-line stylesheet, a 425-line
   * script and a `drupalSettings` branch that provably could not act: the
   * behavior builds an empty selector list and returns at
   * `if (selectors.length === 0)`, and the stylesheet only ever matches classes
   * that behavior creates. Measured on dd.local before the fix — the state
   * shipped both files and a payload reading
   * `{"youtube":false,"vimeo":false,"customSelector":""}`.
   *
   * The attach now also requires a target. The three positive cases below are
   * what keeps the new condition from being a blanket "off".
   */
  public function testNothingShipsUntilSomethingCanBeFaced(): void {
    $this->setValues(['performance__embed_facades_on' => TRUE]);
    $this->drupalGet($this->page);

    $this->assertSame(
      [],
      $this->moduleAssetUrls(),
      'The facade assets shipped with no provider and no custom selector.',
    );
    $this->assertArrayNotHasKey(
      self::PAYLOAD,
      $this->getDrupalSettings(),
      'The facade payload shipped with nothing for it to match.',
    );

    // Each of the three targets independently brings the assets back.
    $targets = [
      'performance__embed_facades_youtube_on' => TRUE,
      'performance__embed_facades_vimeo_on' => TRUE,
      'performance__embed_facades_custom_selector' => 'iframe[src*="x.test"]',
    ];
    foreach ($targets as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $this->setValues([
        'performance__embed_facades_on' => TRUE,
        'performance__embed_facades_youtube_on' => FALSE,
        'performance__embed_facades_vimeo_on' => FALSE,
        'performance__embed_facades_custom_selector' => '',
        $key => $value,
      ]);
      $this->drupalGet($this->page);
      $this->assertNotEmpty(
        $this->moduleAssetUrls(),
        sprintf('%s alone did not bring the facade assets.', $key),
      );
    }
  }

  /**
   * The LCP preload link and the two image attributes arrive together.
   *
   * Three outputs from one hook, and they are only correct as a set: the
   * `<link rel="preload">` tells the browser to fetch early,
   * `fetchpriority="high"` tells it to fetch first, and `loading` is forced
   * back to `eager` because core makes styled images lazy by default and lazy
   * plus high priority are contradictory instructions. A preload emitted while
   * the image stayed `loading="lazy"` would measurably *slow* the LCP.
   */
  public function testTheLcpPreloadLinkAndTheImageAttributesArriveTogether(): void {
    $this->enableLcpPreloadOnStyle();
    $node = $this->createNodeWithImages(1);
    $this->drupalGet($node->toUrl()->toString());

    $assert = $this->assertSession();
    $link = $this->getSession()->getPage()
      ->find('css', 'link[rel="preload"][as="image"]');
    $this->assertNotNull($link, 'No LCP preload link was emitted.');
    $this->assertSame('high', $link->getAttribute('fetchpriority'));
    $this->assertStringContainsString(
      '/styles/' . self::LCP_STYLE . '/',
      (string) $link->getAttribute('href'),
    );

    $assert->elementExists('css', 'img[fetchpriority="high"][loading="eager"]');
    $assert->elementNotExists('css', 'img[fetchpriority="high"][loading="lazy"]');
  }

  /**
   * Only the first eligible image on the page is preloaded.
   *
   * The `$lcpPreloadEmitted` static is the whole feature: LCP is by definition
   * one element, and a preload on every image using the style would tell the
   * browser that all of them are the priority, which is the same as telling it
   * none of them are. Two images on one page is the smallest fixture that can
   * tell "the first" from "every".
   */
  public function testOnlyTheFirstEligibleImageOnThePageIsPreloaded(): void {
    $this->enableLcpPreloadOnStyle();
    $node = $this->createNodeWithImages(2);
    $this->drupalGet($node->toUrl()->toString());

    $this->assertCount(
      1,
      $this->getSession()->getPage()->findAll('css', 'link[rel="preload"][as="image"]'),
      'More than one image on the page was preloaded.',
    );
    $this->assertCount(
      1,
      $this->getSession()->getPage()->findAll('css', 'img[fetchpriority="high"]'),
    );
  }

  /**
   * An image style with the flag off emits no preload at all.
   *
   * The negative half of the LCP pair, and the one that proves the
   * `third_party_settings` lookup is what decides. Without it, a builder that
   * preloaded the first styled image on every page would pass both tests above.
   */
  public function testAnImageStyleWithoutTheFlagEmitsNoPreload(): void {
    $node = $this->createNodeWithImages(1);
    $this->drupalGet($node->toUrl()->toString());

    $assert = $this->assertSession();
    $assert->elementExists('css', 'img');
    $assert->elementNotExists('css', 'link[rel="preload"][as="image"]');
    $assert->elementNotExists('css', 'img[fetchpriority="high"]');
  }

  /**
   * Under a non-APEX theme the module adds nothing, whatever the settings say.
   *
   * Both hooks open with `isApexTheme()`, and the settings live in
   * `apex_theme.settings` — so on a site running a different theme the values
   * are still stored and still read, and only this guard keeps their output off
   * the page. It is also what makes the module safe to leave enabled while
   * switching themes.
   */
  public function testNothingIsAttachedUnderANonApexTheme(): void {
    $this->setValues([
      'performance__content_visibility_on' => TRUE,
      'performance__speculation_rules_on' => TRUE,
      'performance__resource_hints_on' => TRUE,
      'performance__resource_hints_origins' => 'https://cdn.example.com',
    ]);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->resetAll();
    $this->drupalGet($this->page);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $this->assertSame([], $this->moduleAssetUrls());
    $assert->elementNotExists('css', 'script[type="speculationrules"]');
    $assert->elementNotExists('css', 'link[rel="preconnect"]');
  }

  /**
   * Writes theme settings directly, bypassing the form.
   *
   * Deliberately not through the settings form: every value read at runtime can
   * also arrive from a config import, drush or a recipe, none of which run the
   * form's validation or its reset submit handler. Writing config directly is
   * what the runtime path actually has to survive.
   *
   * @param array<string, mixed> $values
   *   Settings keyed by their theme-settings name.
   */
  private function setValues(array $values): void {
    $settings = $this->config('apex_theme.settings');
    foreach ($values as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $settings->set($key, $value);
    }
    $settings->save();
    $this->resetAll();
  }

  /**
   * Every stylesheet and script URL on the page that belongs to this module.
   *
   * The library *name* never appears in the response — core renders resolved
   * asset URLs — so attachment is asserted on the files, which is also what
   * actually has to arrive for the feature to work.
   *
   * @return list<string>
   *   Asset URLs, in document order.
   */
  private function moduleAssetUrls(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $urls[] = (string) $link->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $script) {
      $urls[] = (string) $script->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'apex_performance'),
    ));
  }

  /**
   * The decoded contents of the speculation rules script.
   *
   * @return array<string, mixed>
   *   The rules object the browser would parse.
   */
  private function speculationRules(): array {
    $script = $this->getSession()->getPage()
      ->find('css', 'script[type="speculationrules"]');
    $this->assertNotNull($script, 'No speculation rules script was emitted.');

    $decoded = Json::decode($script->getText());
    $this->assertIsArray($decoded, 'The speculation payload is not valid JSON.');

    return $decoded;
  }

  /**
   * Every resource hint href on the page, preconnect and dns-prefetch alike.
   *
   * @return list<string>
   *   The hrefs, in document order.
   */
  private function hintHrefs(): array {
    $hrefs = [];
    $page = $this->getSession()->getPage();
    foreach (['preconnect', 'dns-prefetch'] as $rel) {
      foreach ($page->findAll('css', 'link[rel="' . $rel . '"]') as $link) {
        $hrefs[] = (string) $link->getAttribute('href');
      }
    }
    sort($hrefs);

    return $hrefs;
  }

  /**
   * The embed facade branch of drupalSettings.
   *
   * @return array<string, mixed>
   *   The settings the facade JS reads.
   */
  private function facadeSettings(): array {
    $settings = $this->getDrupalSettings();
    $this->assertArrayHasKey(
      self::PAYLOAD,
      $settings,
      'The performance payload is missing from the page.',
    );

    return $settings[self::PAYLOAD]['embedFacades'];
  }

  /**
   * The contents of the module's injected style tag.
   *
   * @return string
   *   The CSS text, or the empty string if no such tag was emitted.
   */
  private function styleTagContents(): string {
    $tag = $this->getSession()->getPage()->find('css', self::STYLE_TAG);

    return $tag === NULL ? '' : $tag->getText();
  }

  /**
   * The text between the layer's opening brace and its matching close.
   *
   * Scanned rather than assumed: the point of the test that uses this is that
   * the layer can be closed by a brace nobody intended, so `strrpos()` on the
   * final `}` would find the wrong one and pass.
   *
   * @param string $css
   *   The full injected stylesheet.
   *
   * @return string
   *   The layer body, or the empty string when no layer was opened.
   */
  private function layerBody(string $css): string {
    $open = strpos($css, self::LAYER_OPEN);
    if ($open === FALSE) {
      return '';
    }

    $start = $open + strlen(self::LAYER_OPEN);
    $depth = 1;
    $length = strlen($css);
    for ($i = $start; $i < $length; $i++) {
      if ($css[$i] === '{') {
        $depth++;
        continue;
      }
      if ($css[$i] === '}') {
        $depth--;
        if ($depth === 0) {
          return substr($css, $start, $i - $start);
        }
      }
    }

    return substr($css, $start);
  }

  /**
   * Switches the LCP preload third-party setting on for the test image style.
   */
  private function enableLcpPreloadOnStyle(): void {
    $style = ImageStyle::load(self::LCP_STYLE);
    $this->assertNotNull($style);
    $style->setThirdPartySetting('apex_performance', 'lcp_preload', TRUE);
    $style->save();
    $this->resetAll();
  }

  /**
   * Creates a node rendering the given number of styled images.
   *
   * The field is added lazily rather than in ::setUp() because most tests in
   * this class need no image at all, and an image field on every fixture node
   * would make every one of them slower for nothing.
   *
   * @param int $count
   *   How many images to attach.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  private function createNodeWithImages(int $count): NodeInterface {
    $fields = $this->container->get('entity_field.manager')
      ->getFieldDefinitions('node', self::FIXTURE_TYPE);
    if (!array_key_exists(self::IMAGE_FIELD, $fields)) {
      $this->createImageField(
        self::IMAGE_FIELD,
        'node',
        self::FIXTURE_TYPE,
        ['cardinality' => 2],
      );
      $this->container->get('entity_display.repository')
        ->getViewDisplay('node', self::FIXTURE_TYPE)
        ->setComponent(self::IMAGE_FIELD, [
          'type' => 'image',
          'settings' => [
            'image_style' => self::LCP_STYLE,
            'image_link' => '',
          ],
        ])
        ->save();
      $this->resetAll();
    }

    $values = [];
    for ($i = 0; $i < $count; $i++) {
      $values[] = [
        'target_id' => $this->saveTestImage($i)->id(),
        'alt' => 'Image ' . $i,
      ];
    }

    return $this->drupalCreateNode([
      'type' => self::FIXTURE_TYPE,
      self::IMAGE_FIELD => $values,
    ]);
  }

  /**
   * Saves one of core's test images as a file entity.
   *
   * Real bytes are required: the image style has to produce a derivative, and
   * the field reads the dimensions off the file when it is saved.
   *
   * @param int $index
   *   Which of core's test images to use.
   *
   * @return \Drupal\file\FileInterface
   *   The saved file entity.
   */
  private function saveTestImage(int $index): FileInterface {
    $files = $this->getTestFiles('image');
    $file = File::create(['uri' => $files[$index]->uri, 'status' => 1]);
    $file->save();

    return $file;
  }

}
