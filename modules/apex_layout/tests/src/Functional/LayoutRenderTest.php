<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Functional;

use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\apex_layout\Traits\LayoutSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: four hooks, and a grid that only exists once rendered.
 *
 * `preprocessPage()` hands layout classes and `grid-template-columns` values
 * to `apex_theme` partials; `preprocessHtml()` writes an attribute the sidebar
 * JS reads; `pageAttachmentsAlter()` injects a `<style>` block. None of that is
 * reachable below a browser.
 *
 * The output depends on the page: the layout class is computed from how many
 * child regions have content, and `Order::Last` exists so a module that
 * removes a region later cannot leave a stale grid. Every layout assertion
 * states the page it was made on.
 *
 * `testTheEmittedCssStaysInsideItsCascadeLayer()` guards against a surplus `}`
 * from `buildMobileOrderCss()`, which would close `@layer apex.layout{` early
 * and leave later rules un-layered; it only shows when `layout__mobile_order`
 * is non-default.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout')]
#[RunTestsInSeparateProcesses]
final class LayoutRenderTest extends ApexThemeBrowserTestBase {

  use LadderParseOrderTrait;
  use LayoutSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout', 'node'];

  /**
   * The injected style tag, as ApexInlineCssInjector labels it.
   */
  private const STYLE_TAG = 'style[data-apex-layout="collapse"]';

  /**
   * The cascade layer this module's dynamic CSS is injected into.
   */
  private const LAYER_OPEN = '@layer apex.layout{';

  /**
   * The four container inners, keyed by the region that computes each.
   *
   * @var array<string, string>
   */
  private const INNERS = [
    'top' => '#top-container-inner',
    'main' => '#main-container-inner',
    'bottom' => '#bottom-container-inner',
    'footer' => '#footer-container-inner',
  ];

  /**
   * The content type this class renders its ordinary pages with.
   */
  private const FIXTURE_TYPE = 'layout_fixture';

  /**
   * The path of an ordinary content page.
   */
  private string $page;

  /**
   * {@inheritdoc}
   *
   * Not `<front>`: under the testing profile the front page is `/user/login`,
   * where `apex_style` unsets both sidebar regions
   * (`style__login_centered_on`), so main would report one active region.
   * That interaction has its own test below.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType([
      'type' => self::FIXTURE_TYPE,
      'name' => 'Layout fixture',
    ]);
    $node = $this->drupalCreateNode(['type' => self::FIXTURE_TYPE]);
    $this->page = $node->toUrl()->toString();
  }

  /**
   * The one container with content is single-column; the others do not exist.
   *
   * `calculateLayout()` short-circuits to `apex-grid-1` at one column or fewer
   * without consulting any setting, and `classToGridColumns()` returns '' for
   * it, so no inline custom property is emitted.
   *
   * The other three containers are asserted absent: `page.html.twig` only
   * includes a container partial when a child region has content.
   */
  public function testTheOnlyRenderedContainerIsSingleColumn(): void {
    $this->drupalGet($this->page);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $assert->elementExists('css', self::INNERS['main'] . '.apex-grid-1');
    $inner = $this->getSession()->getPage()->find('css', self::INNERS['main']);
    $this->assertNotNull($inner);
    $this->assertNull(
      $inner->getAttribute('style'),
      'A single-column container emitted a grid-template override.',
    );

    foreach (['top', 'bottom', 'footer'] as $region) {
      $assert->elementNotExists('css', self::INNERS[$region]);
    }
  }

  /**
   * The login page reports one column however many sidebar blocks are placed.
   *
   * `apex_style` unsets both sidebar regions on user-auth routes when
   * `style__login_centered_on` is on (the theme default). The layout is
   * calculated from the final region set (`Order::Last` on
   * `preprocessPage()`), so the grid follows the removal rather than the block
   * placement. This is the only observable consequence of that hook ordering.
   */
  public function testTheCenteredLoginPageOverridesTheCalculatedGrid(): void {
    $this->placeSidebarBlock('sidebar_first');
    $this->placeSidebarBlock('sidebar_second');

    // Three active regions on an ordinary page: both sidebars plus content.
    $this->drupalGet($this->page);
    $this->assertStringContainsString(
      'apex-grid-1-2-1',
      $this->mainInnerClasses(),
    );

    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists(
      'css',
      self::INNERS['main'] . '.apex-grid-1',
    );
    $this->assertStringNotContainsString(
      'apex-grid-1-2-1',
      $this->mainInnerClasses(),
      'The centered login page no longer drops its sidebars.',
    );
  }

