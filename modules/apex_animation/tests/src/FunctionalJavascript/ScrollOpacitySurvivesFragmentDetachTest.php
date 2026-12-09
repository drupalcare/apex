<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The scroll fade keeps its window listeners through a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * core/misc/ajax.js detaches every replaced wrapper with that default. The
 * behavior used to treat any 'unload' as the end of the page and removed
 * every window listener it owned, so one Ajax swap anywhere on the page left
 * the fade elements processed but frozen. A handler now ends only on a
 * whole-document detach, or when every element it animates is inside the
 * detached context.
 *
 * The handler count is measured rather than opacity: opacity depends on
 * scroll position and animation frames, the count is what detach() changes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
#[RunTestsInSeparateProcesses]
final class ScrollOpacitySurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_animation'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('apex_theme.settings')
      ->set('animation__scroll_opacity_on', TRUE)
      ->save();
    $this->rebuildAll();

    // The behavior disables itself below its breakpoint (992px default).
    $this->getSession()->resizeWindow(1280, 900);
  }

  /**
   * A detach of an unrelated fragment leaves the handler running.
   */
  public function testUnrelatedFragmentDetachKeepsTheHandler(): void {
    $this->assertSame(1, $this->openPage());

    $after = (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var fragment = document.createElement('div');
        document.body.appendChild(fragment);
        Drupal.detachBehaviors(fragment, drupalSettings);
        fragment.remove();
        return Drupal.behaviors.apexAnimationScrollOpacity.handlers.size;
      })();
    JS);

    $this->assertSame(
      1,
      $after,
      'An Ajax-shaped detach of a fragment holding no .apex-fade element '
      . 'removed the scroll handler, so every fade on the page froze.',
    );
  }

  /**
   * Control: a detach that holds every animated element does tear it down.
   */
  public function testDetachHoldingTheElementsEndsTheHandler(): void {
    $this->assertSame(1, $this->openPage());

    $after = (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        Drupal.detachBehaviors(document.body, drupalSettings);
        return Drupal.behaviors.apexAnimationScrollOpacity.handlers.size;
      })();
    JS);

    $this->assertSame(
      0,
      $after,
      'Detaching the context that holds every animated element left the '
      . 'handler and its window listeners behind.',
    );
  }

  /**
   * Loads the front page and returns how many handlers the behavior holds.
   *
   * @return int
   *   The handler count once the behavior has claimed the fade elements.
   */
  private function openPage(): int {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      '.apex-fade[data-once~="apex-animation-scroll-opacity"]',
    );

    return (int) $this->getSession()->evaluateScript(
      'Drupal.behaviors.apexAnimationScrollOpacity.handlers.size',
    );
  }

}
