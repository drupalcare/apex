<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\block\BlockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: what the server emits before any JavaScript runs.
 *
 * Nine of the thirteen settings are read only by `overlay-login.js`; this
 * class proves the layer beneath: the block renders only for the right
 * visitors, the values reach `drupalSettings` in the shape the JS destructures,
 * and the login link picks up the trigger attributes.
 *
 * `hexToRgba()` folds color and opacity into one `rgba()` string server-side,
 * and `ApexOverlayLoginHooks::linkAlter()` decorates the login link.
 *
 * The trigger text does not reach APEX's own account menu server-side: the
 * `apex_menu:item` component prints the menu link's title, so the attributes
 * arrive and the label does not, until `setTriggerLabel()` rewrites it in JS.
 * `testTheApexAccountMenuGetsTheAttributesButKeepsItsOwnLabel()` states this.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginRenderTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login', 'block'];

  /**
   * The block apex_theme places in its overlay_login region.
   */
  private const BLOCK_ID = 'apex_theme_loginoverlay';

  /**
   * Id of the core-rendered account menu this class places for contrast.
   */
  private const CORE_MENU_ID = 'coreaccountmenu';

  /**
   * The login link inside the core-rendered account menu.
   */
  private const CORE_LOGIN_LINK = '#block-coreaccountmenu a[href$="/user/login"]';

  /**
   * The login link inside the account menu apex_theme actually ships.
   */
  private const APEX_LOGIN_LINK = '.apex-menu__link--account[href$="/user/login"]';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Core ships `front: /user/login` (system.site.yml:9), which is a route
    // the overlay stands down on. `/user/register` needs no content type and
    // is open to anonymous visitors.
    $this->config('system.site')->set('page.front', '/user/register')->save();

    // A core-rendered account menu, to observe the hook on core's
    // LinkGenerator path as well as apex_menu's.
    $this->drupalPlaceBlock('system_menu_block:account', [
      'region' => 'header',
      'id' => self::CORE_MENU_ID,
    ]);
  }

  /**
   * An anonymous visitor gets the dialog, with the core login form inside it.
   *
   * The block renders nothing beyond core's `user_login_block`.
   */
  public function testTheOverlayRendersForAnonymousVisitors(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '#overlay-login');
    $this->assertSession()->elementExists(
      'css',
      '#overlay-login form.user-login-form input[name="name"]',
    );
    $this->assertSession()->elementExists(
      'css',
      '#overlay-login form.user-login-form input[name="pass"]',
    );
  }

  /**
   * The overlay stands down where a login form already exists.
   *
   * Two login forms on one page break autofill. The route list is core's:
   * `UserLoginBlock::blockAccess()` forbids itself on `user.login` and
   * `user.logout`
   * (core/modules/user/src/Plugin/Block/UserLoginBlock.php:71-78). Both halves
   * are asserted, so switching the feature off everywhere fails.
   */
  public function testTheOverlayStandsDownWhereLoginFormAlreadyExists(): void {
    // On the login route: exactly one login form, and it is not ours.
    $this->drupalGet('user/login');
    $this->assertSession()->elementNotExists('css', '#overlay-login');
    self::assertCount(
      1,
      $this->getSession()->getPage()->findAll(
        'css',
        'input[name="form_id"][value="user_login_form"]',
      ),
      'The login page carries one login form, not two.',
    );

    // Control: off that route the overlay is still present.
    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', '#overlay-login');
    $this->assertSession()->elementExists(
      'css',
      '#overlay-login form.user-login-form input[name="name"]',
    );
  }

  /**
   * The dialog carries the attributes the behavior drives it through.
   *
   * They live in `apex_theme`'s `_overlay-login.html.twig`; the module's JS
   * looks the element up by `#overlay-login` and calls `showPopover()`, so
   * this is a cross-tree contract.
   */
  public function testTheDialogKeepsTheContractTheBehaviorDependsOn(): void {
    $this->drupalGet('<front>');

    $dialog = $this->assertSession()->elementExists('css', '#overlay-login');

    $this->assertSame('auto', $dialog->getAttribute('popover'));
    $this->assertSame('dialog', $dialog->getAttribute('role'));
    $this->assertSame('true', $dialog->getAttribute('aria-modal'));
    $this->assertStringContainsString(
      'apex-overlay-login',
      (string) $dialog->getAttribute('class'),
    );
  }

  /**
   * Signed-in visitors get no dialog, and none of its assets.
   *
   * Asserting the assets as well as the markup distinguishes "hidden" from
   * "not built".
   */
  public function testTheOverlayAndItsAssetsAreAbsentForSignedInVisitors(): void {
    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists('css', '#overlay-login');
    $this->assertSession()->responseNotContains('overlay-login.js');
    $this->assertSession()->responseNotContains('overlay-login.css');
  }

  /**
   * The library is attached on the pages that render the overlay.
   */
  public function testTheLibraryIsAttachedWhereTheOverlayRenders(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->responseContains('overlay-login.js');
    $this->assertSession()->responseContains('overlay-login.css');
  }

  /**
   * Every setting reaches drupalSettings under the key the JS destructures.
   *
   * The JS spreads `drupalSettings.apexOverlayLogin` over its defaults, so a
   * renamed key silently falls back. Types are asserted too. The duration is
   * set away from its default, where the key is omitted by design.
   */
  public function testEverySettingReachesJavaScriptInTheExpectedShape(): void {
    $this->configureBlock(['animation_duration' => 450]);
    $this->drupalGet('<front>');

    $this->assertSame(
      [
        'useMenuLoginLink' => TRUE,
        'triggerText' => 'Login',
        'customTriggers' => '',
        'closeOnEscape' => TRUE,
        'closeOnOutsideClick' => TRUE,
        'focusTrap' => TRUE,
        'announceToScreenReaders' => TRUE,
        'returnFocusOnClose' => TRUE,
        'overlayColor' => 'rgba(0, 0, 0, 0.50)',
        'panelMaxWidth' => 450,
        'animationDuration' => 450,
      ],
      $this->overlaySettings(),
    );
  }

  /**
   * The color and the opacity are folded into one rgba() string server-side.
   *
   * The JS assigns the string straight to a CSS custom property, so this
   * conversion is the only place either value is interpreted.
   */
  public function testTheBackdropIsFoldedIntoOneRgbaStringBeforeItReachesCss(): void {
    $this->configureBlock([
      'overlay_color' => '#3366ff',
      'overlay_opacity' => 25,
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(
      'rgba(51, 102, 255, 0.25)',
      $this->overlaySettings()['overlayColor'],
    );
  }

  /**
   * Unvalidated color and opacity degrade safely.
   *
   * Values are written straight to config, as an import does, bypassing the
   * form. The test asserts the render, since `config:import` does not run
   * schema constraints. The fallback is spelled "0.5" against sprintf's
   * "0.50", so the first assertion proves the fallback branch ran.
   */
  public function testUnvalidatedColorAndOpacityBothDegradeSafely(): void {
    $this->configureBlock(['overlay_color' => '#abc']);
    $this->drupalGet('<front>');
    $this->assertSame(
      'rgba(0, 0, 0, 0.5)',
      $this->overlaySettings()['overlayColor'],
    );

    $this->configureBlock([
      'overlay_color' => '#000000',
      'overlay_opacity' => 500,
    ]);
    $this->drupalGet('<front>');
    $this->assertSame(
      'rgba(0, 0, 0, 1.00)',
      $this->overlaySettings()['overlayColor'],
    );

    // The lower end of the clamp.
    $this->configureBlock([
      'overlay_color' => '#000000',
      'overlay_opacity' => -40,
    ]);
    $this->drupalGet('<front>');
    $this->assertSame(
      'rgba(0, 0, 0, 0.00)',
      $this->overlaySettings()['overlayColor'],
    );
  }

  /**
   * A default animation duration is OMITTED from drupalSettings, not sent.
   *
   * `overlay-login.css` owns the default as `var(--apex-duration-slow)`, which
   * apex_theme sets to 0ms under `prefers-reduced-motion`; an inline value
   * from the JS would outrank it. A non-default duration must still be sent.
   */
  public function testTheDefaultDurationIsOmittedButChangedOneIsSent(): void {
    $this->drupalGet('<front>');
    $this->assertArrayNotHasKey(
      'animationDuration',
      $this->overlaySettings(),
      'A default duration was sent; the theme token is unreachable again.',
    );

    $this->configureBlock(['animation_duration' => 900]);
    $this->drupalGet('<front>');
    $this->assertSame(900, $this->overlaySettings()['animationDuration']);
  }

  /**
   * A core-rendered login link becomes a trigger, label and all.
   *
   * Core's `LinkGenerator` renders both the attributes and the text that
   * `hook_link_alter()` hands back.
   */
  public function testCoreRenderedLoginLinkBecomesFullTrigger(): void {
    $this->configureBlock(['trigger_text' => 'Sign in']);
    $this->drupalGet('<front>');

    $link = $this->assertSession()->elementExists(
      'css',
      self::CORE_LOGIN_LINK,
    );

    $this->assertSame(
      'true',
      $link->getAttribute('data-apex-overlay-login-trigger'),
    );
    $this->assertStringContainsString(
      'apex-overlay-login-trigger',
      (string) $link->getAttribute('class'),
    );
    $this->assertSame('dialog', $link->getAttribute('aria-haspopup'));
    $this->assertSame('overlay-login', $link->getAttribute('aria-controls'));
    $this->assertSame('Sign in', trim($link->getText()));
  }

  /**
   * The menu the theme ships takes the attributes, not the label.
   *
   * `apex_menu:item` prints the menu link's own title. This turns red the day
   * the server-side label starts working.
   */
  public function testTheApexAccountMenuGetsTheAttributesButKeepsItsOwnLabel(): void {
    $this->configureBlock(['trigger_text' => 'Sign in']);
    $this->drupalGet('<front>');

    $link = $this->assertSession()->elementExists(
      'css',
      self::APEX_LOGIN_LINK,
    );

    $this->assertSame(
      'true',
      $link->getAttribute('data-apex-overlay-login-trigger'),
    );
    $this->assertSame('dialog', $link->getAttribute('aria-haspopup'));
    $this->assertSame('Log in', trim($link->getText()));
  }

  /**
   * With the toggle off, the login link is left exactly as it was.
   *
   * `linkAlter()` returns early, so the link keeps its label and gains no
   * trigger attributes.
   */
  public function testTurningTheToggleOffLeavesTheLoginLinkUntouched(): void {
    $this->configureBlock(['use_menu_login_link' => FALSE]);
    $this->drupalGet('<front>');

    $link = $this->assertSession()->elementExists(
      'css',
      self::CORE_LOGIN_LINK,
    );

    $this->assertNull($link->getAttribute('data-apex-overlay-login-trigger'));
    $this->assertNull($link->getAttribute('aria-haspopup'));
    $this->assertStringNotContainsString(
      'apex-overlay-login-trigger',
      (string) $link->getAttribute('class'),
    );
    $this->assertSame('Log in', trim($link->getText()));
  }

  /**
   * A disabled block is not the block the hook reads its settings from.
   *
   * `getBlockConfig()` takes the first enabled block on the plugin in the
   * active theme. The theme scoping is proved by
   * `OverlayLoginOtherThemePlacementTest`.
   */
  public function testDisabledBlockStopsDecoratingTheLoginLink(): void {
    $block = $this->loadBlock();
    $block->disable()->save();

    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists('css', '#overlay-login');
    $link = $this->assertSession()->elementExists(
      'css',
      self::CORE_LOGIN_LINK,
    );
    $this->assertNull($link->getAttribute('data-apex-overlay-login-trigger'));
  }

  /**
   * Returns the overlay's drupalSettings payload from the current page.
   *
   * @return array<string, mixed>
   *   The `apexOverlayLogin` settings the block attached.
   */
  private function overlaySettings(): array {
    $settings = $this->getDrupalSettings();

    $this->assertArrayHasKey('apexOverlayLogin', $settings);

    return $settings['apexOverlayLogin'];
  }

  /**
   * Overwrites block settings the way a config import would.
   *
   * Not through the form: several tests need values the form would reject.
   *
   * @param array<string, mixed> $settings
   *   Settings to merge into the block's stored configuration.
   */
  private function configureBlock(array $settings): void {
    $block = $this->loadBlock();
    $block->set('settings', $settings + $block->get('settings'))->save();
  }

  /**
   * Loads the block entity, freshly, from storage.
   *
   * @return \Drupal\block\BlockInterface
   *   The placed Login Overlay block.
   */
  private function loadBlock(): BlockInterface {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);

    $this->assertInstanceOf(BlockInterface::class, $block);

    return $block;
  }

}
