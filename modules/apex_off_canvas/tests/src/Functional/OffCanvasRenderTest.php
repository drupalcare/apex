<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\apex_off_canvas\Traits\OffCanvasSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: two hooks, and the two very different paths they take.
 *
 * `ApexOffCanvasHooks` does two unrelated things on every request:
 *
 *   1. `preprocessPage()` sets a position class and, if one is configured, a
 *      sanitized trigger SVG, consumed by `apex_theme` (the class on
 *      `#nav-offcanvas` in `_nav-offcanvas.html.twig`, the SVG in the trigger
 *      button in `_header.html.twig`). Both partials are wrapped in
 *      `{% if page.nav_offcanvas %}`, so nothing renders unless the region has
 *      content; the library is attached from the Twig partial, not PHP (the
 *      lazy-load design).
 *   2. `pageAttachmentsAlter()` injects the CSS custom properties, gated only
 *      on "is this an APEX theme".
 *
 * None of that is reachable from a Unit test: the outputs are a class a
 * template in another tree reads, an `html_head` entry that only
 * `HtmlResponseAttachmentsProcessor` turns into markup, and a library that
 * arrives only if a Twig `{% if %}` in that tree is true.
 *
 * Open defects (runtime, pending a maintainer decision):
 *
 * - The inline `<style>` ships on every APEX page, including those with no
 *   off-canvas region, styling an element that does not exist
 *   (`testTheInlineVariablesShipEvenWithNoOffCanvasRegion()`).
 * - `--apex-z-offcanvas` has two owners: `apex_theme`'s token ladder declares
 *   **410** on `:root` in `@layer apex.tokens`, below overlay (420), modal
 *   (430), notification (440), tooltip (460) and skip-link (490); this
 *   module's default is **5001**, injected on `#nav-offcanvas` in
 *   `@layer apex.components` (a later layer and an ID selector), so it wins
 *   everywhere and inverts the ladder, including against the skip link.
 * - `css/components/apex-off-canvas.css:18` falls back to
 *   `var(--apex-duration-slow)` (300ms) while `DEFAULT_ANIMATION_SPEED` is
 *   400. They never disagree in practice because the inline style always
 *   wins, so fixing the first defect changes the animation speed on pages with
 *   no configured value; fix both together.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class OffCanvasRenderTest extends ApexThemeBrowserTestBase {

  use LadderParseOrderTrait;
  use OffCanvasSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_off_canvas'];

  /**
   * The block apex_theme places in the nav_offcanvas region by default.
   *
   * Deleting it produces a page with an empty region, the state the lazy-load
   * design is built around.
   */
  private const REGION_BLOCK = 'apex_theme_offcanvas';

  /**
   * {@inheritdoc}
   *
   * The theme ships its off-canvas block disabled, so the region would be
   * empty; enabling the shipped block gives the panel something to render.
   */
  protected function setUp(): void {
    parent::setUp();
    $block = $this->container->get('entity_type.manager')
      ->getStorage('block')
      ->load(self::REGION_BLOCK);
    $block?->enable()->save();
    $this->resetAll();
  }

  /**
   * The panel the module styles, as both hooks and the theme name it.
   */
  private const PANEL = '#nav-offcanvas';

  /**
   * The injected style tag, as ApexInlineCssInjector labels it.
   */
  private const STYLE_TAG = 'style[data-apex-off-canvas="variables"]';

  /**
   * The panel renders with the position class the default declares.
   *
   * The class the hook builds reaches the element the hook names, through a
   * template in another tree; that coupling is the module's only user-visible
   * output besides the icon.
   */
  public function testThePanelRendersWithTheDefaultPositionClass(): void {
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementExists('css', self::PANEL);
    $assert->elementExists(
      'css',
      self::PANEL . '.offcanvas-position-'
      . $this->offCanvasSchemaDefaults()['off_canvas__position'],
    );
    // The trigger button lives in the header partial, gated on the same
    // region.
    $assert->elementExists('css', '[aria-controls="nav-offcanvas"]');
  }

  /**
   * A configured position replaces the class on the panel.
   *
   * The configured class arrives and the default one is gone; appending
   * instead of replacing would leave CSS source order deciding the position.
   */
  public function testAConfiguredPositionReplacesThePanelClass(): void {
    $this->setValues(['off_canvas__position' => 'left']);
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementExists('css', self::PANEL . '.offcanvas-position-left');
    $assert->elementNotExists('css', self::PANEL . '.offcanvas-position-right');
  }

  /**
   * The library ships only when the off-canvas region has content.
   *
   * The negative half of the lazy-load design: the library is attached from
   * `_nav-offcanvas.html.twig`, not PHP. Every positive assertion here stays
   * green if that `attach_library()` moves into `pageAttachmentsAlter()`; this
   * test protects sites that never placed a block in the region.
   */
  public function testTheLibraryShipsOnlyWhenTheRegionHasContent(): void {
    $this->drupalGet('<front>');
    $this->assertNotEmpty(
      $this->moduleAssetUrls(),
      'The off-canvas library did not reach a page that has the region.',
    );

    $this->emptyTheOffCanvasRegion();
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', self::PANEL);
    $assert->elementNotExists('css', '[aria-controls="nav-offcanvas"]');
    $this->assertSame(
      [],
      $this->moduleAssetUrls(),
      'The off-canvas library shipped to a page with no off-canvas.',
    );
  }

  /**
   * The inline variables ship even with no off-canvas region (open defect).
   *
   * The library is lazy and the CSS beside it is not: `pageAttachmentsAlter()`
   * checks only that the theme is APEX, so every request still carries a
   * `<style>` block declaring six custom properties for an element that is not
   * in the document.
   *
   * This states today's behavior and turns red once the injection is gated;
   * see the animation-speed note in the class docblock first.
   */
  public function testTheInlineVariablesShipEvenWithNoOffCanvasRegion(): void {
    $this->emptyTheOffCanvasRegion();
    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists('css', self::PANEL);
    $this->assertNotSame(
      [],
      $this->declarations(),
      'The injection is gated on the region now — invert this assertion.',
    );
  }

  /**
   * The variables reach the overlay as well as the panel.
   *
   * The script apex-off-canvas.js appends `.apex-offcanvas-overlay` to
   * <body>, so it inherits nothing from `#nav-offcanvas`; the variables are
   * declared on it directly so the scrim takes the stored speed and z-index.
   */
  public function testTheVariablesAreScopedToThePanelAndTheOverlay(): void {
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '#nav-offcanvas,.apex-offcanvas-overlay{',
      $this->styleTagContents(),
    );
    $this->assertNotSame([], $this->declarations());
  }

  /**
   * The injected variables equal the defaults the schema declares.
   *
   * `OffCanvasConfig` re-reads `OffCanvasConfigInterface`'s constants as
   * runtime fallbacks and `OffCanvasCssVariablesBuilder` appends the unit;
   * this is the only place either is observable. Asserting the emitted CSS
   * against the schema file closes the drift loop OffCanvasSettingsFormTest
   * opens.
   *
   * The position is asserted absent on purpose: it is a class, not a length,
   * so the builder ignores it.
   */
  public function testTheInjectedVariablesEqualTheSchemaDefaults(): void {
    $this->drupalGet('<front>');

    $defaults = $this->offCanvasSchemaDefaults();
    $this->assertSame(
      [
        '--apex-offcanvas-speed' => $defaults['off_canvas__animation_speed']
          . 'ms',
        '--apex-z-offcanvas' => (string) $defaults['off_canvas__zindex'],
        '--apex-offcanvas-width-sm-min' => $defaults['off_canvas__width_sm_min']
          . 'px',
        '--apex-offcanvas-width-sm-max' => $defaults['off_canvas__width_sm_max']
          . 'px',
        '--apex-offcanvas-width-lg-min' => $defaults['off_canvas__width_lg_min']
          . 'px',
        '--apex-offcanvas-width-lg-max' => $defaults['off_canvas__width_lg_max']
          . 'px',
      ],
      $this->declarations(),
      'The emitted CSS variables and the schema defaults have drifted.',
    );
  }

  /**
   * The ladder is declared before this module's layered block.
   *
   * The cascade-layer parse-order contract. Drupal emits `html_head` entries
   * before the CSS `<link>` tags, so an inline `@layer apex.components { ... }`
   * parsed first would fix the nested layer order wrongly and every APEX layer
   * would cascade in the wrong sequence. Going through
   * `ApexInlineCssInjector` rather than a hand-rolled `html_head` entry
   * declares the ladder (in its own `<style data-apex-layers="ladder">` at
   * `#weight -1000`), so the assertion is on the order of the two tags. The
   * mechanics live in `LadderParseOrderTrait`.
   */
  public function testThePageDeclaresTheLadderBeforeThisModulesBlock(): void {
    $this->drupalGet('<front>');

    $this->assertLadderDeclaredOnce();
    $this->assertStringContainsString(
      '@layer apex.components{',
      $this->styleTagContents(),
      'The CSS is not wrapped in a cascade layer.',
    );
    $this->assertLadderPrecedes('data-apex-off-canvas="variables"');
  }

  /**
   * A configured trigger SVG replaces the theme's default icon.
   *
   * The trigger SVG crosses a trust boundary: it is stored markup rendered
   * with `|raw` by a partial in another tree, so the sanitizer call in
   * `preprocessPage()` is load-bearing.
   */
  public function testAConfiguredTriggerSvgReplacesTheDefaultIcon(): void {
    $this->setValues([
      'off_canvas__trigger_svg' =>
        '<svg viewBox="0 0 10 10" class="apex-test-icon"><path d="M0 0"/></svg>',
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      '[aria-controls="nav-offcanvas"] svg.apex-test-icon',
    );
  }

  /**
   * A hostile trigger SVG stored behind the form falls back to the icon.
   *
   * The render-side half of the defense in depth. `ThemeSettingsSubscriber`
   * sanitizes on save, but config also arrives by import, drush or recipe, so
   * the value the hook reads is untrusted. `SvgSanitizer` rejects dangerous
   * markup outright, the hook's `!empty()` guard leaves the variable unset,
   * and the theme's `|default(svg_bars)` supplies the stock icon.
   */
  public function testAHostileTriggerSvgFallsBackToTheDefaultIcon(): void {
    $this->setValues([
      'off_canvas__trigger_svg' =>
        '<svg><script>alert(1)</script><a href="//evil.test">x</a></svg>',
    ]);
    $this->drupalGet('<front>');

    $trigger = '[aria-controls="nav-offcanvas"]';
    $assert = $this->assertSession();
    $assert->elementExists('css', $trigger . ' svg');
    $assert->elementNotExists('css', $trigger . ' script');
    $assert->elementNotExists('css', $trigger . ' a');
    $this->assertStringNotContainsString(
      'alert(1)',
      $this->getSession()->getPage()->getContent(),
    );
  }

  /**
   * Non-numeric config cannot escape the style tag it is written into.
   *
   * The trust boundary on the CSS path is a single `(int)` cast per value in
   * `OffCanvasCssVariablesBuilder`; there is no allowlist or clamp, and the
   * result goes through `Markup::create()`, so the cast is the whole guard: a
   * payload that would close the `<style>` element becomes `0`.
   *
   * The test also records the absence of a clamp: a value far outside the
   * schema's `Range` reaches the page intact, which is harmless once cast.
   */
  public function testNonNumericConfigCannotEscapeTheStyleTag(): void {
    $this->setValues([
      'off_canvas__zindex' => '</style><script>alert(1)</script>',
      'off_canvas__animation_speed' => 999999,
    ]);
    $this->drupalGet('<front>');

    $declarations = $this->declarations();
    $this->assertSame('0', $declarations['--apex-z-offcanvas']);
    $this->assertSame('999999ms', $declarations['--apex-offcanvas-speed']);
    $this->assertStringNotContainsString(
      'alert(1)',
      $this->getSession()->getPage()->getContent(),
    );
  }

  /**
   * A hostile position cannot break out of the panel's class attribute.
   *
   * `preprocessPage()` concatenates the stored position into
   * `offcanvas-position-{$position}` with no allowlist or `Html::getClass()`,
   * and the schema's `Choice` constraint is not enforced on save, so a value
   * written by any route other than the form arrives unchecked. The theme's
   * Twig autoescaping (not `|raw`, unlike the SVG) is what protects it; if the
   * theme ever marks this variable safe, only an allowlist here would stop it,
   * and this test turns red.
   */
  public function testAHostilePositionCannotBreakOutOfTheClassAttribute(): void {
    $this->setValues([
      'off_canvas__position' => 'right" onmouseover="alert(1)',
    ]);
    $this->drupalGet('<front>');

    $panel = $this->getSession()->getPage()->find('css', self::PANEL);
    $this->assertNotNull($panel, 'The panel did not render.');
    $this->assertNull(
      $panel->getAttribute('onmouseover'),
      'A stored position injected an attribute onto the panel.',
    );
    $this->assertStringContainsString(
      'onmouseover="alert(1)',
      (string) $panel->getAttribute('class'),
      'The position no longer reaches the class attribute at all.',
    );
  }

  /**
   * Deletes the block apex_theme places in the off-canvas region.
   *
   * `page.nav_offcanvas` is empty afterwards, the state of every site that
   * never configured an off-canvas menu.
   */
  private function emptyTheOffCanvasRegion(): void {
    $block = $this->container->get('entity_type.manager')
      ->getStorage('block')
      ->load(self::REGION_BLOCK);
    $this->assertNotNull(
      $block,
      'apex_theme no longer places a block in nav_offcanvas; this fixture '
      . 'can no longer produce an empty region.',
    );
    $block->delete();
    $this->resetAll();
  }

  /**
   * Writes theme settings directly, bypassing the form.
   *
   * Deliberately not through the settings form: every value read at runtime
   * can also arrive from a config import, drush or a recipe, none of which run
   * the form's validation or sanitizing submit handler.
   *
   * @param array<string, mixed> $values
   *   Settings keyed by their `off_canvas__*` name.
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
   * The custom properties the module declared for the panel, parsed.
   *
   * @return array<string, string>
   *   Declaration values keyed by property name, in emitted order.
   */
  private function declarations(): array {
    $css = $this->styleTagContents();
    $selector = self::PANEL . ',.apex-offcanvas-overlay{';
    $start = strpos($css, $selector);
    if ($start === FALSE) {
      return [];
    }
    $body = substr($css, $start + strlen($selector));
    $body = substr($body, 0, (int) strpos($body, '}'));

    $declarations = [];
    foreach (explode(';', $body) as $declaration) {
      $parts = explode(':', $declaration, 2);
      if (count($parts) === 2) {
        $declarations[trim($parts[0])] = trim($parts[1]);
      }
    }

    return $declarations;
  }

  /**
   * Every stylesheet and script URL on the page that belongs to this module.
   *
   * The library name never appears in the response (core renders resolved
   * asset URLs), so the attachment is asserted on the files.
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
      static fn (string $url): bool => str_contains($url, 'apex_off_canvas'),
    ));
  }

}
