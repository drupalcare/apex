<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Edge cases of the mobile menu's fragment-aware detach().
 *
 * Complements MenuMobileSurvivesFragmentDetachTest, which places one
 * hamburger: these cases cover detach triggers other than 'unload', repeated
 * and empty contexts, and two hamburgers sharing one resize handler.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuMobileDetachEdgeCaseTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The first block's hamburger button.
   */
  private const FIRST = '#block-apex-menu-test .apex-menu__mobile button';

  /**
   * The second block's hamburger button.
   */
  private const SECOND = '#block-apex-menu-test-two .apex-menu__mobile button';

  /**
   * Whether the mobile resize handler is registered.
   */
  private const REGISTERED = "Drupal.apexMenu.menuState.resizeHandlers.has('mobile')";

  /**
   * Whether the mobile component is registered.
   */
  private const ACTIVE = "Drupal.apexMenu.menuState.activeComponents.has('mobile')";

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'standard']);
  }

  /**
   * Triggers other than 'unload' release nothing.
   *
   * Core passes 'serialize' before a form submit and 'move' for tabledrag;
   * neither removes the element, so the hamburger must stay wired.
   */
  public function testNonUnloadTriggersReleaseNothing(): void {
    $this->openPage(1);

    $error = $this->getSession()->evaluateScript(
      '(function () { try {'
      . 'var wrapper = document.querySelector(' . json_encode(self::FIRST) . ").closest('.apex-menu__mobile');"
      . "Drupal.detachBehaviors(wrapper, drupalSettings, 'serialize');"
      . "Drupal.detachBehaviors(wrapper, drupalSettings, 'move');"
      . "Drupal.detachBehaviors(document, drupalSettings, 'serialize');"
      . "return ''; } catch (e) { return String(e); } })()",
    );
    $this->assertSame('', $error, 'A non-unload detach threw.');

    $this->assertTrue($this->isClaimed(self::FIRST), 'A non-unload detach removed the once() mark.');
    $this->assertTrue((bool) $this->getSession()->evaluateScript(self::REGISTERED), 'A non-unload detach unregistered the resize handler.');
    $this->assertTrue((bool) $this->getSession()->evaluateScript(self::ACTIVE), 'A non-unload detach unregistered the component.');

    // The click listener is still the one attach() added.
    $this->getSession()->executeScript(
      'Drupal.apexMenu.clickedHandler = function (callback) { callback(); };'
      . 'document.querySelector(' . json_encode(self::FIRST) . ').click();',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::FIRST) . ").classList.contains('is-toggled')",
      5000,
      'After a non-unload detach the hamburger no longer opens its menu.',
    );
  }

  /**
   * Empty, off-document and repeated contexts are harmless.
   *
   * A context holding no hamburger, a node outside the document, and a
   * second detach of an already released wrapper must neither throw nor
   * tear down; a full-document detach afterwards still ends everything.
   */
  public function testEmptyAndRepeatedContextsAreHarmless(): void {
    $this->openPage(1);

    $error = $this->getSession()->evaluateScript(
      '(function () { try {'
      . "Drupal.detachBehaviors(document.createElement('div'), drupalSettings);"
      . "var empty = document.createElement('nav'); empty.className = 'apex-menu__mobile';"
      . 'Drupal.detachBehaviors(empty, drupalSettings);'
      . "return ''; } catch (e) { return String(e); } })()",
    );
    $this->assertSame('', $error, 'Detaching an empty or off-document context threw.');
    $this->assertTrue((bool) $this->getSession()->evaluateScript(self::REGISTERED), 'An empty context tore down the resize handler.');
    $this->assertTrue($this->isClaimed(self::FIRST), 'An empty context released the hamburger.');

    $error = $this->getSession()->evaluateScript(
      '(function () { try {'
      . 'var wrapper = document.querySelector(' . json_encode(self::FIRST) . ").closest('.apex-menu__mobile');"
      . 'Drupal.detachBehaviors(wrapper, drupalSettings);'
      . 'Drupal.detachBehaviors(wrapper, drupalSettings);'
      . 'Drupal.detachBehaviors(document, drupalSettings);'
      . "return ''; } catch (e) { return String(e); } })()",
    );
    $this->assertSame('', $error, 'A repeated detach threw.');
    $this->assertFalse((bool) $this->getSession()->evaluateScript(self::REGISTERED), 'The resize handler outlived the last hamburger.');
    $this->assertFalse((bool) $this->getSession()->evaluateScript(self::ACTIVE), 'The component outlived the last hamburger.');
  }

  /**
   * With two hamburgers, releasing one keeps the shared handler for the other.
   *
   * The handler is driven directly: getLayout() is stubbed to change on every
   * call, so the handler's "layout changed" branch resets (un-toggles) every
   * hamburger it serves.
   */
  public function testPartialReleaseKeepsServingTheOtherHamburger(): void {
    $this->placeSecondMenuBlock(['menu__type' => 'standard']);
    $this->openPage(2);

    $this->getSession()->executeScript(
      'var wrapper = document.querySelector(' . json_encode(self::FIRST) . ").closest('.apex-menu__mobile');"
      . 'Drupal.detachBehaviors(wrapper, drupalSettings);',
    );

    $this->assertFalse($this->isClaimed(self::FIRST), 'The released hamburger kept its once() mark.');
    $this->assertTrue($this->isClaimed(self::SECOND), 'Releasing the first hamburger released the second.');
    $this->assertTrue((bool) $this->getSession()->evaluateScript(self::REGISTERED), 'Releasing one of two hamburgers unregistered the shared resize handler.');
    $this->assertTrue((bool) $this->getSession()->evaluateScript(self::ACTIVE), 'Releasing one of two hamburgers unregistered the component.');
    $this->assertSame(
      ['first' => TRUE, 'second' => FALSE],
      $this->runResizeHandler(),
      'The shared resize handler must reset the hamburger still wired and '
      . 'leave the released one alone.',
    );

    // Re-attach the first: the one handler now serves both again.
    $this->getSession()->executeScript(
      'var wrapper = document.querySelector(' . json_encode(self::FIRST) . ").closest('.apex-menu__mobile');"
      . 'Drupal.attachBehaviors(wrapper, drupalSettings);',
    );
    $this->assertTrue($this->isClaimed(self::FIRST), 'The re-attach did not claim the first hamburger again.');
    $this->assertSame(
      ['first' => FALSE, 'second' => FALSE],
      $this->runResizeHandler(),
      'After a re-attach the resize handler must serve both hamburgers.',
    );

    // A full-page detach releases both and ends the shared resources.
    $this->getSession()->executeScript('Drupal.detachBehaviors(document, drupalSettings);');
    $this->assertFalse($this->isClaimed(self::FIRST), 'A document detach kept the first mark.');
    $this->assertFalse($this->isClaimed(self::SECOND), 'A document detach kept the second mark.');
    $this->assertFalse((bool) $this->getSession()->evaluateScript(self::REGISTERED), 'A document detach left the resize handler registered.');
    $this->assertFalse((bool) $this->getSession()->evaluateScript(self::ACTIVE), 'A document detach left the component registered.');
  }

  /**
   * Toggles both hamburgers, runs the mobile resize handler, reports state.
   *
   * @return array{first: bool, second: bool}
   *   Whether each hamburger is still toggled after the handler ran.
   */
  private function runResizeHandler(): array {
    $result = $this->getSession()->evaluateScript(
      '(function () {'
      . 'var a = document.querySelector(' . json_encode(self::FIRST) . ');'
      . 'var b = document.querySelector(' . json_encode(self::SECOND) . ');'
      . "a.classList.add('is-toggled'); b.classList.add('is-toggled');"
      . 'var n = 0; Drupal.apexMenu.getLayout = function () { n++; return \'qa-layout-\' + n + \'-\' + Date.now(); };'
      . "Drupal.apexMenu.menuState.resizeHandlers.get('mobile').handler({isSmallScreen: true});"
      . "return {first: a.classList.contains('is-toggled'), second: b.classList.contains('is-toggled')};"
      . '})()',
    );
    $this->assertIsArray($result);
    return $result;
  }

  /**
   * Whether a hamburger carries the attach() once() mark.
   */
  private function isClaimed(string $selector): bool {
    return (bool) $this->getSession()->evaluateScript(
      'document.querySelector(' . json_encode($selector)
      . ").matches('[data-once~=\"apex-hamburger-init\"]')",
    );
  }

  /**
   * Loads a mobile-width front page and waits for the hamburgers.
   */
  private function openPage(int $count): void {
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertJsCondition(
      "document.querySelectorAll('.apex-menu__mobile button[data-once~=\"apex-hamburger-init\"]').length === " . $count,
      10000,
      'The behavior did not claim the expected hamburgers.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(self::REGISTERED),
      'The mobile resize handler was not registered on load.',
    );
  }

}
