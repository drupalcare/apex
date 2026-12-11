<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Functional;

use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_block\Traits\ApexBlockFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: one preprocess hook, and the theme that has to cooperate.
 *
 * `apex_block` emits no CSS, no JavaScript and no markup. Its entire runtime
 * effect is `ApexBlockHooks::preprocessBlock()` writing three variables —
 * `block__title_visibility_enabled`, `configuration.block__title_visibility`
 * and `configuration.block__title_tag` — and `apex_theme`'s
 * `block.html.twig` branching on the first to include
 * `block-title.html.twig`, which reads the other two. **Neither half does
 * anything alone**, which is why this class asserts on rendered HTML rather
 * than on variables: the contract only exists where the two meet, and the theme
 * side is a separate lead's tree that this module cannot see change.
 *
 * The gate is worth stating plainly because it is not where a reader expects.
 * `isFeatureEnabled()` reads `system.theme:default` — the *default front-end
 * theme* — so the feature is off on a site whose default theme is not
 * APEX-based no matter what any theme's settings say, and on an APEX site it is
 * on for every block in every theme.
 *
 * FINDING (d) IS FIXED (Stage 1 walk, 2026-08-13); FINDING (e) REMAINS OPEN
 * and is the maintainer's call.
 *
 * FINDING (d), FIXED: **the legacy conversion was written three times, and the
 * copies disagreed.** `BlockTitleVisibilityMigrator::migrateLegacySettings()`,
 * `ApexBlockHooks::preprocessBlock()` and the block-form alter each mapped
 * core's `label_display` onto a mode in a hand-written `match (TRUE)` that
 * derived from nothing. Their live branches agreed; their NULL branches did
 * not — two wrote `none` (no title in the HTML) while the render path computed
 * `visually_hidden` (title present, screen readers only), so the block form
 * showed a site builder a mode the page had never rendered.
 *
 * A NULL `label_display` was not hypothetical: it is what **finding (a)** left
 * behind on every block saved through the altered block form. Core refills a
 * *missing* `label_display` from the plugin's `defaultConfiguration()` on
 * every save (`system_powered_by_block` declares `'0'`), so the only way into
 * the branch is an explicit NULL. The conversion now has one owner,
 * `BlockTitleVisibilityMigratorInterface::visibilityFromLabelDisplay()`, and
 * the surviving answer is the render path's — so no site's output moved.
 * `testTheMigratorAndThePreprocessAgreeOnANulledLabelDisplay()` puts both
 * answers side by side on one block.
 *
 * FINDING (e), STILL OPEN: **the gate does not reset what it gates.** Rule 27a
 * says a feature toggle deletes the values it gated when it is unchecked.
 * Unticking `block__title_visibility_on` leaves every `block__title_visibility`
 * and `block__title_tag` in place; only *uninstalling* the module clears them.
 * They are the block's third-party settings, so core strips them
 * (`ConfigEntityBase::onDependencyRemoval()`). This is arguably the rule's lock
 * exception — block settings are editor-entered placement config, and
 * re-deriving them is impossible — but the exception requires the toggle be
 * *locked* while data exists, with a count and an explicit clear, and none of
 * that is implemented.
 * `testUncheckingTheGateLeavesEveryStoredBlockValueInPlace()` pins today's
 * behavior, and `testUninstallingTheModuleClearsEveryBlock()` pins the one path
 * that does clear.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
#[RunTestsInSeparateProcesses]
final class BlockTitleRenderTest extends ApexThemeBrowserTestBase {

  use ApexBlockFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_block', 'block', 'node'];

