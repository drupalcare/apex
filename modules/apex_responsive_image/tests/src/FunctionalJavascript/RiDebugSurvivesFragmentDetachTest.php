<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The debug overlay keeps tracking its images through a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. The
 * behavior used to treat any 'unload' as the end of the page: it cleared the
 * poll interval and the window resize listener of EVERY tracked image, so one
 * Ajax swap anywhere froze every overlay on the page. An image is now released
 * only when the detached context is or contains it.
 *
 * The tracked count is measured rather than the overlay text: the text
 * depends on image loading and timers, the count is what detach() changes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class RiDebugSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_responsive_image'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The library is attached only while this state flag is set
    // (ApexResponsiveImageHooks::pageAttachments()).
    $this->container->get('state')->set('apex_responsive_image.debug', TRUE);
  }

  /**
   * A detach of an unrelated fragment leaves the tracked image running.
   */
  public function testUnrelatedFragmentDetachKeepsTheImage(): void {
    $this->assertSame(1, $this->openPage());

    $after = (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var fragment = document.createElement('div');
        document.body.appendChild(fragment);
        Drupal.detachBehaviors(fragment, drupalSettings);
        fragment.remove();
        return Drupal.behaviors.apexResponsiveImageDebug._tracked.length;
      })();
    JS);

    $this->assertSame(
      1,
      $after,
      'An Ajax-shaped detach of a fragment holding no image cleared the '
      . 'interval and resize listener of an image outside it, so every '
      . 'overlay on the page froze.',
    );
  }

  /**
   * Control: a detach whose context IS the image releases it.
   *
   * The context itself is the case querySelectorAll() cannot see.
   */
  public function testDetachOfTheImageItselfReleasesIt(): void {
    $this->assertSame(1, $this->openPage());

    $after = (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        Drupal.detachBehaviors(
          document.getElementById('apex-ri-debug-fixture'),
          drupalSettings
        );
        return Drupal.behaviors.apexResponsiveImageDebug._tracked.length;
      })();
    JS);

    $this->assertSame(
      0,
      $after,
      'Detaching the image itself left its interval and listeners behind.',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        'document.getElementById("apex-ri-debug-fixture")'
        . '.matches("[data-once~=\'apex-ri-debug\']")',
      ),
      'Detaching the image did not remove its once() stamp, so a later '
      . 'attach could never track it again.',
    );
  }

  /**
   * A released image leaves no overlay behind, so a re-attach adds one.
   *
   * Releasing the once() mark makes a re-attach reachable; without removing
   * the old overlay that re-attach stacks a second one on the image.
   */
  public function testReleaseThenReattachLeavesOneOverlay(): void {
    $this->assertSame(1, $this->openPage());

    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var wrapper = document.getElementById('apex-ri-debug-fixture-wrapper');
        var img = document.getElementById('apex-ri-debug-fixture');
        Drupal.detachBehaviors(img, drupalSettings);
        var released = {
          overlays: wrapper.querySelectorAll('pre').length,
          position: wrapper.style.position,
        };
        Drupal.attachBehaviors(wrapper, drupalSettings);
        return {
          released: released,
          overlays: wrapper.querySelectorAll('pre').length,
          tracked: Drupal.behaviors.apexResponsiveImageDebug._tracked.length,
        };
      })();
    JS);

    $this->assertSame(
      ['overlays' => 0, 'position' => 'static'],
      $state['released'],
      'Releasing the image left its overlay, or did not restore the '
      . "wrapper's own position exactly.",
    );
    $this->assertSame(
      1,
      $state['overlays'],
      'Detaching the image and attaching it again stacked a second overlay.',
    );
    $this->assertSame(1, $state['tracked']);
  }

  /**
   * Two images sharing one wrapper restore it only when both are released.
   *
   * The wrapper is img.parentElement, so two srcset images in one paragraph
   * share it: the first release must not restore the position the second
   * overlay still needs, and the last must restore the original.
   */
  public function testSharedWrapperIsRestoredByTheLastRelease(): void {
    $this->assertSame(1, $this->openPage());

    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var wrapper = document.createElement('div');
        wrapper.style.position = 'static';
        var first = document.createElement('img');
        var second = document.createElement('img');
        [first, second].forEach(function (img) {
          img.alt = '';
          img.setAttribute('srcset', '/styles/small/b.jpg 320w');
          wrapper.appendChild(img);
        });
        document.body.appendChild(wrapper);
        Drupal.attachBehaviors(wrapper, drupalSettings);
        var attached = wrapper.querySelectorAll('pre').length;
        Drupal.detachBehaviors(first, drupalSettings);
        var afterFirst = {
          overlays: wrapper.querySelectorAll('pre').length,
          position: wrapper.style.position,
        };
        Drupal.detachBehaviors(second, drupalSettings);
        return {
          attached: attached,
          afterFirst: afterFirst,
          afterBoth: {
            overlays: wrapper.querySelectorAll('pre').length,
            position: wrapper.style.position,
          },
        };
      })();
    JS);

    $this->assertSame(2, $state['attached']);
    $this->assertSame(
      ['overlays' => 1, 'position' => 'relative'],
      $state['afterFirst'],
      'Releasing one of two images restored the shared wrapper while the '
      . "other image's overlay still needs it positioned.",
    );
    $this->assertSame(
      ['overlays' => 0, 'position' => 'static'],
      $state['afterBoth'],
      "Releasing both images did not restore the wrapper's own position.",
    );
  }

  /**
   * Control: a detach of a container holding the image releases it.
   */
  public function testDetachOfTheWrapperReleasesTheImage(): void {
    $this->assertSame(1, $this->openPage());

    $after = (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        Drupal.detachBehaviors(document.body, drupalSettings);
        return Drupal.behaviors.apexResponsiveImageDebug._tracked.length;
      })();
    JS);

    $this->assertSame(
      0,
      $after,
      'Detaching the body, which holds the image, left it tracked.',
    );
  }

  /**
   * Loads a page, adds one srcset image and returns the tracked count.
   *
   * @return int
   *   How many images the behavior tracks once it has claimed the fixture.
   */
  private function openPage(): int {
    $this->drupalGet('<front>');

    // The fixture is the only srcset image on a stark page; its URLs need
    // not resolve, the behavior only reads the attribute.
    $this->getSession()->executeScript(<<<'JS'
      var wrapper = document.createElement('div');
      wrapper.id = 'apex-ri-debug-fixture-wrapper';
      // A set value, so a release that blanks it instead of restoring it
      // is told apart from one that restores it.
      wrapper.style.position = 'static';
      var img = document.createElement('img');
      img.id = 'apex-ri-debug-fixture';
      img.alt = '';
      img.setAttribute(
        'srcset',
        '/styles/small/a.jpg 320w, /styles/large/a.jpg 960w'
      );
      wrapper.appendChild(img);
      document.body.appendChild(wrapper);
      Drupal.attachBehaviors(wrapper, drupalSettings);
    JS);

    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        '#apex-ri-debug-fixture[data-once~="apex-ri-debug"]',
      ),
      'The behavior must claim the image before anything is detached.',
    );

    return (int) $this->getSession()->evaluateScript(
      'Drupal.behaviors.apexResponsiveImageDebug._tracked.length',
    );
  }

}
