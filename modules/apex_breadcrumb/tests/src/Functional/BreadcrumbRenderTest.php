<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_breadcrumb\Traits\ApexBreadcrumbFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: the trail this module substitutes for core's.
 *
 * `apex_breadcrumb` ships no template and no block. It registers a tagged
 * `breadcrumb_builder` at priority 100 (ahead of core's
 * `PathBasedBreadcrumbBuilder` at 0, behind `TermBreadcrumbBuilder` at 1002)
 * and publishes one variable in `hook_preprocess_breadcrumb` that the theme
 * uses to attach the scroll stylesheet. Its effect is visible only as a
 * difference between trails rendered by `apex_theme`'s
 * `breadcrumb.html.twig`, so every assertion reads the rendered `<li>`
 * sequence.
 *
 * - The builder replaces the trail: `build()` adds exactly Home and the
 *   current title, unlinked, so the trail is shorter than core's
 *   (`/admin/people` goes from Home / Administration / People to Home /
 *   People). Tests assert the whole sequence.
 * - The theme seeds the settings: `ApexBreadcrumbDefaults` declares both keys
 *   FALSE, but `apex_theme`'s `config/install` writes both TRUE.
 *   `ApexBreadcrumbDefaultsDriftTest` pins the constants against the schema;
 *   these tests assert the seeded values and set explicitly for the other
 *   state.
 * - Both outcomes must survive one session: `applies()` varies by route and
 *   setting while core's fallback declares different cache contexts, which
 *   would trip VariationCache's "Trying to overwrite a cache redirect".
 *   ::testOneSessionMayVisitBothOutcomes guards it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_breadcrumb')]
#[RunTestsInSeparateProcesses]
final class BreadcrumbRenderTest extends ApexThemeBrowserTestBase {

