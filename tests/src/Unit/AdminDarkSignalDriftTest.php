<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Unit\Traits\AdminCssRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Admin CSS takes the admin theme's dark signal, never the visitor's OS.
 *
 * Front-end stylesheets render under `apex_theme` and key dark mode off
 * `@media (prefers-color-scheme: dark)`. Admin stylesheets render under Gin
 * or Claro, where that query describes the wrong thing:
 *
 * - `gin/js/init.js:23-36` adds `gin--dark-mode` to `document.documentElement`
 *   when `window.ginDarkmode == 1`, or when it is `'auto'` and the OS query
 *   matches. Gin has three states (forced light, forced dark, follow-OS) and
 *   `prefers-color-scheme` answers only the third.
 * - Core Claro has no dark mode at all.
 *
 * So the wrong signal fails both ways: it misses Gin forced dark on a light
 * OS, and it fires on a light admin (Gin forced light, or Claro) whenever the
 * OS is dark, including on a stock Drupal 11.3 site.
 *
 * The detector is not path-based alone: any file that carries an admin-only
 * selector is graded too (`apex_layout_builder`'s
 * `css/components/apex-layout-builder.css` paints `.layout__region-info` and
 * `.layout-builder__add-block`, which exist only in the Layout Builder
 * editor). Those editing routes set `_admin_route` FALSE unconditionally
 * (`DefaultsSectionStorage.php:170`, `OverridesSectionStorage.php:217`), so
 * apex_theme renders them and their dark signal is the scheme mode, not
 * Gin's class.
 *
 * Scope is `modules/apex/**` only. Raw color literals inside a
 * `gin--dark-mode` block are not graded here.
 *
 * @see docs/requirements/css.md
 */
#[Group('apex')]
final class AdminDarkSignalDriftTest extends TestCase {

  use AdminCssRosterTrait;
  use MonorepoRootTrait;

  /**
   * The attribute apex_schemes publishes the active scheme mode on.
   *
   * Named once here so the test, the hook and the documented rule cannot
   * drift into three spellings of one channel.
   */
  private const SCHEME_MODE_ATTRIBUTE = 'data-apex-scheme-mode';

