<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\FunctionalJavascript;

use Drupal\block\BlockInterface;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the two invariants of this module that need a real browser.
 *
 * A stored zero duration reaches the CSS property, and detach releases the
 * custom triggers.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginBehaviorTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login'];

  /**
   * The Login Overlay block apex_theme places through its optional config.
   */
  private const BLOCK_ID = 'apex_theme_loginoverlay';

  /**
   * The custom-trigger selector this test configures the block with.
   */
  private const CUSTOM_SELECTOR = '.apex-test-custom-trigger';

  /**
   * An anonymously reachable page that is NOT a login route.
   *
   * `<front>` cannot be used: the testing profile's front page is
   * `/user/login` (PreloaderPageOutputTest.php:119), where the block stands
   * down, mirroring core's UserLoginBlock::blockAccess()
   * (core/modules/user/src/Plugin/Block/UserLoginBlock.php:71-78).
   */
  private const NON_LOGIN_PATH = 'user/password';

  /**
   * The once() key attach() derives from that selector.
   *
   * Hardcoded: a test that recomputes the source's derivation cannot catch a
   * change to it. This literal is the contract between attach() and detach().
   */
  private const CUSTOM_ONCE_KEY = 'apex-overlay-login-custom--apex-test-custom-trigger';

  /**
   * A stored 0 duration reaches the CSS property instead of being dropped.
   *
   * 0 is legal and means "no animation"; `#applyCssVariables()` must not
   * drop it with a truthy check. The value is only in drupalSettings and the
   * JS-written custom property, so it needs a browser. The non-zero control
   * proves the property is driven by the setting, since an unset property
   * reads as an empty string.
   */
  public function testALegalZeroDurationReachesTheCssProperty(): void {
    $this->configureBlock(['animation_duration' => 0]);
    $this->drupalGet(self::NON_LOGIN_PATH);
    $this->waitForOverlayBehavior();

    $this->assertSame(
      '0ms',
      $this->durationProperty(),
      'A stored 0 must reach the custom property. An empty value here means '
      . 'the JS dropped it, and the builder\'s "no animation" does nothing.',
    );

    // Control: a different stored value reads differently.
    $this->configureBlock(['animation_duration' => 450]);
    $this->drupalGet(self::NON_LOGIN_PATH);
    $this->waitForOverlayBehavior();

    $this->assertSame(
      '450ms',
      $this->durationProperty(),
      'Control: the property tracks the stored setting, so the 0 above was '
      . 'a written value and not an unset one.',
    );
  }

  /**
   * Detach("unload") undoes the custom triggers attach() bound.
   *
   * Each once-key is recorded in a module-scoped Map so detach releases what
   * attach claimed. This asserts once()'s bookkeeping rather than "clicking no
   * longer opens the overlay", which would pass anyway: `destroy()` deletes
   * `dialog.loginOverlay`, making the click handler a no-op.
   */
  public function testDetachReleasesTheCustomTriggersAttachBound(): void {
    $this->configureBlock(['custom_triggers' => self::CUSTOM_SELECTOR]);
    $this->drupalGet(self::NON_LOGIN_PATH);
    $this->waitForOverlayBehavior();

    // A page element the configured selector matches, plus one it does not.
    $this->getSession()->executeScript(<<<'JS'
      var hit = document.createElement('button');
      hit.className = 'apex-test-custom-trigger';
      hit.id = 'apex-test-hit';
      document.body.appendChild(hit);

      var miss = document.createElement('button');
      miss.className = 'apex-test-unrelated';
      miss.id = 'apex-test-miss';
      document.body.appendChild(miss);

      Drupal.attachBehaviors(document.body, drupalSettings);
    JS);

    $this->assertJsCondition(
      $this->onceExpression('apex-test-hit'),
      5000,
      'attach() must claim an element the configured custom selector matches.',
    );

    // Control: an unmatched element is never claimed.
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        $this->onceExpression('apex-test-miss'),
      ),
      'An unrelated element must not carry the custom-trigger once key.',
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        $this->onceExpression('apex-test-hit'),
      ),
      'detach("unload") must release the custom trigger it bound. A key still '
      . 'present means the listeners outlived the behavior, which on an AJAX '
      . 'page leaves them on elements that are about to be replaced.',
    );
  }

  /**
   * Waits until the overlay behavior has attached to the dialog.
   */
  private function waitForOverlayBehavior(): void {
    $this->assertSession()->waitForElement(
      'css',
      '#overlay-login[data-once~="apex-overlay-login"]',
    );
  }

  /**
   * A JS expression: does this element carry the custom-trigger once key.
   *
   * @param string $id
   *   The element id.
   *
   * @return string
   *   A JavaScript boolean expression.
   */
  private function onceExpression(string $id): string {
    return sprintf(
      '(document.getElementById("%s")?.getAttribute("data-once") ?? "")'
      . '.split(" ").indexOf("%s") !== -1',
      $id,
      self::CUSTOM_ONCE_KEY,
    );
  }

  /**
   * The animation-duration custom property the JS wrote on the dialog.
   *
   * @return string
   *   The property value, or an empty string when it was never set.
   */
  private function durationProperty(): string {
    // An expression, not a statement block: Mink's evaluateScript() prepends
    // `return `, so a `var` opener is a syntax error. Optional chaining yields
    // NULL for an absent overlay instead of a raw JavaScriptError.
    $value = $this->getSession()->evaluateScript(
      'document.querySelector("#overlay-login")?.style'
      . '.getPropertyValue("--apex-overlay-login-animation-duration") ?? null',
    );
    $this->assertNotNull(
      $value,
      'No #overlay-login on the page, so the duration could not be read. '
      . 'The block stands down on user.login / user.logout -- check the path '
      . 'this test navigated to.',
    );

    return trim((string) $value);
  }

  /**
   * Writes settings onto the placed Login Overlay block.
   *
   * @param array<string, mixed> $settings
   *   Setting keys and values to merge over the block's current settings.
   */
  private function configureBlock(array $settings): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);
    $this->assertInstanceOf(BlockInterface::class, $block);

    $block->set('settings', $settings + $block->get('settings'))->save();
  }

}
