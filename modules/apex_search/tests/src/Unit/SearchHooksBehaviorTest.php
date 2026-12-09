<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_search\ApexSearchDefaults;
use Drupal\apex_search\Hook\ApexSearchHooks;
use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Render\Markup;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * What the hooks actually do to a page, including under a foreign theme.
 *
 * A module hook runs for every theme, so each front-end behavior opens with an
 * `isApexTheme()` guard and is proved absent under a non-APEX theme, not merely
 * present under an APEX one. Gin and Claro are where a missing guard shows
 * first, on `/admin/*`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchHooksBehaviorTest extends TestCase {

  /**
   * Builds the hooks object with the three answers under test.
   *
   * @param bool $apexTheme
   *   Whether an APEX theme is active.
   * @param bool $engineActive
   *   Whether a usable Search API setup is present.
   * @param array<string, mixed> $stored
   *   Stored theme settings, keyed by setting name. Anything absent reads as
   *   NULL, which is how an untouched site behaves.
   *
   * @return \Drupal\apex_search\Hook\ApexSearchHooks
   *   The hooks object.
   */
  private function hooks(
    bool $apexTheme,
    bool $engineActive = TRUE,
    array $stored = [],
  ): ApexSearchHooks {
    $theme = $this->createMock(ThemeDetectionServiceInterface::class);
    $theme->method('isApexTheme')->willReturn($apexTheme);
    $theme->method('getActiveThemeName')
      ->willReturn($apexTheme ? 'apex_theme' : 'gin');

    $engine = $this->createMock(SearchEngineDetectorInterface::class);
    $engine->method('isActive')->willReturn($engineActive);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key) => $stored[$key] ?? NULL,
    );

    return new ApexSearchHooks($engine, $theme, $settings);
  }

  /**
   * Under a foreign theme the module touches nothing at all.
   *
   * One test, since the guard is one decision. Each hook must leave its
   * argument byte-identical, stronger than checking one key.
   */
  public function testItTouchesNothingUnderANonApexTheme(): void {
    $hooks = $this->hooks(FALSE);

    $attachments = ['#attached' => ['library' => ['gin/gin']]];
    $before = $attachments;
    $hooks->pageAttachments($attachments);
    $this->assertSame($before, $attachments,
      'The stylesheet or cache metadata was added under a non-APEX theme, so '
      . 'this module loads on Gin and Claro — rule 12b, and /admin/* is where '
      . 'it shows first.',
    );

    $html = ['attributes' => ['class' => ['gin--dark-mode']]];
    $before = $html;
    $hooks->preprocessHtml($html);
    $this->assertSame($before, $html,
      'Body classes were emitted under a non-APEX theme.',
    );

    $block = ['plugin_id' => 'facet_block:type', 'attributes' => []];
    $before = $block;
    $hooks->preprocessBlock($block);
    $this->assertSame($before, $block,
      'A facet block was marked up under a non-APEX theme.',
    );

    $node = ['elements' => ['#search_api_excerpt' => 'hit'], 'content' => []];
    $before = $node;
    $hooks->preprocessNode($node);
    $this->assertSame($before, $node,
      'The excerpt was injected under a non-APEX theme.',
    );

    $build = [];
    $hooks->blockViewAlter($build, $this->facetBlock());
    $this->assertSame([], $build,
      'A facet block was given this module\'s stylesheet under a non-APEX '
      . 'theme — rule 12b applies to the new attach point exactly as it did '
      . 'to the old one.',
    );

    $view = $this->searchView();
    $hooks->viewsPreRender($view);
    $this->assertNotContains(
      'apex_search/search-presentation',
      $view->element['#attached']['library'],
      'The search view was given this module\'s stylesheet under a non-APEX '
      . 'theme.',
    );
  }

  /**
   * A mocked Facets block, which is what both facet hooks key on.
   *
   * @param string $pluginId
   *   The block plugin id to report.
   *
   * @return \Drupal\Core\Block\BlockPluginInterface
   *   The mock.
   */
  private function facetBlock(
    string $pluginId = 'facet_block:content_type',
  ): BlockPluginInterface {
    $block = $this->createMock(BlockPluginInterface::class);
    $block->method('getPluginId')->willReturn($pluginId);

    return $block;
  }

  /**
   * A mocked view carrying core's own starting `element`.
   *
   * The default is copied from ViewExecutable::$element
   * (`views/src/ViewExecutable.php:447-453`), so assertions measure what this
   * module adds to a real view's attachments.
   *
   * @param string $id
   *   The view id to report.
   *
   * @return \Drupal\views\ViewExecutable
   *   The mock.
   */
  private function searchView(
    string $id = ApexSearchDefaults::SEARCH_VIEW_ID,
  ): ViewExecutable {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn($id);
    $view->element = [
      '#attached' => ['library' => ['views/views.module'], 'drupalSettings' => []],
      '#cache' => [],
    ];

    return $view;
  }

  /**
   * The positive control for the non-APEX test.
   *
   * A guard returning early for everyone would pass
   * `testItTouchesNothingUnderANonApexTheme`.
   */
  public function testItDoesActUnderAnApexThemeWithAnEngine(): void {
    $hooks = $this->hooks(TRUE);

    $attachments = [];
    $hooks->pageAttachments($attachments);

    $this->assertContains(
      'config:apex_theme.settings',
      $attachments['#cache']['tags'] ?? [],
      'Control: the cache metadata must attach under an APEX theme, or the '
      . 'negative test above is passing on a module that does nothing. Rule '
      . '13: the page varies by six theme settings and does not say so, so a '
      . 'changed setting serves a stale page from cache.',
    );
    $this->assertContains('theme', $attachments['#cache']['contexts'] ?? []);

    $this->assertNotContains(
      'apex_search/search-presentation',
      $attachments['#attached']['library'] ?? [],
      'THE INVERTED PIN. This assertion used to demand the opposite, and it '
      . 'was pinning the defect: the library is 18,592 bytes of results-page '
      . 'and facet CSS, and attaching it here put it on EVERY page of a '
      . 'configured site. It now attaches from viewsPreRender() and '
      . 'blockViewAlter(), where the markup it styles actually is.',
    );
  }

  /**
   * The results stylesheet attaches to this module's search view, and no other.
   *
   * Both halves in one test: a hook attaching to every view would pass the
   * positive half.
   */
  public function testTheResultsStylesheetAttachesToTheSearchViewOnly(): void {
    $hooks = $this->hooks(TRUE);

    $search = $this->searchView();
    $hooks->viewsPreRender($search);
    $this->assertContains(
      'apex_search/search-presentation',
      $search->element['#attached']['library'],
      'Control: the search view must receive the stylesheet, or the negative '
      . 'half below proves nothing.',
    );

    $other = $this->searchView('frontpage');
    $hooks->viewsPreRender($other);
    $this->assertNotContains(
      'apex_search/search-presentation',
      $other->element['#attached']['library'],
      'An unrelated view received this module\'s stylesheet, so the view-id '
      . 'discriminator is not discriminating and the old every-page defect is '
      . 'back wearing a different hat.',
    );
  }

  /**
   * A facets block gets the stylesheet; an ordinary block does not.
   *
   * PreprocessBlock() marks up any `facet_block:*` wherever it is placed, so
   * the CSS follows the block, not the route.
   */
  public function testAFacetsBlockCarriesItsOwnStylesheetOnAnyRoute(): void {
    $hooks = $this->hooks(TRUE);

    $build = [];
    $hooks->blockViewAlter($build, $this->facetBlock());
    $this->assertContains(
      'apex_search/search-presentation',
      $build['#attached']['library'] ?? [],
      'A facets block placed off the search route lost its styling, which is '
      . 'the exact regression the two-hook fix exists to avoid.',
    );

    $build = [];
    $hooks->blockViewAlter($build, $this->facetBlock('system_menu_block:main'));
    $this->assertSame([], $build,
      'An unrelated block received this module\'s stylesheet. The prefix '
      . 'check is the only thing between this library and every block on the '
      . 'site.',
    );
  }

  /**
   * With no usable engine the search view gets no stylesheet either.
   *
   * A view over a Search API index can render without the engine; this is the
   * fast pin for the guard (the Functional half is the slow one).
   */
  public function testTheSearchViewGetsNoStylesheetWithoutAUsableEngine(): void {
    $view = $this->searchView();
    $this->hooks(TRUE, FALSE)->viewsPreRender($view);

    $this->assertNotContains(
      'apex_search/search-presentation',
      $view->element['#attached']['library'],
      'The stylesheet arrived on a search page whose six setting classes '
      . 'preprocessHtml() deliberately withheld — the CSS and the classes '
      . 'disagreeing about whether this module is switched on.',
    );
  }

  /**
   * With no usable engine a facets block gets nothing either.
   *
   * The engine guard is written in two methods, so each is asserted
   * separately.
   */
  public function testAFacetsBlockGetsNoStylesheetWithoutAUsableEngine(): void {
    $build = [];
    $this->hooks(TRUE, FALSE)->blockViewAlter($build, $this->facetBlock());

    $this->assertArrayNotHasKey('#attached', $build,
      'A stylesheet for a search page that cannot exist was attached to a '
      . 'block.',
    );
    $this->assertSame(['config:search_api_index_list'], $build['#cache']['tags'],
      'Enabling an index must invalidate a facet block built while inactive.',
    );
  }

  /**
   * With no usable engine there is no search page, so nothing is shipped.
   */
  public function testItShipsNoStylesheetWithoutAUsableEngine(): void {
    $attachments = [];
    $this->hooks(TRUE, FALSE)->pageAttachments($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments,
      'A stylesheet for a search page that does not exist was added to every '
      . 'request on the site.',
    );
    $this->assertContains('config:search_api_index_list', $attachments['#cache']['tags'],
      'The inactive state must be invalidated when an index is enabled.',
    );
  }

  /**
   * An untouched site gets one class, not six saying "nothing was changed".
   */
  public function testOnlyNonDefaultStatesEmitAClass(): void {
    $html = [];
    $this->hooks(TRUE)->preprocessHtml($html);

    $this->assertSame(
      ['apex-search--facet-style-' . ApexSearchDefaults::FACET_STYLE],
      $html['attributes']['class'] ?? [],
      'A site with every setting at its default emitted more than the facet '
      . 'style class. The other five say "this was changed", so emitting them '
      . 'at default puts permanent noise on every page and makes the classes '
      . 'meaningless as a signal.',
    );
  }

  /**
   * Turning a setting off is what emits its class.
   *
   * Control for the test above: a hook emitting nothing would also pass it.
   */
  public function testTurningASettingOffEmitsItsClass(): void {
    $html = [];
    $this->hooks(TRUE, TRUE, ['search__highlight_on' => FALSE])
      ->preprocessHtml($html);

    $this->assertContains(
      'apex-search--highlight-off',
      $html['attributes']['class'] ?? [],
      'Switching highlight off changed no class, so the setting is inert — '
      . 'the exact defect the census found across all six of these keys.',
    );
  }

  /**
   * A stored facet style is allowlisted, because it reaches a class name.
   *
   * Trust boundary: the value comes from config that an editor with
   * theme-settings access can write and is concatenated into a CSS class, so
   * anything outside the module's constant must fall back.
   */
  public function testAnUnknownFacetStyleFallsBackToTheDefault(): void {
    $html = [];
    $this->hooks(TRUE, TRUE, ['search__facet_style' => 'chips" onload="x'])
      ->preprocessHtml($html);

    $this->assertSame(
      ['apex-search--facet-style-' . ApexSearchDefaults::FACET_STYLE],
      $html['attributes']['class'] ?? [],
      'A stored facet style outside ApexSearchDefaults::FACET_STYLES reached '
      . 'the class attribute instead of falling back.',
    );
  }

  /**
   * Only Facets' own blocks are claimed, matched by plugin id prefix.
   */
  public function testOnlyFacetBlocksAreMarkedUp(): void {
    $hooks = $this->hooks(TRUE);

    $facet = ['plugin_id' => 'facet_block:type', 'attributes' => []];
    $hooks->preprocessBlock($facet);
    $this->assertContains('apex-search-facets', $facet['attributes']['class'],
      'Facets blocks carry no root class, so every facet rule in the '
      . 'stylesheet has nothing to hang from and silently applies to nothing.',
    );

    $menu = ['plugin_id' => 'system_menu_block:main', 'attributes' => []];
    $hooks->preprocessBlock($menu);
    $this->assertSame([], $menu['attributes'],
      'A non-facet block was claimed by this module.',
    );
  }

  /**
   * The excerpt reaches `html_tag` as a plain string, so core filters it.
   *
   * Security invariant: `HtmlTag.php:109` runs a string `#value` through
   * `Xss::filterAdmin()`, and wrapping it in `Markup` bypasses that filter.
   * Search API escapes the snippet itself (`Highlight.php:866`), but this
   * module must not depend on that.
   */
  public function testTheExcerptStaysAPlainStringForCoreToFilter(): void {
    $node = [
      'elements' => ['#search_api_excerpt' => '<em>hit</em> in context'],
      'content' => [],
    ];
    $this->hooks(TRUE)->preprocessNode($node);

    $excerpt = $node['content']['apex_search_excerpt'] ?? NULL;
    $this->assertIsArray($excerpt, 'The excerpt was not appended at all.');
    $this->assertSame('html_tag', $excerpt['#type']);

    $value = $excerpt['#value'];
    $this->assertIsString($value,
      'The excerpt is no longer a plain string, so HtmlTag skips '
      . 'Xss::filterAdmin() and this module now relies on Search API escaping '
      . 'the snippet for it.',
    );
    $this->assertNotInstanceOf(Markup::class, $value);
  }

  /**
   * A node with no excerpt is left alone.
   *
   * Every node on the site runs through this hook, not only search results.
   */
  public function testANodeWithoutAnExcerptIsUntouched(): void {
    $node = ['elements' => [], 'content' => ['body' => ['#markup' => 'x']]];
    $before = $node;
    $this->hooks(TRUE)->preprocessNode($node);

    $this->assertSame($before, $node,
      'An ordinary node page was modified by the search excerpt hook.',
    );
  }

}