  /**
   * No admin stylesheet keys dark mode off the visitor's OS preference.
   */
  public function testAdminCssNeverUsesPrefersColorScheme(): void {
    $bad = [];
    $graded = 0;

    foreach ($this->cssSourceFiles() as $file) {
      $css = $this->stripCssComments((string) file_get_contents($file));
      if (!$this->isAdminContext($file, $css)) {
        continue;
      }
      $graded++;

      if (preg_match('/prefers-color-scheme/', $css, $m, PREG_OFFSET_CAPTURE) !== 1) {
        continue;
      }
      $line = substr_count(substr($css, 0, (int) $m[0][1]), "\n") + 1;
      $bad[] = $this->relativeToSuite($file) . ':' . $line;
    }

    // Control: "nothing is wrong" also passes on a scan that read no files.
    // The floor leaves room for real removals.
    $this->assertGreaterThanOrEqual(
      15,
      $graded,
      'Expected at least 15 admin-context stylesheets in modules/apex. A '
      . 'smaller number means the detector stopped recognizing admin CSS, '
      . 'not that the suite dropped its admin styling.',
    );

    $this->assertSame([], $bad, sprintf(
      "%d admin stylesheet(s) key dark mode off prefers-color-scheme. That "
      . "is the visitor's OS, not the admin theme's setting: Gin can be "
      . "forced light or dark independently of it, and Claro has no dark "
      . "mode at all, so the block both misses Gin's forced dark AND fires "
      . "on a light admin whenever the OS is dark. Use html.gin--dark-mode "
      . "and read docs/requirements/css.md \"Admin CSS\".\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * The detector sees admin CSS that does not live in an admin directory.
   *
   * The count control alone cannot tell path-matched files from
   * selector-matched ones, so a dead selector half would go unnoticed.
   */
  public function testAdminCssIsDetectedOutsideAdminDirectories(): void {
    $selectorOnly = [];

    foreach ($this->cssSourceFiles() as $file) {
      $css = $this->stripCssComments((string) file_get_contents($file));
      if (!$this->isAdminContext($file, $css) || $this->isAdminPath($file)) {
        continue;
      }
      $selectorOnly[] = $this->relativeToSuite($file);
    }

    $this->assertNotEmpty(
      $selectorOnly,
      'No stylesheet was recognized as admin CSS by its selectors alone. The '
      . 'suite has at least one (apex_layout_builder styles the Layout '
      . 'Builder editor from a components/ file), so an empty result means '
      . 'the selector half of the detector is dead and the test above is '
      . 'grading paths only.',
    );
  }

  /**
   * Comment stripping removes prose without eating the rules beside it.
   *
   * Graded files name `prefers-color-scheme` in prose to explain it.
   */
  public function testCommentStrippingKeepsRealRules(): void {
    $sample = <<<'CSS'
    /* A comment mentioning prefers-color-scheme, which is prose. */
    html.gin--dark-mode {
      --apex-lb-region-info-bg: #16281f;
    }
    CSS;

    $stripped = $this->stripCssComments($sample);

    $this->assertStringNotContainsString('prefers-color-scheme', $stripped);
    $this->assertStringContainsString('gin--dark-mode', $stripped);
  }

  /**
   * A front-end-rendered route has a dark signal, and it is the scheme mode.
   *
   * `html.gin--dark-mode` is correct only where the admin theme renders.
   * Layout Builder's editing routes set `_admin_route` FALSE
   * (DefaultsSectionStorage.php:170, OverridesSectionStorage.php:217), so
   * apex_theme renders them, Gin's init.js never runs, and the signal is the
   * scheme mode that apex_schemes publishes onto the html element. If the
   * channel vanished, every rule keyed on it would silently stop matching.
   *
   * The published value is the negotiated page mode (scheme rules step c),
   * so the coercion that keeps it inside SchemeMode's vocabulary now lives in
   * ColorSchemeNegotiator; the hook is checked for printing that result.
   */
  public function testSchemeModeIsPublishedToTheHtmlElement(): void {
    $root = dirname(__DIR__, 3);
    $hooks = $root . '/modules/apex_schemes/src/Hook/ApexSchemesHooks.php';

    $this->assertFileExists(
      $hooks,
      'apex_schemes owns the scheme-mode channel; its hook class is gone.',
    );
    $php = (string) file_get_contents($hooks);

    $this->assertStringContainsString(
      "'preprocess_html'",
      $php,
      'apex_schemes must implement hook_preprocess_html to reach the html '
      . 'element. Without it there is no dark signal of any kind on a route '
      . 'the front-end theme renders.',
    );

    $this->assertStringContainsString(
      self::SCHEME_MODE_ATTRIBUTE,
      $php,
      sprintf(
        'apex_schemes must publish the active scheme mode as %s. See '
        . 'docs/requirements/css.md "Admin CSS", the front-end-rendered '
        . 'route rule.',
        self::SCHEME_MODE_ATTRIBUTE,
      ),
    );

    // The value must come through SchemeMode, which owns the vocabulary and
    // whose coercion stops an invalid stored value reaching the markup. Since
    // scheme rules step (c) the page publishes the NEGOTIATED mode (a rule's
    // own, else the theme setting): the hook prints the result's `pageMode`,
    // typed `?SchemeMode`, and the negotiator is where a stored setting is
    // coerced. Both halves are pinned, so neither can quietly go back to
    // printing a raw setting.
    $this->assertStringContainsString(
      '->pageMode->value',
      $php,
      'The hook must publish the negotiated page mode, a SchemeMode, not a '
      . 'raw theme setting.',
    );
    $negotiator = $root . '/modules/apex_schemes/src/Service/ColorScheme/ColorSchemeNegotiator.php';
    $this->assertFileExists($negotiator);
    $this->assertStringContainsString(
      'SchemeMode::coerce(',
      (string) file_get_contents($negotiator),
      'The published mode must be coerced through SchemeMode, so the '
      . 'attribute can only ever carry a value the enum defines.',
    );

    // The documented rule must name the same attribute.
    $doc = self::requireMonorepoRoot() . '/docs/requirements/css.md';
    $this->assertFileExists($doc);

    $this->assertStringContainsString(
      self::SCHEME_MODE_ATTRIBUTE,
      (string) file_get_contents($doc),
      sprintf(
        'docs/requirements/css.md must document %s as the dark signal for '
        . 'routes the front-end theme renders. An undocumented channel is '
        . 'one the next session keys off gin--dark-mode instead.',
        self::SCHEME_MODE_ATTRIBUTE,
      ),
    );
  }

  /**
   * The one admin stylesheet a FRONT-END theme renders takes the right signal.
   *
   * A one-item list, not a detector: which theme renders a route is decided
   * by PHP, not by anything readable in a stylesheet. Every other admin-path
   * stylesheet attaches on an admin route (theme-settings, block-configuration
   * or menu-link forms).
   *
   * `apex_layout_builder/css/admin/admin-layout-builder.css` is attached by
   * `ApexLayoutBuilderHooks::pageAttachments()` on `layout_builder.*` routes.
   * `hook_page_attachments` is invoked only from `HtmlRenderer.php:313`, not
   * by the dialog renderers, so the file reaches only the full-page editing
   * route, which sets `_admin_route` FALSE and is rendered by apex_theme;
   * `html.gin--dark-mode` there is unreachable.
   *
   * The third assertion has the teeth: 34 color references are the system
   * keywords Canvas / CanvasText / Highlight, which resolve light unless
   * something declares `color-scheme`, and nothing else in `modules/` or
   * `themes/` does.
   */
  public function testFrontEndRenderedAdminCssUsesTheSchemeModeSignal(): void {
    $relative = 'modules/apex_layout_builder/css/admin/'
      . 'admin-layout-builder.css';
    $file = dirname(__DIR__, 3) . '/' . $relative;

    $this->assertFileExists($file, sprintf(
      'The one admin stylesheet rendered by the front-end theme is gone. If '
      . 'it moved, re-trace its attach site before editing this list: the '
      . 'question is which THEME renders the route, and only PHP answers it.',
    ));
    $css = $this->stripCssComments((string) file_get_contents($file));

    $this->assertStringNotContainsString('gin--dark-mode', $css, sprintf(
      '%s keys dark off Gin, but apex_theme renders its only route '
      . '(_admin_route FALSE at DefaultsSectionStorage.php:170 and '
      . 'OverridesSectionStorage.php:217), so that class can never appear '
      . 'and the block is unreachable. Use html[%s="dark"].',
      $relative,
      self::SCHEME_MODE_ATTRIBUTE,
    ));

    $this->assertStringContainsString(
      '[' . self::SCHEME_MODE_ATTRIBUTE . '="dark"]',
      $css,
      sprintf(
        '%s has no dark handling at all. It paints APEX chrome over a page '
        . 'the site owner may have set to a dark scheme; the signal for that '
        . 'is %s, matched on "dark" exactly -- "mixed" is a light reading '
        . 'path in the content area. See docs/requirements/css.md rule 8.',
        $relative,
        self::SCHEME_MODE_ATTRIBUTE,
      ),
    );

    $this->assertMatchesRegularExpression(
      '/\[' . preg_quote(self::SCHEME_MODE_ATTRIBUTE, '/')
        . '="dark"\][^{]*\{[^}]*color-scheme\s*:\s*dark/s',
      $css,
      sprintf(
        '%s must declare `color-scheme: dark` inside its scheme-mode dark '
        . 'rule. Without it the 34 Canvas / CanvasText / Highlight '
        . 'references in this file stay on the browser default LIGHT '
        . 'values, because nothing in modules/ or themes/ declares a color '
        . 'scheme anywhere (measured 0; control line-height 189). Core does '
        . 'exactly this for the same reason at '
        . 'core/themes/default_admin/css/base/elements.css:282-284.',
        $relative,
      ),
    );
  }

}
