<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Functional;

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\TestFileCreationTrait;
use Drupal\Tests\apex_region_backgrounds\Traits\ApexRegionBackgroundsFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The paint half: the file on disk, and how a page comes to link it.
 *
 * This module writes a real stylesheet to
 * `public://apex/region-backgrounds.css` and swaps it into its own library at
 * runtime, so the file is the unit of behavior.
 *
 * The file is a build artefact, not a view of config: only
 * `ThemeSettingsSubscriber::handleSubmit()` and the lazy rebuild inside
 * `RegionBackgroundCssService::attach()` write it, so config changed by
 * another route leaves the old rules painting until something regenerates.
 * Tests that write config regenerate explicitly.
 *
 * The library entry is a placeholder until the file exists.
 * `libraryInfoAlter()` substitutes the generated file's `public://` stream
 * URI once `getCssAssetUri()` returns one, and `cssAlter()` pins it to
 * `CSS_AGGREGATE_THEME` at weight 1000 so it stays last. The module appends no
 * cache-busting query, since a `?` in the registered path makes
 * `AssetResolver` refuse to aggregate the file; busting is core's job.
 *
 * `HtmlRenderer::invokePageAttachmentHooks()` permits `#cache` in
 * `hook_page_attachments_alter()` and merges it onto the page render array, so
 * the `config:{theme}.settings` tag genuinely bubbles
 * (`testSavingTheSettingsInvalidatesTheRenderedPage()`).
 *
 * Open defect: a missing image style makes a region paint nothing at all.
 * `ImageStyleUrlResolver::resolve()` returns NULL if any one of its four styles
 * is absent, but `RegionBackgroundSettings::hasImage()` only asks whether a URI
 * string is stored, so `buildDeclarations()` still emits `background-color:
 * transparent` and has no image layer to put there. The resolver logs a
 * warning, but the page is silently blank; `config/optional/` means a partial
 * config import can leave the four styles behind.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_region_backgrounds')]
#[RunTestsInSeparateProcesses]
final class RegionBackgroundsCssFileTest extends ApexThemeBrowserTestBase {

  use ApexRegionBackgroundsFixtureTrait;
  use TestFileCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_region_backgrounds', 'block'];

  /**
   * The region every paint assertion is made against.
   */
  private const REGION = 'header';

  /**
   * The cascade layer the module opens around everything it emits.
   */
  private const LAYER = '@layer apex.region-backgrounds {';

  /**
   * A stock install writes no stylesheet and links none.
   *
   * The lazy rebuild in `attach()` finds nothing configured, so it deletes
   * rather than writes, keeping a fresh site from shipping an empty file.
   */
  public function testAStockInstallWritesNoStylesheet(): void {
    $this->drupalGet('<front>');

    $this->assertNull($this->generatedCssPath());
    $this->assertSame([], $this->linkedBackgroundStylesheets());
  }

  /**
   * A solid color paints the region's own selector inside the module layer.
   *
   * The selector is read from the canonical regions provider, not restated.
   */
  public function testASolidColorPaintsTheRegionSelector(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString(self::LAYER, $css);
    $this->assertStringContainsString(
      $this->regionSelector(self::REGION) . ' {',
      $css,
    );
    $this->assertStringContainsString('background-color: #123456;', $css);
    $this->assertStringContainsString('background-image: none;', $css);
  }

  /**
   * The page links the generated file, and the placeholder is gone.
   */
  public function testThePageLinksTheGeneratedFileNotThePlaceholder(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    $this->regenerateBackgroundCss();
    $this->drupalGet('<front>');

    $hrefs = $this->linkedBackgroundStylesheets();
    $this->assertCount(1, $hrefs);
    $this->assertStringNotContainsString('placeholder', $hrefs[0]);

    // No module-owned cache-busting query: a "?" in the registered path makes
    // AssetResolver refuse to aggregate the file. Core's global buster may
    // still be appended.
    $uri = $this->generatedCssUri();
    $this->assertNotNull($uri);
    $this->assertStringContainsString('region-backgrounds.css', $hrefs[0]);
    $this->assertStringNotContainsString('?v=', $hrefs[0]);
  }

  /**
   * Clearing the last configured region deletes the file rather than emptying.
   *
   * `buildCss()` returning an empty string is the signal; a zero-rule
   * stylesheet behind a `<link>` would keep costing a request.
   */
  public function testClearingTheLastRegionDeletesTheStylesheet(): void {
    $key = 'region_backgrounds__' . self::REGION . '__color_hex';

    $this->setBackgroundSettings([[$key, '#123456']]);
    $this->regenerateBackgroundCss();
    $this->assertNotNull($this->generatedCssPath());

    $this->setBackgroundSettings([[$key, '']]);
    $this->regenerateBackgroundCss();

    $this->assertNull($this->generatedCssPath());
    $this->drupalGet('<front>');
    $this->assertSame([], $this->linkedBackgroundStylesheets());
  }