  /**
   * A second active region turns main into a two-column grid.
   *
   * Placing one block is the whole input. With main on "automatic" a lone
   * first sidebar gets the narrower column. Both the class and the
   * `--apex-grid-dynamic` value derived from it are asserted; the value is
   * what sizes the columns.
   */
  public function testASecondActiveRegionTurnsMainIntoATwoColumnGrid(): void {
    $this->placeSidebarBlock('sidebar_first');
    $this->drupalGet($this->page);

    $inner = $this->getSession()->getPage()->find('css', self::INNERS['main']);
    $this->assertNotNull($inner);
    $this->assertStringContainsString(
      'apex-grid-1-2',
      (string) $inner->getAttribute('class'),
    );
    $this->assertStringContainsString(
      '--apex-grid-dynamic: minmax(0,1fr) minmax(0,2fr)',
      (string) $inner->getAttribute('style'),
    );
  }

  /**
   * A configured two-column layout replaces the seeded one.
   *
   * The ratio must reach the inline custom property as well as the class; the
   * single CSS rule behind every grid reads `--apex-grid-dynamic`.
   */
  public function testAConfiguredLayoutReachesBothTheClassAndTheGridValue(): void {
    $this->placeSidebarBlock('sidebar_first');
    $this->setValues(['layout__main_2col' => 'apex-grid-3-1']);
    $this->drupalGet($this->page);

    $inner = $this->getSession()->getPage()->find('css', self::INNERS['main']);
    $this->assertNotNull($inner);
    $this->assertStringContainsString(
      'apex-grid-3-1',
      (string) $inner->getAttribute('class'),
    );
    $this->assertStringContainsString(
      '--apex-grid-dynamic: minmax(0,3fr) minmax(0,1fr)',
      (string) $inner->getAttribute('style'),
    );
  }

  /**
   * A per-content-type override applies on its type, and only when enabled.
   *
   * Three states: the override alone does nothing, the toggle alone does
   * nothing, and the pair is scoped to the bundle. The content type comes from
   * the route's node parameter, so only a real node request shows the scoping.
   */
  public function testThePerTypeOverrideNeedsBothTheToggleAndTheRightBundle(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Basic page']);
    $article = $this->drupalCreateNode(['type' => 'article']);
    $basicPage = $this->drupalCreateNode(['type' => 'page']);
    $this->placeSidebarBlock('sidebar_first');

    $this->setValues(['layout__main_2col_article' => 'apex-grid-4-1']);
    $this->drupalGet($article->toUrl());
    $this->assertStringNotContainsString(
      'apex-grid-4-1',
      $this->mainInnerClasses(),
      'A per-type override applied while its toggle was off.',
    );

    $this->setValues(['layout__per_type_main_on' => TRUE]);
    $this->drupalGet($article->toUrl());
    $this->assertStringContainsString('apex-grid-4-1', $this->mainInnerClasses());

    $this->drupalGet($basicPage->toUrl());
    $this->assertStringNotContainsString(
      'apex-grid-4-1',
      $this->mainInnerClasses(),
      'One bundle\'s override leaked onto another bundle.',
    );
  }

  /**
   * The html element carries the main breakpoint, clamped to the constants.
   *
   * `preprocessHtml()`'s only output; the sidebar collapse JS reads it.
   * `getRegionBreakpoint()` is what enforces the bounds for a value that
   * arrived by config import.
   */
  public function testTheHtmlElementCarriesTheClampedMainBreakpoint(): void {
    $this->drupalGet($this->page);
    $this->assertSession()->elementAttributeContains(
      'css',
      'html',
      'data-apex-breakpoint',
      (string) LayoutCssGeneratorInterface::DEFAULT_BREAKPOINT,
    );

    $this->setValues([
      'layout__main_collapse_breakpoint'
        => LayoutCssGeneratorInterface::MAX_BREAKPOINT + 5000,
    ]);
    $this->drupalGet($this->page);
    $this->assertSession()->elementAttributeContains(
      'css',
      'html',
      'data-apex-breakpoint',
      (string) LayoutCssGeneratorInterface::MAX_BREAKPOINT,
    );
  }

