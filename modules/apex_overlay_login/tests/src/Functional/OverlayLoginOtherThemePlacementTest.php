<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\block\Entity\Block;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A placement in another theme never stands down the active theme's one.
 *
 * Core renders only the active theme's blocks
 * (core/modules/block/src/BlockRepository.php), and a sub-theme sits next to
 * its installed base theme, so two themes each holding an enabled
 * `apex_overlay_login` placement is a normal site. The other theme's
 * placement here is lighter and its id sorts first: when the dedup counted
 * every theme, it won and apex_theme's overlay opened with no form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginOtherThemePlacementTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login', 'block'];

  /**
   * The placement apex_theme ships in its overlay_login region.
   */
  private const THEME_BLOCK_ID = 'apex_theme_loginoverlay';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Core ships `front: /user/login`, where the block stands down by design.
    $this->config('system.site')->set('page.front', '/user/register')->save();

    $this->container->get('theme_installer')->install(['stark']);
    Block::create([
      'id' => 'aaa_stark_loginoverlay',
      'theme' => 'stark',
      'region' => 'content',
      'weight' => -10,
      'status' => TRUE,
      'plugin' => 'apex_overlay_login',
      'settings' => [
        'id' => 'apex_overlay_login',
        'label' => 'Login Overlay (stark)',
        'label_display' => '0',
        'provider' => 'apex_overlay_login',
        'trigger_text' => 'Sign in from stark',
      ],
      'visibility' => [],
    ])->save();

    $this->rebuildAll();
  }

  /**
   * The active theme's overlay renders its login form.
   */
  public function testActiveThemePlacementRendersItsForm(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '#overlay-login');
    self::assertCount(
      1,
      $this->getSession()->getPage()->findAll(
        'css',
        '#overlay-login input[name="form_id"][value="user_login_form"]',
      ),
      'A placement in another theme must not empty the active theme overlay.',
    );
    // The link settings come from the active theme's placement, not stark's.
    $this->assertSession()->responseNotContains('Sign in from stark');
  }

  /**
   * The configure form does not warn about another theme's placement.
   */
  public function testNoWarningForAnotherThemesPlacement(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer blocks',
      'access administration pages',
    ]));
    $this->drupalGet('admin/structure/block/manage/' . self::THEME_BLOCK_ID);

    $this->assertSession()->pageTextNotContains(
      'Another Login Overlay block is already placed and enabled in this theme.',
    );
  }

}