  /**
   * A stylesheet deleted from disk comes back on the next front-end request.
   *
   * `attach()` regenerates when the file is missing, so the artefact survives
   * a `files/` wipe.
   */
  public function testAMissingStylesheetIsRebuiltOnTheNextRequest(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    $this->regenerateBackgroundCss();

    $path = $this->generatedCssPath();
    $this->assertNotNull($path);
    unlink($path);
    $this->assertNull($this->generatedCssPath());

    $this->drupalGet('<front>');

    $this->assertNotNull($this->generatedCssPath());
    $this->assertStringContainsString(
      'background-color: #123456;',
      $this->generatedCss(),
    );
  }

  /**
   * All four accessibility and print guards are emitted.
   *
   * Required of every APEX stylesheet; this one is assembled at runtime, so
   * stylelint never sees it.
   */
  public function testAllFourMediaGuardsAreEmitted(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString('@media print {', $css);
    $this->assertStringContainsString(
      '@media (prefers-reduced-motion: reduce) {',
      $css,
    );
    $this->assertStringContainsString('@media (prefers-contrast: more) {', $css);
    $this->assertStringContainsString('@media (forced-colors: active) {', $css);
  }

  /**
   * An opacity below 100 becomes a layer stack, not a background color.
   *
   * The switch between the two shapes lets a tint sit on top of an image.
   */
  public function testAnOverlayBecomesALayerStack(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#ff0000'],
      ['region_backgrounds__' . self::REGION . '__color_opacity', 40],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString(
      'linear-gradient(rgba(255, 0, 0, 0.4), rgba(255, 0, 0, 0.4))',
      $css,
    );
    $this->assertStringNotContainsString('background-color: #ff0000;', $css);
  }

  /**
   * Only configured regions get rules; the rest are absent, not defaulted.
   */
  public function testOnlyConfiguredRegionsGetRules(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString(
      $this->regionSelector(self::REGION) . ' {',
      $css,
    );
    $this->assertStringNotContainsString(
      $this->regionSelector('copyright') . ' {',
      $css,
    );
  }

