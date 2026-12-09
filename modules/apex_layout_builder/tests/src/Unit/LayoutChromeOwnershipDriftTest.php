<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Editing-interface chrome belongs in the un-layered admin stylesheet.
 *
 * `apex_layout_builder` ships two stylesheets:
 *
 * - `css/components/apex-layout-builder.css` is attached by the six layout
 *   Twig templates and wrapped in `@layer apex.layout`, because it paints
 *   the rendered page under `apex_theme`.
 * - `css/admin/admin-layout-builder.css` is attached by
 *   `ApexLayoutBuilderHooks::pageAttachments()` on `layout_builder.*` routes
 *   only, and is deliberately un-layered.
 *
 * A rule for the editing interface in the first file cannot win: its
 * competitors (core's `layout-builder.css` and the admin file) are
 * un-layered, and un-layered CSS outranks every cascade layer.
 *
 * The editing routes set `_admin_route` FALSE, so they render under the
 * front-end theme, which is also why the `.apex-page`-scoped admin rules
 * match. `testCoreStillRendersTheEditingRoutesInTheFrontEndTheme()` says so
 * if core changes. One test proves the parse is alive, and two re-read the
 * core mechanisms the argument rests on.
 *
 * @group apex
 * @group apex_layout_builder
 */
#[Group('apex')]
#[Group('apex_layout_builder')]
final class LayoutChromeOwnershipDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Classes that exist only inside the Layout Builder editing interface.
   *
   * Core adds `layout-builder__region` and `layout-builder__region-label` in
   * `LayoutBuilder.php:370` and `:387`, and wraps every section in
   * `layout-builder__layout`; a selector naming one is editing-only.
   *
   * The leading dot is load-bearing: without it `layout-builder__region` is
   * a substring of APEX's front-end `apex-layout-builder__region`.
   */
  private const EDITING_ONLY_CLASSES = [
    '.layout-builder__layout',
    '.layout-builder__region',
    '.layout-builder__region-label',
    '.layout-builder__section',
    '.layout-builder__add-block',
    '.layout-builder__add-section',
    '.layout-builder-block',
    '.layout__region-info',
    '.gin--dark-mode',
  ];

  /**
   * Custom properties that paint the editing chrome, and their one owner.
   */
  private const CHROME_PROPERTIES = [
    '--apex-lb-badge-text',
    '--apex-lb-badge-gradient-start',
    '--apex-lb-badge-gradient-end',
    '--apex-lb-region-outline',
    '--apex-lb-region-info-text',
    '--apex-lb-region-info-bg',
    '--apex-lb-region-info-border',
    '--apex-lb-add-block-bg',
  ];

  /**
   * The module's own directory.
   */
  private function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The Drupal root this checkout is installed under.
   */
  private function drupalRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Reads a file, or fails the test naming the path it could not read.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents, sprintf('Could not read %s', $path));

    return $contents;
  }

  /**
   * Strips /* *\/ comments so prose about a selector is never graded as one.
   *
   * Both stylesheets name the editing classes in docblocks, which a scan
   * must not grade as selectors.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      // Keep the newlines so reported line numbers stay real.
      static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * Every selector in a stylesheet, as [selector, line] pairs.
   *
   * @return list<array{0: string, 1: int}>
   *   The selector text and the 1-indexed line it starts on.
   */
  private function selectors(string $css): array {
    $found = [];
    if (preg_match_all('/([^{}]+)\{/', $css, $matches, PREG_OFFSET_CAPTURE) === FALSE) {
      return $found;
    }

    foreach ($matches[1] as $match) {
      $selector = trim($match[0]);
      // Skip at-rule preludes (@media, @layer, @supports) - they are not
      // selectors and they never carry a class.
      if ($selector === '' || str_starts_with($selector, '@')) {
        continue;
      }
      // The capture opens with the blank lines after the previous `}`; skip
      // them before counting or every reported line is early.
      $leading = strlen($match[0]) - strlen(ltrim($match[0]));
      $offset = (int) $match[1] + $leading;
      $found[] = [$selector, substr_count(substr($css, 0, $offset), "\n") + 1];
    }

    return $found;
  }

  /**
   * The layered component stylesheet declares no editing-only selector.
   *
   * `AdminCssAttachmentDriftTest::testAdminCssIsNotWrappedInACascadeLayer()`
   * grades files by path, and this component stylesheet is not on an admin
   * path.
   */
  public function testLayeredComponentCssDeclaresNoEditingSelector(): void {
    $path = $this->moduleDir() . '/css/components/apex-layout-builder.css';
    $css = $this->stripComments($this->read($path));

    $bad = [];
    foreach ($this->selectors($css) as [$selector, $line]) {
      foreach (self::EDITING_ONLY_CLASSES as $class) {
        if (str_contains($selector, $class)) {
          $bad[] = sprintf('css/components/apex-layout-builder.css:%d  %s', $line, $selector);
          break;
        }
      }
    }

    $this->assertSame([], $bad, sprintf(
      "%d selector(s) in the LAYERED component stylesheet target the Layout "
      . "Builder editing interface. They cannot win there: core's "
      . "layout-builder.css and APEX's own admin-layout-builder.css are both "
      . "un-layered, and un-layered CSS outranks every cascade layer at any "
      . "specificity. Move them to css/admin/admin-layout-builder.css, which "
      . "is un-layered and loads on layout_builder.* routes only.\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * The parse is alive: it still sees the front-end rules that must stay.
   *
   * Without this, a regex matching nothing would pass the test above.
   */
  public function testInstrumentFindsTheFrontEndSelectors(): void {
    $path = $this->moduleDir() . '/css/components/apex-layout-builder.css';
    $css = $this->stripComments($this->read($path));
    $selectors = $this->selectors($css);

    $frontEnd = array_filter(
      $selectors,
      static fn (array $pair): bool => str_contains($pair[0], '.apex-page .apex-layout-builder'),
    );

    // The floor proves the parse read something.
    $this->assertGreaterThanOrEqual(12, count($frontEnd), sprintf(
      'Expected at least 12 front-end selectors in the component stylesheet, '
      . 'found %d out of %d selectors parsed. The selector parse has stopped '
      . 'recognizing this file, so the sibling test proves nothing.',
      count($frontEnd),
      count($selectors),
    ));
  }

  /**
   * The chrome custom properties have exactly one owner: the admin file.
   *
   * One custom property per fact, scoped to the editing container rather than
   * `:root`, since nothing outside the Layout Builder UI reads them.
   */
  public function testChromePropertiesAreOwnedByTheUnlayeredAdminFile(): void {
    $adminCss = $this->stripComments(
      $this->read($this->moduleDir() . '/css/admin/admin-layout-builder.css')
    );
    $componentCss = $this->stripComments(
      $this->read($this->moduleDir() . '/css/components/apex-layout-builder.css')
    );

    $missing = [];
    $duplicated = [];
    foreach (self::CHROME_PROPERTIES as $property) {
      if (!str_contains($adminCss, $property . ':')) {
        $missing[] = $property;
      }
      if (str_contains($componentCss, $property)) {
        $duplicated[] = $property;
      }
    }

    $this->assertSame([], $missing, sprintf(
      // cspell:disable-next-line -- "propert(ies)", a plural, not a word.
      "%d editing-chrome custom propert(ies) are declared nowhere in "
      . "css/admin/admin-layout-builder.css. That file is the owner: it is "
      . "un-layered, so a rule reading these can actually win.\n  %s",
      count($missing),
      implode("\n  ", $missing),
    ));

    $this->assertSame([], $duplicated, sprintf(
      // cspell:disable-next-line -- "propert(ies)", a plural, not a word.
      "%d editing-chrome custom propert(ies) appear in the LAYERED component "
      . "stylesheet as well. Two copies of one fact is the bug (Decision "
      . "Principle 1), and the layered copy is the one that loses.\n  %s",
      count($duplicated),
      implode("\n  ", $duplicated),
    ));

    $this->assertStringNotContainsString(':root', $adminCss, sprintf(
      'css/admin/admin-layout-builder.css declares something on :root. The '
      . 'editing chrome is scoped to .apex-page .layout-builder on purpose '
      . '(CLAUDE.md rule 35) -- nothing outside the Layout Builder UI reads '
      . 'any of it.',
    ));
  }

  /**
   * Core still paints regions and region info from un-layered CSS.
   *
   * If core ever layers `layout-builder.css`, an APEX rule in
   * `@layer apex.layout` would compete on specificity again and the ownership
   * rule stops holding.
   */
  public function testCoreStillPaintsTheEditingUiFromUnlayeredCss(): void {
    $path = $this->drupalRoot() . '/core/modules/layout_builder/css/layout-builder.css';
    $css = $this->read($path);

    $this->assertStringNotContainsString('@layer', $css, sprintf(
      "core/modules/layout_builder/css/layout-builder.css now uses @layer. "
      . "APEX's editing rules are un-layered specifically because core's are "
      . "not; re-measure before trusting the ownership split.",
    ));

    foreach (['.layout-builder__region', '.layout__region-info', '.layout-builder__add-block'] as $selector) {
      $this->assertStringContainsString($selector . ' {', $css, sprintf(
        'Core no longer declares %s in layout-builder.css. The APEX rules '
        . 'that outrank it were written against that declaration.',
        $selector,
      ));
    }

    // The paired classes are what put core's rule and ours on one element.
    $element = $this->read(
      $this->drupalRoot() . '/core/modules/layout_builder/src/Element/LayoutBuilder.php'
    );
    $this->assertStringContainsString("'layout-builder__region'", $element);
    $this->assertStringContainsString("'layout__region-info', 'layout-builder__region-label'", $element);
  }

  /**
   * The editing routes still render in the front-end theme.
   *
   * `.apex-page` is an ancestor of `#layout-builder` only because core sets
   * `_admin_route` to FALSE for these routes; `layout_builder.routing.yml`
   * says `_admin_route: TRUE` only for the off-canvas dialog routes.
   */
  public function testCoreStillRendersTheEditingRoutesInTheFrontEndTheme(): void {
    $base = $this->drupalRoot() . '/core/modules/layout_builder/src/Plugin/SectionStorage/';

    foreach (['DefaultsSectionStorage.php', 'OverridesSectionStorage.php'] as $file) {
      $source = $this->read($base . $file);
      $this->assertMatchesRegularExpression(
        '/\$options\[._admin_route.\]\s*=\s*FALSE\s*;/',
        $source,
        sprintf(
          'core %s no longer forces _admin_route FALSE. The Layout Builder '
          . 'editing UI would then render under the ADMIN theme, .apex-page '
          . 'would stop being an ancestor, and every .apex-page-scoped rule '
          . 'in css/admin/admin-layout-builder.css would silently stop '
          . 'matching.',
          $file,
        ),
      );
    }
  }

}