  /**
   * The page the block assertions are made against.
   */
  private ?string $nodePath = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Host page',
    ]);
    $this->nodePath = 'node/' . $node->id();
  }

  /**
   * With the gate off, the theme renders its own fallback title.
   *
   * The counterpart every other assertion here is measured against.
   * `block.html.twig` has two branches and this is the one a site that never
   * enables the feature always takes: a hard-coded `h2` carrying
   * `apex-block-title`, with no visibility logic anywhere near it.
   */
  public function testTheThemeRendersItsFallbackTitleWhileTheGateIsOff(): void {
    $this->placeApexBlock();
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->elementTextContains(
      'css',
      $this->probe('h2.apex-block-title'),
      'Block probe',
    );
    $assert->elementNotExists('css', '.block__title');
  }

  /**
   * With the gate on, the theme switches to the visibility-aware title.
   *
   * The branch swap is the whole integration: one boolean variable decides
   * which of two templates renders the title, and the class name is the only
   * thing in the markup that says which one ran.
   */
  public function testTheGateSwitchesTheThemeToTheVisibilityAwareTitle(): void {
    $this->placeApexBlock();
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->elementTextContains(
      'css',
      $this->probe('h2.block__title'),
      'Block probe',
    );
    $assert->elementNotExists('css', '.apex-block-title');
  }

  /**
   * Visually hidden keeps the title in the HTML and adds the core class.
   *
   * The mode that justifies the feature: core's checkbox can only choose
   * between a visible title and `label_display: '0'`, which core renders as no
   * title at all. `visually-hidden` is core's own utility class, so a screen
   * reader still announces the block.
   */
  public function testVisuallyHiddenKeepsTheTitleAndAddsTheClass(): void {
    $this->placeApexBlock([
      'block__title_visibility' => BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
    ]);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementTextContains(
      'css',
      $this->probe('h2.block__title.visually-hidden'),
      'Block probe',
    );
  }

  /**
   * None removes the title from the markup entirely.
   *
   * Not hidden, not empty — absent. This is the mode a site builder reaches for
   * when a block's title is redundant with its content, and the assertion has
   * to be on absence because a `visually-hidden` title would look identical to
   * a sighted reader.
   */
  public function testNoneRemovesTheTitleFromTheMarkup(): void {
    $this->placeApexBlock([
      'block__title_visibility' => BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
    ]);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->elementExists('css', '#block-apex-block-probe');
    $assert->elementNotExists('css', $this->probe('.block__title'));
    $assert->pageTextNotContains('Block probe');
  }

  /**
   * The configured tag is the element that wraps the title.
   *
   * The accessibility half of the feature: core hard-codes `h2` for every block
   * title, which is wrong on any page whose document outline needs something
   * else. `div` is in the allowlist for exactly that reason and is asserted
   * here because it is the one option that produces no heading at all.
   */
  public function testTheConfiguredTagIsWhatWrapsTheTitle(): void {
    $this->placeApexBlock(['block__title_tag' => 'h4']);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->elementTextContains(
      'css',
      $this->probe('h4.block__title'),
      'Block probe',
    );
    $assert->elementNotExists('css', $this->probe('h2.block__title'));

    $this->setBlockThemeSettings([]);
    $this->container->get('entity_type.manager')->getStorage('block')
      ->load('apex_block_probe')
      ->setThirdPartySetting('apex_block', 'block__title_tag', 'div')
      ->save();
    $this->drupalGet((string) $this->nodePath);

    $assert->elementTextContains(
      'css',
      $this->probe('div.block__title'),
      'Block probe',
    );
    $assert->elementNotExists('css', $this->probe('h4.block__title'));
  }

  /**
   * A tag outside the allowlist falls back to the canonical default.
   *
   * The trust boundary. `block__title_tag` has a schema `Choice` constraint,
   * but a block entity arrives by config import or a plain `save()`, where
   * neither form validation nor constraint validation runs, so the only thing
   * standing between an imported value and `<{{ tag }}>` in a Twig template is
   * the `in_array()` check in the preprocess hook. The test-harness schema
   * checker does not run constraints for this either, so the value can be
   * saved here.
   */
  public function testATagOutsideTheAllowlistFallsBackToTheDefault(): void {
    $this->placeApexBlock(['block__title_tag' => 'script']);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $assert = $this->assertSession();
    $assert->elementTextContains(
      'css',
      $this->probe(
        BlockTitleVisibilityMigratorInterface::DEFAULT_TAG . '.block__title'
      ),
      'Block probe',
    );
    $assert->responseNotContains('<script class="block__title"');
  }

  /**
   * An unmigrated block renders from its legacy label_display.
   *
   * The path a site takes between enabling the feature and touching any block:
   * no `block__title_visibility` is stored, so the preprocess hook maps
   * `label_display` on every render. `'0'` — what core stores for an unticked
   * "Display title", and what `apex_theme` seeds into all sixteen of its own
   * blocks — becomes `visually_hidden`, so the title appears in the HTML for
   * the first time.
   */
  public function testAnUnmigratedBlockRendersFromItsLegacyLabelDisplay(): void {
    $this->placeApexBlock(['label_display' => '0']);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);

    $this->assertSession()->elementTextContains(
      'css',
      $this->probe('h2.block__title.visually-hidden'),
      'Block probe',
    );
  }

  /**
   * FINDING (d), FIXED: both legacy mappings agree on a nulled label_display.
   *
   * The conversion used to be hand-written in three places — the migrator, the
   * preprocess hook and the block-form alter — and they disagreed on NULL:
   * `none` (no title at all) versus `visually_hidden` (title present, screen
   * readers only). It now has one owner,
   * BlockTitleVisibilityMigratorInterface::visibilityFromLabelDisplay(), and
   * the surviving answer is the render path's, so no site's output moved.
   *
   * A NULL `label_display` is no longer reachable through the UI — finding (a)
   * was what produced it, and that is fixed — but the branch is kept and
   * tested because config can still be imported from a site saved before the
   * fix. Omitting the key instead would prove nothing: core refills a missing
   * one from the plugin's `defaultConfiguration()`, so an explicit NULL is the
   * only way into the branch.
   *
   * The test renders first and migrates second so both answers are observed on
   * one block, which is what makes the agreement a fact rather than a reading
   * of the code.
   */
  public function testTheMigratorAndThePreprocessAgreeOnANulledLabelDisplay(): void {
    $block = $this->placeApexBlock(['label_display' => NULL]);
    $this->assertNull(
      $this->storedBlockSettings((string) $block->id())['label_display'],
      'Core refilled label_display; the disagreeing branch is unreachable.',
    );
    $this->enableTitleVisibility();

    // What every page render says while the block is unmigrated.
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementTextContains(
      'css',
      $this->probe('h2.block__title.visually-hidden'),
      'Block probe',
    );

    // What the install-time migration stamps onto the very same block. The
    // sweep also covers apex_theme's own fifteen blocks, so the count is
    // asserted as non-zero and the value is asserted on the probe.
    $this->assertGreaterThan(
      0,
      $this->container->get('apex_block.title_visibility_migrator')
        ->migrateLegacySettings(),
    );
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      $this->storedTitleSettings((string) $block->id())['block__title_visibility'],
      'The migrator and the preprocess hook disagree again on a NULL.',
    );

    // And the render that follows is the SAME page. That is the whole point:
    // materializing the mode must not change what a visitor sees.
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementTextContains(
      'css',
      $this->probe('h2.block__title.visually-hidden'),
      'Block probe',
    );
  }

  /**
   * Migration never overwrites a mode a site builder already chose.
   *
   * The guard that makes running the migration safe more than once — and the
   * reason `hook_install()` can call it unconditionally. Without it, a
   * reinstall would flatten every deliberate `none` back to whatever
   * `label_display` happens to say.
   *
   * Idempotence is asserted as a second run returning zero rather than as an
   * exact first count, because `apex_theme` places fifteen blocks of its own
   * and the first sweep migrates all of them.
   */
  public function testMigrationSkipsABlockThatAlreadyHasAMode(): void {
    $block = $this->placeApexBlock([
      'label_display' => '0',
      'block__title_visibility' => BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
    ]);
    $this->enableTitleVisibility();

    $migrator = $this->container->get('apex_block.title_visibility_migrator');
    $this->assertGreaterThan(0, $migrator->migrateLegacySettings());
    $this->assertSame(0, $migrator->migrateLegacySettings());

    $stored = $this->storedTitleSettings((string) $block->id());
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      $stored['block__title_visibility'],
    );
    $this->assertArrayNotHasKey('block__title_tag', $stored);
  }

  /**
   * Migration does nothing at all while the gate is off.
   *
   * `migrateLegacySettings()` opens with `isFeatureEnabled()`, so installing
   * the module on a stock site — where `apex_theme` seeds the gate to FALSE —
   * touches no block. That is what makes `hook_install()`'s unconditional call
   * harmless, and it is the reason the fixture has to enable the gate before
   * any migration assertion above means anything.
   */
  public function testMigrationDoesNothingWhileTheGateIsOff(): void {
    $block = $this->placeApexBlock();

    $this->assertSame(
      0,
      $this->container->get('apex_block.title_visibility_migrator')
        ->migrateLegacySettings(),
    );
    $this->assertArrayNotHasKey(
      'block__title_visibility',
      $this->storedTitleSettings((string) $block->id()),
    );
  }

  /**
   * FINDING (e): unchecking the gate leaves every stored block value in place.
   *
   * The values survive, and the feature stops reading them — so re-ticking the
   * box restores modes a site builder may have chosen months earlier and
   * forgotten. Rule 27a's lock exception may well be the right answer here,
   * since a block's chosen mode cannot be re-derived once discarded, but the
   * exception requires the toggle be locked with a count and an explicit clear,
   * and nothing implements that today.
   *
   * The assertions describe today. A fix that resets, or one that locks, both
   * turn this test red — which is the point.
   */
  public function testUncheckingTheGateLeavesEveryStoredBlockValueInPlace(): void {
    $block = $this->placeApexBlock([
      'block__title_visibility' => BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
      'block__title_tag' => 'h6',
    ]);
    $this->enableTitleVisibility();
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementNotExists(
      'css',
      $this->probe('.block__title'),
    );

    $this->setBlockThemeSettings([['block__title_visibility_on', FALSE]]);

    $stored = $this->storedTitleSettings((string) $block->id());
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
      $stored['block__title_visibility'],
      'The gate now clears what it gated; delete this finding.',
    );
    $this->assertSame('h6', $stored['block__title_tag']);

    // And the theme falls back, so the title the site builder hid comes back.
    $this->drupalGet((string) $this->nodePath);
    $this->assertSession()->elementTextContains(
      'css',
      $this->probe('h2.apex-block-title'),
      'Block probe',
    );
  }

  /**
   * Uninstalling clears the settings from every block, in every theme.
   *
   * The one path that does remove the values, and the counterpart to finding
   * (e). The values are third-party settings, so each block depends on
   * apex_block and core strips them on uninstall
   * (`ConfigEntityBase::onDependencyRemoval()`); the block itself stays. The
   * module's own cleanup used to skip blocks of non-APEX themes and leave
   * their values behind. Core's path has no theme filter, so the stark block
   * is cleared too.
   *
   * apex_theme requires apex_block, so the theme is uninstalled first; its own
   * blocks go with it, which leaves the stark block as the one to check.
   */
  public function testUninstallingTheModuleClearsEveryBlock(): void {
    $foreign = $this->drupalPlaceBlock('system_powered_by_block', [
      'id' => 'stark_probe',
      'theme' => 'stark',
      'region' => 'content',
      'label' => 'Stark probe',
      'label_display' => 'visible',
    ]);
    $foreign->setThirdPartySetting(
      'apex_block',
      'block__title_visibility',
      BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
    )->save();

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->container->get('theme_installer')->uninstall(['apex_theme']);
    $this->container->get('module_installer')->uninstall(['apex_block']);
    $this->rebuildContainer();

    $this->assertSame([], $this->storedTitleSettings((string) $foreign->id()));
    $this->assertSame('Stark probe', $this->storedBlockSettings((string) $foreign->id())['label']);
  }

  /**
   * Nothing is enabled while the default theme is not APEX-based.
   *
   * The outermost guard, and the one that decides the feature for the whole
   * site. Switching the default theme away from `apex_theme` turns the feature
   * off even though the gate is still stored as TRUE — which is correct, and is
   * also why the gate cannot be read from theme config directly by anything
   * else.
   */
  public function testNothingIsEnabledUnderANonApexDefaultTheme(): void {
    $this->placeApexBlock();
    $this->enableTitleVisibility();

    $this->assertTrue(
      $this->container->get('apex_block.title_visibility_migrator')
        ->isFeatureEnabled(),
    );

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->assertFalse(
      $this->container->get('apex_block.title_visibility_migrator')
        ->isFeatureEnabled(),
    );
    $this->assertSame(
      0,
      $this->container->get('apex_block.title_visibility_migrator')
        ->migrateLegacySettings(),
    );
  }

  /**
   * A block that is not a config entity is left alone.
   *
   * `preprocessBlock()` reads `$variables['elements']['#id']` and loads a block
   * entity from it; blocks rendered without one — the local tasks and page
   * title blocks core renders in some contexts, and anything a module builds
   * inline — must fall straight through. The assertion is that the page renders
   * at all, because an unguarded `load(NULL)` is a fatal, not a wrong title.
   */
  public function testABlockWithNoEntityBehindItDoesNotBreakThePage(): void {
    $this->enableTitleVisibility();

    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer blocks',
    ]));
    $this->drupalGet('admin/structure/block');

    $this->assertSession()->statusCodeEquals(200);
  }

}