  /**
   * The cascade ladder is declared, in its own tag, before this module's.
   *
   * Drupal emits `html_head` entries before the CSS `<link>` tags, so an
   * inline `@layer apex.layout { ... }` parsed alone would fix the layer order
   * wrongly. `ApexInlineCssInjector::ensureLadder()` emits the ladder once per
   * response in a `data-apex-layers="ladder"` tag at weight -1000, so the
   * contract is that tag's existence and its position ahead of this module's
   * tag.
   */
  public function testTheLadderIsDeclaredAheadOfThisModulesLayerBlock(): void {
    $this->drupalGet($this->page);

    $this->assertLadderDeclaredOnce();
    $this->assertLadderPrecedes('data-apex-layout="collapse"');

    $this->assertIsInt(
      strpos($this->styleTagContents(), self::LAYER_OPEN),
      'The CSS is not wrapped in a cascade layer.',
    );
  }

  /**
   * Every emitted rule stays inside the layer that was opened for it.
   *
   * A surplus `}` would close `@layer apex.layout{` early, leaving later rules
   * un-layered, and un-layered CSS beats every layered rule. It needs
   * `layout__mobile_order` away from its default to appear. Braces are counted
   * (imbalance either way is the failure), then the footer and header rules
   * are asserted to sit inside the layer body.
   */
  public function testTheEmittedCssStaysInsideItsCascadeLayer(): void {
    $this->setValues([
      'layout__mobile_order' => 'main_left_right',
      'style__header_layout' => 'default-stacked',
    ]);
    $this->drupalGet($this->page);

    $css = $this->styleTagContents();
    $this->assertStringContainsString('grid-template-areas', $css);
    $this->assertSame(
      substr_count($css, '{'),
      substr_count($css, '}'),
      'The injected CSS has unbalanced braces.',
    );

    $body = $this->layerBody($css);
    $this->assertStringContainsString(
      '.apex-footer__inner',
      $body,
      'The footer rules were emitted outside the cascade layer.',
    );
    $this->assertStringContainsString(
      '.apex-header__inner',
      $body,
      'The header rules were emitted outside the cascade layer.',
    );
  }

  /**
   * A region narrower than its own breakpoint omits its grid activation block.
   *
   * A container's inner is `min(100%, site-width)`, so once the resolved width
   * is below the threshold no viewport can satisfy the query and the
   * mobile-first single column is already the collapsed layout. The page
   * renders identically either way, so only the block's absence shows the
   * decision.
   */
  public function testASiteNarrowerThanItsBreakpointEmitsNoGridActivation(): void {
    $this->drupalGet($this->page);
    $this->assertStringContainsString(
      '@media(min-width:',
      $this->styleTagContents(),
      'The default width should be wide enough to activate the grid.',
    );

    $this->setValues([
      'width__global_value' => 600,
      'width__global_unit' => 'px',
    ]);
    $this->drupalGet($this->page);

    $this->assertStringNotContainsString(
      '@media(min-width:',
      $this->styleTagContents(),
      'A permanently collapsed region still emitted its activation query.',
    );
  }

  /**
   * The collapse-order class and its grid rules ship together, or not at all.
   *
   * `layout__collapse_on` gates no stored values (so
   * `ApexLayoutDefaults::gatedSettings()` omits it). The class comes from
   * preprocess and the grid rules from LayoutCssGenerator, two hooks reading
   * the same setting, so both are asserted in both directions.
   */
  public function testTheCollapseOrderClassAndGridShipTogether(): void {
    $this->drupalGet($this->page);
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-layout__collapse-order',
    );
    $this->assertStringNotContainsString(
      'grid-template-areas:"col1 col2" "col3 col3"',
      $this->getSession()->getPage()->getContent(),
    );

    $this->setValues(['layout__collapse_on' => TRUE]);
    $this->drupalGet($this->page);

