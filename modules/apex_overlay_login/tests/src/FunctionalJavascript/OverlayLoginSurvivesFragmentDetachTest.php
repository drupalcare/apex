<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\FunctionalJavascript;

use Drupal\block\BlockInterface;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A fragment detach does not forget the custom-trigger keys.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. detach()
 * used to clear the module-scoped map of custom-trigger once() keys on ANY
 * 'unload', so after one unrelated fragment detach (a dialog closing, with no
 * attach after it) a later detach of the region holding a custom trigger no
 * longer knew its key and left the trigger claimed and its listeners bound.
 * A key is now forgotten only once no element on the page still carries it.
 *
 * Fixture and block id as in OverlayLoginBehaviorTest, which documents them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login'];

  /**
   * The once() key attach() derives from `.apex-test-custom-trigger`.
   */
  private const CUSTOM_ONCE_KEY = 'apex-overlay-login-custom--apex-test-custom-trigger';

  /**
   * After an unrelated fragment detach, the trigger's region still releases.
   */
  public function testRegionDetachAfterFragmentDetachReleasesTheTrigger(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $block = $storage->load('apex_theme_loginoverlay');
    $this->assertInstanceOf(BlockInterface::class, $block);
    $block->set('settings', [
      'custom_triggers' => '.apex-test-custom-trigger',
    ] + $block->get('settings'))->save();

    // Not <front>: the testing profile's front page is /user/login, where
    // the block stands down.
    $this->drupalGet('user/password');
    $this->assertNotNull($this->assertSession()->waitForElement(
      'css',
      '#overlay-login[data-once~="apex-overlay-login"]',
    ));

    $this->getSession()->executeScript(<<<'JS'
      var region = document.createElement('div');
      region.id = 'apex-test-region';
      var hit = document.createElement('button');
      hit.className = 'apex-test-custom-trigger';
      hit.id = 'apex-test-hit';
      region.appendChild(hit);
      document.body.appendChild(region);
      Drupal.attachBehaviors(region, drupalSettings);
    JS);
    $this->assertJsCondition(
      $this->claimed(),
      5000,
      'attach() must claim the custom trigger before anything is detached.',
    );

    // An unrelated fragment, detached with no attach after it.
    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript($this->claimed()),
      'A detach of a fragment that does not hold the trigger released it.',
    );

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.getElementById("apex-test-region"),'
      . ' drupalSettings);',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript($this->claimed()),
      'Detaching the region that holds the custom trigger did not release '
      . 'it: an earlier unrelated detach had cleared the custom-trigger keys, '
      . 'so detach() no longer knew what attach() bound.',
    );
  }

  /**
   * A JS expression: does the trigger still carry its custom once() key.
   *
   * @return string
   *   A JavaScript boolean expression.
   */
  private function claimed(): string {
    return sprintf(
      '(document.getElementById("apex-test-hit")?.getAttribute("data-once")'
      . ' ?? "").split(" ").indexOf("%s") !== -1',
      self::CUSTOM_ONCE_KEY,
    );
  }

}