  use ApexBreadcrumbFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_breadcrumb',
    'block',
    'node',
    'taxonomy',
    'views',
  ];

  /**
   * A seeded install appends the node title, unlinked, after Home.
   *
   * The base case for the whole module: two items, and the second one is the
   * page you are already on, so it must not be a link.
   */
  public function testASeededInstallAppendsTheNodeTitle(): void {
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSame(['Home', 'Fixture node'], $this->breadcrumbTexts());
    $this->assertNull(
      $this->breadcrumbTrail()[1]['href'],
      'The current page must be the one unlinked item in the trail.',
    );
  }

  /**
   * Home is always first and always points at the front page.
   *
   * `build()` hard-codes it, so it is present even when the title resolves to
   * nothing — the one item the trail can never lose.
   */
  public function testTheTrailAlwaysStartsAtHome(): void {
    $node = $this->breadcrumbNode('Anything');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($node->toUrl());

    $trail = $this->breadcrumbTrail();
    $this->assertSame('Home', $trail[0]['text']);
    $this->assertSame(
      base_path(),
      $trail[0]['href'],
      'Home must resolve through <front>, not a hard-coded path.',
    );
  }

  /**
   * Turning the setting off hands the trail straight back to core.
   *
   * `applies()` returns FALSE before it looks at the route at all, so this is
   * the whole feature switch — not a variant of the APEX trail.
   */
  public function testTurningTheSettingOffHandsTheTrailBackToCore(): void {
    $this->setBreadcrumbSettings([['breadcrumb__current_page_on', FALSE]]);
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertNotContains('Fixture node', $this->breadcrumbTexts());
  }

  /**
   * The taxonomy branch cannot run while taxonomy is installed.
   *
   * This builder is at priority 100, core's `TermBreadcrumbBuilder` at 1002,
   * and `BreadcrumbManager` stops at the first builder whose `applies()` is
   * TRUE, so this module is never consulted on
   * `entity.taxonomy_term.canonical`. The dead pieces are that route's
   * entry in `ENTITY_ROUTES`, `getTaxonomyTitle()` and its arm in
   * `addEntityCacheTags()`; they stay because whether APEX should outrank
   * core's term trail (replacing the vocabulary hierarchy with a flat
   * Home / Term) is an open product decision.
   * BreadcrumbSettingsFormTest::testTheHelpTextDoesNotPromiseTaxonomyTerms
   * keeps the help text honest.
   */
  public function testTheTaxonomyBranchIsUnreachable(): void {
    $term = $this->breadcrumbTerm('Fixture term');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($term->toUrl());

    $this->assertNotContains(
      'Fixture term',
      $this->breadcrumbTexts(),
      'Core TermBreadcrumbBuilder (1002) outranks this one (100).',
    );
  }

  /**
   * A user canonical route gets the display name, not the raw label.
   *
   * `getUserTitle()` calls `getDisplayName()` deliberately: for the anonymous
   * account those two differ, and the display name is the one a visitor is
   * ever shown.
   */
  public function testAUserCanonicalGetsTheDisplayName(): void {
    $account = $this->drupalCreateUser(
      ['access administration pages', 'access user profiles'],
    );
    $this->drupalLogin($account);
    $this->drupalGet($account->toUrl());

    $this->assertSame(
      ['Home', $account->getDisplayName()],
      $this->breadcrumbTexts(),
    );
  }

  /**
   * A Views page is accepted through the route's `view_id` default.
   *
   * This is the one branch that is not a fixed route-name list, and it is also
   * where the trail visibly *shrinks*: core would render Home /
   * Administration / People here.
   */
  public function testAViewsPageGetsItsResolvedTitle(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::VIEWS_PATH);

    $this->assertSame(['Home', 'People'], $this->breadcrumbTexts());
  }

  /**
   * A route that is neither an entity canonical nor a view is left to core.
   *
   * The assertion is on core's *shape* — more than the two items this module
   * ever produces — rather than on core's exact labels, which are core's to
   * change.
   */
  public function testAnUnsupportedRouteKeepsCoresTrail(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::UNSUPPORTED_PATH);

    $texts = $this->breadcrumbTexts();
    $this->assertSame('Home', $texts[0]);
    $this->assertContains('Administration', $texts);
  }

  /**
   * One session may visit both outcomes.
   *
   * `applies()` declares the contexts and config tag its decision varies by,
   * so the breadcrumb block's cache redirect sees overlapping context sets
   * whichever builder wins; otherwise VariationCache raises "Trying to
   * overwrite a cache redirect". Both trails are asserted on the second visit
   * too: a silently collapsed redirect would serve one page the other's trail.
   */
  public function testOneSessionMayVisitBothOutcomes(): void {
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();

    foreach ([1, 2] as $pass) {
      $this->drupalGet($node->toUrl());
      $this->assertSame(
        ['Home', 'Fixture node'],
        $this->breadcrumbTexts(),
        "Applying page, pass {$pass}.",
      );

      $this->drupalGet(self::UNSUPPORTED_PATH);
      $this->assertContains(
        'Administration',
        $this->breadcrumbTexts(),
        "Non-applying page, pass {$pass}.",
      );
    }
  }

  /**
   * Enabling the setting invalidates a page core had already built.
   *
   * The tag belongs in `applies()`, not only `build()`: when the builder
   * declines, the cached breadcrumb is core's, which has no dependency on the
   * APEX setting. The config save is deliberately not followed by a cache
   * rebuild, which would make this pass regardless.
   */
  public function testEnablingTheSettingInvalidatesAPageCoreHadAlreadyBuilt(): void {
    $this->setBreadcrumbSettings([['breadcrumb__current_page_on', FALSE]]);
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();

    $this->drupalGet($node->toUrl());
    $this->assertNotContains('Fixture node', $this->breadcrumbTexts());

    $this->setBreadcrumbSettings(
      [['breadcrumb__current_page_on', TRUE]],
      rebuild: FALSE,
    );

    $this->drupalGet($node->toUrl());
    $this->assertSame(['Home', 'Fixture node'], $this->breadcrumbTexts());
  }

  /**
   * A hostile node title reaches the trail as text, never as markup.
   *
   * `sanitizeLabel()` ends in `Html::decodeEntities()`, which *removes*
   * escaping. That is safe only because the value is then handed to `Link` and
   * printed through Twig's auto-escaping — so this test is the guard on that
   * assumption rather than on the sanitizer's name.
   */
  public function testAHostileTitleReachesTheTrailAsText(): void {
    $node = $this->breadcrumbNode('<script>alert(1)</script>');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSession()->responseNotContains('<script>alert(1)</script>');
    $this->assertSame(
      ['Home', '<script>alert(1)</script>'],
      $this->breadcrumbTexts(),
    );
  }

  /**
   * An entity-encoded title renders the same as the raw one it encodes.
   *
   * This is what `Html::decodeEntities()` is *for* in this module: a title
   * stored as `Tom &amp; Jerry` would otherwise be double-escaped into
   * `Tom &amp;amp; Jerry` on the way out. Both spellings are asserted together
   * so the pair cannot drift apart.
   */
  public function testAnEntityEncodedTitleRendersLikeItsRawForm(): void {
    $encoded = $this->breadcrumbNode('Tom &amp; Jerry');
    $raw = $this->breadcrumbNode('Tom & Jerry');
    $this->loginAsBreadcrumbAdmin();

    $this->drupalGet($encoded->toUrl());
    $this->assertSame('Tom & Jerry', $this->breadcrumbTrail()[1]['text']);

    $this->drupalGet($raw->toUrl());
    $this->assertSame('Tom & Jerry', $this->breadcrumbTrail()[1]['text']);
  }

  /**
   * The scroll stylesheet is attached only when its own toggle is on.
   *
   * The attachment is lazy and lives in the theme's Twig, gated on both the
   * module being registered and the setting being TRUE — so this is the one
   * end of the scroll feature that demonstrably works.
   */
  public function testTheScrollStylesheetFollowsItsToggle(): void {
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();

    $this->drupalGet($node->toUrl());
    $this->assertContains(
      'breadcrumb-scroll.css',
      $this->breadcrumbStylesheets(),
      'The theme seeds the scroll toggle on.',
    );

    $this->setBreadcrumbSettings([['breadcrumb__scroll_on', FALSE]]);
    $this->drupalGet($node->toUrl());
    $this->assertSame([], $this->breadcrumbStylesheets());
  }

  /**
   * The scroll rules need no modifier class.
   *
   * No breadcrumb template can print `.apex-breadcrumb--scroll`: core's
   * `breadcrumb` theme hook declares only `links`
   * (`ThemeCommonElements.php:109-114`) and `apex_theme`'s
   * `breadcrumb.html.twig:21` hard-codes the `<nav>` classes. The library
   * attachment is already gated on the setting (see
   * ::testTheScrollStylesheetFollowsItsToggle), so the stylesheet styles
   * `ul.apex-breadcrumb__menu` and its presence is the on-switch. This test
   * asserts the class is gone from both the hook and the CSS.
   */
  public function testTheScrollFeatureCarriesNoModifierClass(): void {
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSession()->elementExists('css', '.apex-breadcrumb__nav');
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-breadcrumb--scroll',
    );
    $this->assertSame(
      ['breadcrumb', 'apex-block', 'apex-breadcrumb__nav'],
      $this->classesOf('.apex-breadcrumb__nav'),
      'The nav class list is hard-coded in Twig; nothing can be added to it.',
    );

    $modulePath = \Drupal::service('extension.list.module')
      ->getPath('apex_breadcrumb');
    $css = file_get_contents(
      $this->root . '/' . $modulePath . '/css/breadcrumb-scroll.css',
    );
    $this->assertIsString($css);

    // Comments are stripped first so documentation may name the class.
    $declarations = preg_replace('#/\*.*?\*/#s', '', $css);
    $this->assertIsString($declarations);
    $this->assertStringNotContainsString(
      'apex-breadcrumb--scroll',
      $declarations,
      'No selector may depend on a class no template can emit.',
    );
    $this->assertStringContainsString(
      'ul.apex-breadcrumb__menu {',
      $declarations,
      'It styles the trail directly; the attachment is the gate.',
    );
  }

}