    $this->assertSession()->elementExists(
      'css',
      '.apex-layout__collapse-order',
    );
    $this->assertStringContainsString(
      'grid-template-areas:"col1 col2" "col3 col3"',
      $this->getSession()->getPage()->getContent(),
    );
  }

  /**
   * The sidebar toggle bar needs the setting AND a sidebar with content.
   *
   * `preprocessPage()` sets `sidebar_collapsible` from the setting alone and
   * the partial gates the toolbar on `main_left or main_right`; only the case
   * where they disagree tells them apart. With the toggle on and no sidebars,
   * no empty ARIA toolbar may render.
   */
  public function testTheSidebarToggleBarNeedsBothTheSettingAndASidebar(): void {
    $this->setValues(['layout__sidebar_collapse_on' => TRUE]);
    $this->drupalGet($this->page);
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-sidebar__toggle-bar',
    );

    $this->placeSidebarBlock('sidebar_first');
    $this->drupalGet($this->page);

    $assert = $this->assertSession();
    $assert->elementExists('css', '.apex-sidebar__toggle-bar');
    $assert->elementExists('css', '.apex-sidebar__toggle--left');
    // Only one sidebar has content, so there is nothing to collapse "both".
    $assert->elementNotExists('css', '.apex-sidebar__toggle--both');
  }

  /**
   * The scroll-toggle library is nested inside the collapse toggle.
   *
   * `pageAttachmentsAlter()` reads the scroll toggle only inside the collapse
   * branch, which is what makes the reset handler correct: with the outer
   * toggle off the inner value is dead config. If the nesting stopped, the
   * reset would destroy a live setting.
   */
  public function testTheScrollToggleLibraryIsNestedInsideTheCollapseToggle(): void {
    $this->setValues([
      'layout__sidebar_collapse_on' => FALSE,
      'layout__sidebar_scroll_toggle_on' => TRUE,
    ]);
    $this->drupalGet($this->page);

    $content = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString('apex-sidebar-collapse.js', $content);
    $this->assertStringNotContainsString(
      'apex-sidebar-scroll-toggle.js',
      $content,
      'The inner library shipped without the toggle that gates it.',
    );

    $this->setValues(['layout__sidebar_collapse_on' => TRUE]);
    $this->drupalGet($this->page);

    $content = $this->getSession()->getPage()->getContent();
    $this->assertStringContainsString('apex-sidebar-collapse.js', $content);
    $this->assertStringContainsString(
      'apex-sidebar-scroll-toggle.js',
      $content,
    );
  }

  /**
   * The retired region gap key stays inert.
   *
   * `apex_width` owns the container gap (`width__container_gap_*`). A stale
   * `layout__regions_gap` key from an old config export is written without
   * complaint, so this asserts it reaches no markup.
   */
  public function testTheRetiredRegionGapKeyProducesNoClass(): void {
    // Written through config.storage: the retired key has no schema, and the
    // schema checker only runs on Config::save(), as it would not on an old
    // config export.
    $storage = $this->container->get('config.storage');
    $data = $storage->read('apex_theme.settings');
    $storage->write('apex_theme.settings', ['layout__regions_gap' => '36'] + (is_array($data) ? $data : []));
    $this->resetAll();
    $this->drupalGet($this->page);

    $this->assertStringNotContainsString(
      'apex-region-gap-',
      $this->getSession()->getPage()->getContent(),
      'The retired region gap key is emitting a class again.',
    );
  }

  /**
   * The smart main default reaches the page, and 1:1 stays a real choice.
   *
   * "Automatic" is the default. The explicit 1:1 half is the control: without
   * it, a calculator that always returned 1-2 would pass.
   */
  public function testTheSmartMainDefaultReachesThePage(): void {
    $this->placeSidebarBlock('sidebar_first');
    $this->drupalGet($this->page);
    $this->assertStringContainsString(
      'apex-grid-1-2',
      $this->mainInnerClasses(),
      'A lone first sidebar did not get the narrower column by default.',
    );

    $this->setValues(['layout__main_2col' => 'apex-grid-1-1']);
    $this->drupalGet($this->page);
    $this->assertStringContainsString(
      'apex-grid-1-1',
      $this->mainInnerClasses(),
      'An explicit equal-columns choice was not honored.',
    );
  }

  /**
   * The classes on the main container's inner element.
   *
   * @return string
   *   The class attribute, or the empty string when main did not render.
   */
  private function mainInnerClasses(): string {
    $inner = $this->getSession()->getPage()->find('css', self::INNERS['main']);

    return $inner === NULL ? '' : (string) $inner->getAttribute('class');
  }

  /**
   * Places a block in one of the main container's sidebar regions.
   *
   * `system_powered_by_block` needs no configuration and renders
   * unconditionally.
   *
   * @param string $region
   *   The region machine name.
   */
  private function placeSidebarBlock(string $region): void {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => $region,
      'theme' => 'apex_theme',
    ]);
    $this->resetAll();
  }

  /**
   * Writes theme settings directly, bypassing the form.
   *
   * Not through the form: config imports, drush and recipes run neither its
   * validation nor its reset handler, and the runtime path must survive them.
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
   * Scanned because the layer can be closed by an unintended brace, so
   * `strrpos()` on the final `}` would find the wrong one and pass.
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

}
