<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Functional;

use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontTypographyBuilderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half of apex_font: a stored font selection reaching the page.
 *
 * Apex_font renders no markup of its own; its product is an attachment
 * pipeline, so each joint is asserted on the assembled document:
 *
 *   1. FontLibraryBuilder registers library names and FontAttacher rebuilds
 *      them from settings; if they disagree the page silently loses its fonts.
 *   2. "Load locally" must decide whether the rendered <head> contacts
 *      fonts.gstatic.com (the GDPR promise).
 *   3. Custom import URLs are validated at attach time, so the allowlist only
 *      exists on the way to the document.
 *   4. Every hook is gated on ThemeDetectionService, which keeps APEX from
 *      pushing font CSS onto another theme's pages.
 *
 * Expectations are read from FontDataProvider, the owner of the font list,
 * rather than restated here. Settings live in apex_theme.settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class FontAttachmentPipelineTest extends ApexThemeBrowserTestBase {

  use LadderParseOrderTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_font'];

  /**
   * A global font that ships local files and a non-default letter-spacing.
   *
   * Both are asserted before use so a fixture that lost `local_available`
   * cannot make the local-loading test pass vacuously.
   */
  private const GLOBAL_FONT = 'josefin-sans';

  /**
   * A global font whose x-height lands inside the line-height clamp.
   */
  private const UNCLAMPED_FONT = 'roboto';

  /**
   * A heading font, from the second of the four category lists.
   */
  private const HEADING_FONT = 'anton';

  /**
   * A site-name font. Site name and page title share one list by design.
   */
  private const SITE_NAME_FONT = 'acme';

  /**
   * A special font — imported only, never applied to a tag.
   */
  private const SPECIAL_FONT = 'akronim';

  /**
   * The page every assertion is made against.
   *
   * Anonymous and cheap, and it renders through the theme like any other.
   */
  private const PAGE = 'user/login';

  /**
   * A default install ships no font assets and advertises no CDN.
   *
   * The negative control for the tests below: a site with no font chosen must
   * not connect to Google or cdnjs, carry an empty typography <style>, or emit
   * preconnect hints (which disclose an origin the page never uses).
   */
  public function testDefaultInstallShipsNoFontAssetsAndNoCdnHints(): void {
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);

    foreach ($this->stylesheetHrefs() as $href) {
      $this->assertStringNotContainsString('fonts.googleapis.com', $href);
      $this->assertStringNotContainsString('/apex_font/assets/', $href);
    }

    $this->assertSame([], $this->resourceHintHrefs('preconnect'));
    $this->assertSame([], $this->resourceHintHrefs('dns-prefetch'));
    $this->assertNull(
      $this->typographyCss(),
      'A site with no font selected published typography CSS anyway.',
    );
  }

  /**
   * Each category attaches the library its builder registered, once.
   *
   * Nothing else compares FontAttacher::buildLibraryName() with
   * FontLibraryBuilder::getLibraryName(). Site name and page title share one
   * font here, and getSelectedFonts() deduplicates, so the shared stylesheet
   * must appear exactly once.
   */
  public function testEachCategoryAttachesTheLibraryItRegistered(): void {
    $this->storeSettings([
      'font__global' => 'apex-' . self::GLOBAL_FONT,
      'font__heading' => 'apex-' . self::HEADING_FONT,
      'font__site_name' => 'apex-' . self::SITE_NAME_FONT,
      'font__title' => 'apex-' . self::SITE_NAME_FONT,
      'font__special' => 'apex-' . self::SPECIAL_FONT,
    ]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $hrefs = $this->stylesheetHrefs();

    // No per-font application stylesheet exists any more: a font library
    // carries the font file only, and the slot variables and utility classes
    // are written inline by FontTypographyBuilder.
    foreach ($hrefs as $href) {
      $this->assertDoesNotMatchRegularExpression(
        '@/apex_font/assets/css/(global|head|site-name|special)/@',
        $href,
        'A per-font application stylesheet is attached again.',
      );
    }

    // One file library per distinct font: each font file is requested once,
    // the site-name font included although two slots chose it. URLs are read
    // from the YAML.
    $data = $this->container->get('apex_font.data_provider');
    $urls = [
      $data->getFontDefinition(
        self::GLOBAL_FONT,
        FontDataProviderInterface::CATEGORY_GLOBAL,
      )['google_url'],
      $data->getFontDefinition(
        self::HEADING_FONT,
        FontDataProviderInterface::CATEGORY_HEADING,
      )['google_url'],
      $data->getFontDefinition(
        self::SITE_NAME_FONT,
        FontDataProviderInterface::CATEGORY_SITE_NAME,
      )['google_url'],
      $data->getFontDefinition(
        self::SPECIAL_FONT,
        FontDataProviderInterface::CATEGORY_SPECIAL,
      )['google_url'],
    ];
    foreach ($urls as $url) {
      $this->assertSame(
        1,
        $this->countHrefsContaining($hrefs, $url),
        sprintf('%s was not requested exactly once.', $url),
      );
    }

    // Each slot's family and fallback reach the inline typography CSS, from
    // the YAML `family` and `fallback` keys, with one utility class per
    // distinct font.
    $css = (string) $this->typographyCss();
    $slots = [
      'global' => [self::GLOBAL_FONT, FontDataProviderInterface::CATEGORY_GLOBAL],
      'heading' => [self::HEADING_FONT, FontDataProviderInterface::CATEGORY_HEADING],
      'site-name' => [self::SITE_NAME_FONT, FontDataProviderInterface::CATEGORY_SITE_NAME],
      'title' => [self::SITE_NAME_FONT, FontDataProviderInterface::CATEGORY_SITE_NAME],
      'special' => [self::SPECIAL_FONT, FontDataProviderInterface::CATEGORY_SPECIAL],
    ];
    foreach ($slots as $slot => [$font, $category]) {
      $definition = $data->getFontDefinition($font, $category);
      $this->assertStringContainsString(
        '--apex-font-' . $slot . ":'" . $definition['family'] . "'",
        $css,
      );
      $this->assertStringContainsString(
        '--apex-font-' . $slot . '-fallback:' . $definition['fallback'],
        $css,
      );
    }
    foreach ([self::GLOBAL_FONT, self::HEADING_FONT, self::SITE_NAME_FONT, self::SPECIAL_FONT] as $font) {
      $this->assertSame(
        1,
        substr_count($css, '.' . $font . '{font-family:'),
        sprintf('The utility class of %s was not written exactly once.', $font),
      );
    }

    // Google's origins are advertised, and nobody else's.
    $this->assertSame(
      ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
      $this->resourceHintHrefs('preconnect'),
    );
    $this->assertSame(
      ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
      $this->resourceHintHrefs('dns-prefetch'),
    );
  }

  /**
   * Loading locally replaces Google's CDN with the shipped font faces.
   *
   * The GDPR claim: the setting must reach the attacher, which must pick the
   * local library, which must exist, with the preconnect hints following. Both
   * directions are asserted, since a font that failed to attach at all would
   * satisfy "no Google URL".
   */
  public function testLocalLoadingReplacesTheCdnWithShippedFontFaces(): void {
    $data = $this->container->get('apex_font.data_provider');
    $this->assertTrue(
      $data->hasLocalSupport(
        self::GLOBAL_FONT,
        FontDataProviderInterface::CATEGORY_GLOBAL,
      ),
      'The fixture font no longer ships local files.',
    );
    $googleUrl = $data->getFontDefinition(
      self::GLOBAL_FONT,
      FontDataProviderInterface::CATEGORY_GLOBAL,
    )['google_url'];

    $this->storeSettings([
      'font__global' => 'apex-' . self::GLOBAL_FONT,
      'font__global_local_on' => TRUE,
    ]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $hrefs = $this->stylesheetHrefs();

    $this->assertSame(
      1,
      $this->countHrefsContaining(
        $hrefs,
        'font-face/google-font-' . self::GLOBAL_FONT . '.css',
      ),
      'The locally-served font face was not attached.',
    );
    $this->assertNotContains(
      $googleUrl,
      $hrefs,
      'A locally-loaded font still fetched its CSS from Google.',
    );
    $this->assertSame(
      [],
      $this->resourceHintHrefs('preconnect'),
      'A locally-loaded font still opened a connection to Google.',
    );
  }

  /**
   * Special, site-name and title each have their own local toggle.
   *
   * Same claim as testLocalLoadingReplacesTheCdnWithShippedFontFaces(). `acme`
   * covers site-name and title (one shared list); `akronim` covers special.
   * ON replaces the Google request and drops the preconnect hint; OFF keeps
   * the CDN behavior.
   */
  public function testLocalLoadingReplacesTheCdnForSiteNameTitleAndSpecial(): void {
    $data = $this->container->get('apex_font.data_provider');

    foreach ([
      'font__site_name_local_on' => [
        'font' => self::SITE_NAME_FONT,
        'category' => FontDataProviderInterface::CATEGORY_SITE_NAME,
        'select' => 'font__site_name',
      ],
      'font__title_local_on' => [
        'font' => self::SITE_NAME_FONT,
        'category' => FontDataProviderInterface::CATEGORY_SITE_NAME,
        'select' => 'font__title',
      ],
      'font__special_local_on' => [
        'font' => self::SPECIAL_FONT,
        'category' => FontDataProviderInterface::CATEGORY_SPECIAL,
        'select' => 'font__special',
      ],
    ] as $localKey => $fixture) {
      $this->assertTrue(
        $data->hasLocalSupport($fixture['font'], $fixture['category']),
        sprintf('%s no longer ships local files.', $fixture['font']),
      );
      $googleUrl = $data->getFontDefinition(
        $fixture['font'],
        $fixture['category'],
      )['google_url'];

      // ON.
      $this->storeSettings([
        $fixture['select'] => 'apex-' . $fixture['font'],
        $localKey => TRUE,
      ]);
      $this->drupalGet(self::PAGE);
      $this->assertSession()->statusCodeEquals(200);
      $hrefs = $this->stylesheetHrefs();

      $this->assertSame(
        1,
        $this->countHrefsContaining(
          $hrefs,
          'font-face/google-font-' . $fixture['font'] . '.css',
        ),
        sprintf('%s=1 did not attach the local font face.', $localKey),
      );
      $this->assertNotContains(
        $googleUrl,
        $hrefs,
        sprintf('%s=1 still fetched its CSS from Google.', $localKey),
      );
      $this->assertSame(
        [],
        $this->resourceHintHrefs('preconnect'),
        sprintf('%s=1 still opened a connection to Google.', $localKey),
      );

      // OFF.
      $this->storeSettings([
        $fixture['select'] => 'apex-' . $fixture['font'],
        $localKey => FALSE,
      ]);
      $this->drupalGet(self::PAGE);
      $hrefs = $this->stylesheetHrefs();

      $this->assertContains(
        $googleUrl,
        $hrefs,
        sprintf('%s=0 no longer fetched its CSS from Google.', $localKey),
      );
      $this->assertContains(
        'https://fonts.googleapis.com',
        $this->resourceHintHrefs('preconnect'),
        sprintf('%s=0 no longer advertised the Google host.', $localKey),
      );

      // Clear the slot; a font left selected would keep the Google preconnect
      // and fail the next slot's assertion.
      $this->storeSettings([$fixture['select'] => '']);
    }
  }

  /**
   * One font shared by two slots loads locally if either slot asks for it.
   *
   * GetSelectedFonts() merges a font used twice into one entry under the first
   * slot's category; a toggle that promises no Google request must keep that
   * promise when the font is shared.
   */
  public function testSharedFontLoadsLocallyWhenEitherSlotAsks(): void {
    $data = $this->container->get('apex_font.data_provider');
    $googleUrl = $data->getFontDefinition(
      self::SITE_NAME_FONT,
      FontDataProviderInterface::CATEGORY_SITE_NAME,
    )['google_url'];

    $this->storeSettings([
      'font__site_name' => 'apex-' . self::SITE_NAME_FONT,
      'font__site_name_local_on' => FALSE,
      'font__title' => 'apex-' . self::SITE_NAME_FONT,
      'font__title_local_on' => TRUE,
    ]);
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $hrefs = $this->stylesheetHrefs();

    $this->assertSame(
      1,
      $this->countHrefsContaining(
        $hrefs,
        'font-face/google-font-' . self::SITE_NAME_FONT . '.css',
      ),
      'The title asked for local loading but the shared font was not served locally.',
    );
    $this->assertNotContains(
      $googleUrl,
      $hrefs,
      'The shared font still fetched its CSS from Google.',
    );
  }

  /**
   * The typography variables are computed from the selected font's metrics.
   *
   * The values must arrive inside the cascade ladder: inline <style> tags are
   * emitted before the stylesheet links, so a block that did not declare the
   * layer order would fix it wrongly for the whole page.
   *
   * The line-height adjustment is asserted on each side of the clamp, since
   * dropping the clamp would still give a plausible number for ordinary fonts.
   */
  public function testTypographyCssIsComputedFromTheSelectedFontMetrics(): void {
    $data = $this->container->get('apex_font.data_provider');
    $global = $data->getFontDefinition(
      self::GLOBAL_FONT,
      FontDataProviderInterface::CATEGORY_GLOBAL,
    );
    $heading = $data->getFontDefinition(
      self::HEADING_FONT,
      FontDataProviderInterface::CATEGORY_HEADING,
    );

    $this->storeSettings([
      'font__global' => 'apex-' . self::GLOBAL_FONT,
      'font__heading' => 'apex-' . self::HEADING_FONT,
    ]);

    $this->drupalGet(self::PAGE);
    $css = $this->typographyCss();
    $this->assertNotNull($css, 'No typography CSS was published.');

    // The ladder is its own tag, so ordering is asserted between the two.
    $this->assertLadderDeclaredOnce();
    $this->assertStringContainsString('@layer apex.base{:root{', $css);
    $this->assertLadderPrecedes('data-apex-font="typography"');

    // Body spacing from the global font, heading spacing from the heading.
    $this->assertStringContainsString(
      '--apex-font-body-spacing:' . $global['letter_spacing']['body'],
      $css,
    );
    $this->assertStringContainsString(
      '--apex-font-heading-spacing:' . $heading['letter_spacing']['heading'],
      $css,
    );

    // josefin-sans has a short x-height, so its raw adjustment overshoots and
    // the clamp is what the page must carry.
    $raw = FontTypographyBuilderInterface::REFERENCE_X_HEIGHT
      / (float) $global['x_height_ratio'];
    $this->assertGreaterThan(
      FontTypographyBuilderInterface::LH_ADJUST_MAX,
      $raw,
      'The fixture font no longer overshoots the clamp.',
    );
    $this->assertStringContainsString(
      '--apex-font-lh-adjust:'
      . (string) FontTypographyBuilderInterface::LH_ADJUST_MAX,
      $css,
    );

    // A font inside the range keeps its computed value.
    $unclamped = $data->getFontDefinition(
      self::UNCLAMPED_FONT,
      FontDataProviderInterface::CATEGORY_GLOBAL,
    );
    $this->storeSettings([
      'font__global' => 'apex-' . self::UNCLAMPED_FONT,
    ]);
    $this->drupalGet(self::PAGE);

    $expected = round(
      FontTypographyBuilderInterface::REFERENCE_X_HEIGHT
      / (float) $unclamped['x_height_ratio'],
      4,
    );
    $this->assertGreaterThan(
      FontTypographyBuilderInterface::LH_ADJUST_MIN,
      $expected,
    );
    $this->assertLessThan(
      FontTypographyBuilderInterface::LH_ADJUST_MAX,
      $expected,
    );
    $this->assertStringContainsString(
      '--apex-font-lh-adjust:' . (string) $expected,
      (string) $this->typographyCss(),
    );
  }

  /**
   * Only Google Fonts URLs reach the document head.
   *
   * The allowlist lives in FontAttacher::validateGoogleFontsUrl() and runs on
   * the way out, so the rendered head is where it is observed.
   *
   * Three URLs: a legitimate one (the positive control, so absent links do
   * not just mean everything is rejected), a third-party host, and an
   * executable scheme.
   */
  public function testOnlyGoogleFontsImportUrlsReachTheDocumentHead(): void {
    $allowed = 'https://fonts.googleapis.com/css2?family=Tinos&display=swap';

    $this->storeSettings([
      'font__import_url_1' => $allowed,
      'font__import_url_2' => 'https://fonts.example.com/evil.css',
      'font__import_url_3' => 'javascript:alert(1)',
    ]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $hrefs = $this->stylesheetHrefs();

    $this->assertContains(
      $allowed,
      $hrefs,
      'A valid Google Fonts import never reached the page.',
    );
    foreach ($hrefs as $href) {
      $this->assertStringNotContainsString('fonts.example.com', $href);
      $this->assertStringNotContainsString('javascript:', $href);
    }
  }

  /**
   * No font asset is pushed onto a page another theme rendered.
   *
   * The settings stay in place so switching back restores the fonts; the only
   * thing between stark's pages and the font CSS is the ThemeDetectionService
   * gate in hook_page_attachments().
   */
  public function testNoFontAssetsArePushedOntoNonApexTheme(): void {
    $this->storeSettings([
      'font__global' => 'apex-' . self::GLOBAL_FONT,
      'font__awesome' => 'fa7',
    ]);
    $googleUrl = $this->container->get('apex_font.data_provider')
      ->getFontDefinition(
        self::GLOBAL_FONT,
        FontDataProviderInterface::CATEGORY_GLOBAL,
      )['google_url'];

    // POSITIVE CONTROL: on APEX the same settings attach the font file, the
    // shared base stylesheet and the inline typography CSS. Without it the
    // negative checks below would also pass for a font that never attached.
    $this->drupalGet(self::PAGE);
    $hrefs = $this->stylesheetHrefs();
    $this->assertSame(1, $this->countHrefsContaining($hrefs, $googleUrl));
    foreach (['css/base/variables.css', 'css/base/reset.css'] as $baseFile) {
      $this->assertSame(
        1,
        $this->countHrefsContaining($hrefs, '/apex_font/assets/' . $baseFile),
        sprintf('%s was not attached exactly once on APEX.', $baseFile),
      );
    }
    $this->assertNotNull($this->typographyCss());

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    foreach ($this->stylesheetHrefs() as $href) {
      $this->assertStringNotContainsString($googleUrl, $href);
      $this->assertStringNotContainsString('/apex_font/assets/', $href);
      $this->assertStringNotContainsString('cdnjs.cloudflare.com', $href);
    }
    $this->assertSame([], $this->resourceHintHrefs('preconnect'));
    $this->assertNull($this->typographyCss());
  }

  /**
   * Writes theme settings and rebuilds so the next request sees them.
   *
   * @param array<string, mixed> $settings
   *   Values keyed by theme-settings key.
   */
  private function storeSettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as $key => $value) {
      // Recursive domain guard on config keys.
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $value);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Returns every stylesheet URL on the current page, in document order.
   *
   * @return list<string>
   *   The href of each <link rel="stylesheet">.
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

  /**
   * Returns the hrefs of the resource hints of one relation.
   *
   * @param string $relation
   *   The link relation, e.g. 'preconnect'.
   *
   * @return list<string>
   *   Hrefs in document order.
   */
  private function resourceHintHrefs(string $relation): array {
    $hrefs = [];
    $links = $this->getSession()->getPage()->findAll(
      'css',
      sprintf('link[rel="%s"]', $relation),
    );
    foreach ($links as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }

    return $hrefs;
  }

  /**
   * Counts the hrefs containing a fragment.
   *
   * @param list<string> $hrefs
   *   The hrefs to search.
   * @param string $fragment
   *   The substring to look for.
   *
   * @return int
   *   How many hrefs contain it.
   */
  private function countHrefsContaining(array $hrefs, string $fragment): int {
    $found = 0;
    foreach ($hrefs as $href) {
      if (str_contains($href, $fragment)) {
        $found++;
      }
    }

    return $found;
  }

  /**
   * Returns the typography style block's CSS, or NULL when none was emitted.
   *
   * @return string|null
   *   The contents of the <style> tag ApexInlineCssInjector wrote.
   */
  private function typographyCss(): ?string {
    $style = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-font="typography"]',
    );

    return $style === NULL ? NULL : $style->getText();
  }

}
