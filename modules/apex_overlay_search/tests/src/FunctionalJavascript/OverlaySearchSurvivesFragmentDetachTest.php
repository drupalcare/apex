<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The outside-click listener is never duplicated by a detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. detach()
 * used to remove the listener's once() stamp from `body` on ANY 'unload',
 * reaching outside its context, and never removed the listener itself. The
 * next initialization of the overlay then bound a second document listener
 * beside the first. detach() now aborts the listener, and only when its
 * context holds `#overlay-search`.
 *
 * The probe replaces the public toggle with a counter and forces the open
 * flag: the real toggle closes the overlay, and the next listener then
 * returns early on the closed flag, which would hide a duplicate.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlaySearchSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * The same module set as OverlaySearchTriggerSinkTest, which documents why
   * each is needed for the overlay to render at all.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    'apex_search',
    'search_api',
    'search_api_db',
    'views',
  ];

  /**
   * A fragment detach keeps the listener, and a re-init does not double it.
   */
  public function testOneOutsideClickListenerAcrossDetaches(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);
    $this->assertSame(
      1,
      $this->outsideClickCalls(),
      'After an Ajax-shaped detach of a fragment holding no #overlay-search '
      . 'an outside click should reach exactly one listener.',
    );

    // Re-initialize the overlay the way an Ajax swap of its container does.
    $this->getSession()->executeScript(<<<'JS'
      var parent = document.getElementById('overlay-search').parentElement;
      Drupal.detachBehaviors(parent, drupalSettings);
      Drupal.attachBehaviors(parent, drupalSettings);
    JS);
    $this->assertSame(
      1,
      $this->outsideClickCalls(),
      'After the overlay was detached and attached again an outside click '
      . 'reached more than one document listener: detach() dropped the '
      . 'once() stamp but left the old listener bound.',
    );
  }

  /**
   * Control: a detach of the context holding the overlay ends the listener.
   */
  public function testDetachHoldingTheOverlayEndsTheListener(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.body, drupalSettings);',
    );
    $this->assertSame(
      0,
      $this->outsideClickCalls(),
      'Detaching the context that holds #overlay-search left the document '
      . 'click listener bound.',
    );
  }

  /**
   * Stores the settings, logs in and waits for the overlay to initialize.
   */
  private function openPage(): void {
    $this->enableSearchEngine();
    $this->setOverlaySearchSettings([
      ['overlay_search__use_default_trigger', TRUE],
      ['overlay_search__close_on_outside_click', TRUE],
    ]);
    $this->loginAsOverlaySearchAdmin();

    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        '#overlay-search[data-once~="apex-overlay-search-init"]',
      ),
      'The overlay must be initialized before anything is detached.',
    );
  }

  /**
   * Clicks outside the overlay and counts the listeners that acted.
   *
   * @return int
   *   How many times the document listener called the public toggle.
   */
  private function outsideClickCalls(): int {
    return (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var original = Drupal.apex.overlaySearchToggle;
        var calls = 0;
        Drupal.apex.overlaySearchToggle = function () { calls++; };
        Drupal.apex.overlaySearch.isOpen = true;
        var outside = document.createElement('div');
        document.body.appendChild(outside);
        outside.click();
        outside.remove();
        Drupal.apex.overlaySearch.isOpen = false;
        Drupal.apex.overlaySearchToggle = original;
        return calls;
      })();
    JS);
  }

}