  /**
   * The excluded region is never painted, even with values stored against it.
   *
   * The form half proves `overlay_login` has no tab; this proves the loader
   * ignores the keys too, so a leftover value cannot paint. The loader's
   * exclusion is the only thing between a stray stored key and a painted
   * background.
   */
  public function testTheExcludedRegionIsNeverPainted(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
    ]);
    // The excluded region has no schema (nothing in production writes it),
    // and Config::save() would throw SchemaIncompleteException. Plant the
    // stale key the way a config import would: straight to storage, which
    // core's schema checker (a ConfigEvents::SAVE subscriber) never sees.
    $storage = $this->container->get('config.storage');
    $data = $storage->read('apex_theme.settings');
    $data['region_backgrounds__overlay_login__color_hex'] = '#abcdef';
    $storage->write('apex_theme.settings', $data);
    $this->container->get('config.factory')->reset('apex_theme.settings');
    $this->rebuildAll();
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringNotContainsString('#abcdef', $css);
    $this->assertStringContainsString('#123456', $css);
  }

  /**
   * Saving the theme settings invalidates the page that links the stylesheet.
   *
   * No cache rebuild on purpose: the tag applied in
   * `hook_page_attachments_alter()` must be what makes the second request see
   * the new file.
   *
   * The second save goes through the form, in the child site's request. The
   * URL changes because the write resets core's `AssetQueryString`, which
   * stamps the request time; two writes in this runner process share one
   * frozen request time and so produce the same URL whatever the cache does.
   */
  public function testSavingTheSettingsInvalidatesTheRenderedPage(): void {
    $key = 'region_backgrounds__' . self::REGION . '__color_hex';

    $this->setBackgroundSettings([[$key, '#123456']]);
    $this->regenerateBackgroundCss();
    $this->drupalGet('<front>');
    $before = $this->linkedBackgroundStylesheets();
    $this->assertCount(1, $before);

    $this->loginAsThemeAdmin();
    $this->submitForm([$key => '#654321'], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalLogout();
    $this->drupalGet('<front>');

    $after = $this->linkedBackgroundStylesheets();
    $this->assertCount(1, $after);
    $this->assertNotSame(
      $before[0],
      $after[0],
      'The page served a stale stylesheet URL after a settings save.',
    );
    $this->assertStringContainsString(
      'background-color: #654321;',
      $this->generatedCss(),
    );
  }

  /**
   * One gradient stop leaves the solid color painting.
   *
   * `hasSolidColor()`/`hasColorOverlay()` are gated on `hasGradient()` (two
   * valid stops) instead of the raw `$gradientOn` toggle, so ticking "Create
   * gradient" before choosing the second color does nothing rather than
   * suppressing the existing solid color
   * (`RegionBackgroundSettings::hasSolidColor()`).
   *
   * This covers the opaque half only; the overlay gate is pinned by
   * ::testAHalfFinishedGradientKeepsTheOverlayToo().
   *
   * The negative on `linear-gradient` is not vacuous:
   * ::testACompleteGradientPaintsBothStops() asserts the string is emitted
   * for a neighboring fixture, proving the generator can produce it.
   */
  public function testAGradientWithOneStopStillPaintsTheSolidColor(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
      ['region_backgrounds__' . self::REGION . '__gradient_on', TRUE],
    ]);
    $this->regenerateBackgroundCss();

    $this->assertNotNull(
      $this->generatedCssPath(),
      'Ticking the gradient box dropped the region from the stylesheet.',
    );

    $css = $this->generatedCss();
    $this->assertStringContainsString(
      'background-color: #123456;',
      $css,
      "The site builder's existing solid color stopped painting.",
    );
    $this->assertStringNotContainsString(
      'linear-gradient',
      $css,
      'A gradient was drawn from a single stop.',
    );
    $this->assertStringNotContainsString(
      'background-color: transparent;',
      $css,
      'The region took the transparent arm instead of the solid one.',
    );
  }

  /**
   * The same half-finished gradient keeps a semi-transparent tint, too.
   *
   * Both `hasSolidColor()` (opaque color) and `hasColorOverlay()` (tint below
   * 100% opacity) are gated on `hasGradient()`. The pin above exercises only
   * the first, because its fixture leaves the opacity at 100. No other fixture
   * combines `opacity < 100` with `gradient_on`, the only state where the two
   * gates disagree.
   */
  public function testAHalfFinishedGradientKeepsTheOverlayToo(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#123456'],
      ['region_backgrounds__' . self::REGION . '__color_opacity', 40],
      ['region_backgrounds__' . self::REGION . '__gradient_on', TRUE],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString(
      'linear-gradient(rgba(18, 52, 86, 0.4), rgba(18, 52, 86, 0.4))',
      $css,
      'The tint stopped painting when the gradient box was ticked.',
    );
  }

  /**
   * A complete gradient paints both stops at the configured angle.
   *
   * The counterpart to the half-finished cases: with the second stop the same
   * settings produce a real two-stop gradient.
   */
  public function testACompleteGradientPaintsBothStops(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__color_hex', '#000000'],
      ['region_backgrounds__' . self::REGION . '__gradient_on', TRUE],
      ['region_backgrounds__' . self::REGION . '__gradient_color_2', '#ffffff'],
      ['region_backgrounds__' . self::REGION . '__gradient_angle', 45],
    ]);
    $this->regenerateBackgroundCss();

    $this->assertStringContainsString(
      'linear-gradient(45deg, rgba(0, 0, 0, 1), rgba(255, 255, 255, 1))',
      $this->generatedCss(),
    );
  }

  /**
   * An uploaded image resolves through all four styles and one per breakpoint.
   *
   * The only end-to-end exercise of `ImageStyleUrlResolver`; the unit test
   * mocks image-style storage.
   */
  public function testAnImageResolvesToOneUrlPerBreakpoint(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__image_file_uri', $this->probeImageUri()],
    ]);
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString('background-color: transparent;', $css);
    $this->assertStringContainsString('apex_region_bg_mobile', $css);
    $this->assertStringContainsString('@media (min-width: 48em) {', $css);
    $this->assertStringContainsString('apex_region_bg_tablet', $css);
    $this->assertStringContainsString('@media (min-width: 75em) {', $css);
    $this->assertStringContainsString('apex_region_bg_desktop', $css);
    $this->assertStringContainsString('@media (min-width: 120em) {', $css);
    $this->assertStringContainsString('apex_region_bg_hd', $css);
  }

  /**
   * Losing one image style leaves the region painting nothing.
   *
   * This is the open defect in the class docblock. `resolve()` is
   * all-or-nothing across the four styles, but `hasImage()` asks only whether a
   * URI is stored, so the scheme color is cleared with `background-color:
   * transparent` and no image layer replaces it.
   */
  public function testALostImageStyleLeavesTheRegionTransparent(): void {
    $this->setBackgroundSettings([
      ['region_backgrounds__' . self::REGION . '__image_file_uri', $this->probeImageUri()],
    ]);

    $this->container->get('entity_type.manager')
      ->getStorage('image_style')
      ->load('apex_region_bg_hd')
      ->delete();
    $this->regenerateBackgroundCss();

    $css = $this->generatedCss();
    $this->assertStringContainsString('background-color: transparent;', $css);
    $this->assertStringNotContainsString('url(', $css);
    $this->assertStringNotContainsString('apex_region_bg_mobile', $css);
  }

  /**
   * Saves a real image into the public stream and returns its URI.
   *
   * @return string
   *   The stream-wrapper URI of a usable image file.
   */
  private function probeImageUri(): string {
    $files = $this->getTestFiles('image');
    $source = reset($files)->uri;
    $uri = 'public://apex-region-backgrounds/header/probe.png';

    $directory = 'public://apex-region-backgrounds/header';
    $fileSystem = $this->container->get('file_system');
    $fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY,
    );
    $fileSystem->copy($source, $uri, FileExists::Replace);

    return $uri;
  }

}
