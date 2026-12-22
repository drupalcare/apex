<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\block\Entity\Block;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Two enabled `apex_overlay_login` placements: only one renders.
 *
 * `apex_theme/partials/_overlay-login.html.twig` wraps the region in ONE
 * `<div id="overlay-login">`, so two placements would duplicate field ids and
 * let the last `drupalSettings.apexOverlayLogin` win. Proved in two halves:
 * - `ApexOverlayLoginHooks::blockBuildAlter()` stands the loser down entirely;
 *   first placed wins, by weight then id.
 * - `OverlayLoginBlock::blockForm()` warns on the loser's configure form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginMultipleInstancesTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login', 'block'];

  /**
   * The block `apex_theme` places in its overlay_login region.
   *
   * Weight 0, and its id sorts before the second block's id.
   */
  private const FIRST_BLOCK_ID = 'apex_theme_loginoverlay';

  /**
   * A second, later-id placement of the same plugin.
   */
  private const SECOND_BLOCK_ID = 'apex_theme_loginoverlay_second';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Core ships `front: /user/login` (system.site.yml:9). The block already
    // stands down on that route, so leaving `<front>` there would test the
    // stand-down instead of the dedup this class is actually about.
    $this->config('system.site')->set('page.front', '/user/register')->save();
  }

  /**
   * Places a second enabled `apex_overlay_login` instance.
   *
   * @param int $weight
   *   The block's region weight.
   *
   * @return \Drupal\block\BlockInterface
   *   The saved block entity.
   */
  private function placeSecondInstance(int $weight = 5): Block {
    $block = Block::create([
      'id' => self::SECOND_BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => 'overlay_login',
      'weight' => $weight,
      'status' => TRUE,
      'plugin' => 'apex_overlay_login',
      'settings' => [
        'id' => 'apex_overlay_login',
        'label' => 'Login Overlay (second)',
        'label_display' => '0',
        'provider' => 'apex_overlay_login',
        'trigger_text' => 'Sign in second instance',
      ],
      'visibility' => [],
    ]);
    $block->save();

    $this->rebuildAll();

    return $block;
  }

  /**
   * Exactly one login form renders when two instances are enabled.
   *
   * The theme's placement sorts first on both weight and id here;
   * `testWeightDecidesBeforeIdBreaksATie()` isolates weight.
   */
  public function testOnlyTheFirstPlacedInstanceRenders(): void {
    $this->placeSecondInstance();

    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '#overlay-login');
    self::assertCount(
      1,
      $this->getSession()->getPage()->findAll(
        'css',
        'input[name="form_id"][value="user_login_form"]',
      ),
      'Two enabled placements must not render two login forms.',
    );

    // Proof the second block never built, not merely that it was hidden.
    $this->assertSession()->responseNotContains('Sign in second instance');
  }

  /**
   * Weight is compared before id breaks a tie.
   *
   * The second instance is lighter (-5 against 0) but has the later id, so
   * it wins only if weight is compared first.
   */
  public function testWeightDecidesBeforeIdBreaksATie(): void {
    $this->placeSecondInstance(weight: -5);

    $this->drupalGet('<front>');

    $this->assertSession()->responseContains('Sign in second instance');
    self::assertCount(
      1,
      $this->getSession()->getPage()->findAll(
        'css',
        'input[name="form_id"][value="user_login_form"]',
      ),
    );
  }

  /**
   * The block form warns when another enabled instance already exists.
   *
   * Asserted on the losing instance's own configure form.
   */
  public function testTheBlockFormWarnsAboutAnotherEnabledInstance(): void {
    $this->placeSecondInstance();

    $this->drupalLogin($this->drupalCreateUser([
      'administer blocks',
      'access administration pages',
    ]));
    $this->drupalGet('admin/structure/block/manage/' . self::SECOND_BLOCK_ID);

    $this->assertSession()->pageTextContains(
      'Another Login Overlay block is already placed and enabled in this theme.',
    );
  }

  /**
   * No warning when this is the only enabled instance.
   *
   * Control for the test above: proves the self-exclusion in
   * `OverlayLoginBlock::anotherEnabledInstanceExists()`.
   */
  public function testNoWarningForTheOnlyInstance(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer blocks',
      'access administration pages',
    ]));
    $this->drupalGet('admin/structure/block/manage/' . self::FIRST_BLOCK_ID);

    $this->assertSession()->pageTextNotContains(
      'Another Login Overlay block is already placed and enabled in this theme.',
    );
  }

}
