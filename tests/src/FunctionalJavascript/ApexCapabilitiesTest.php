<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the apex/capabilities primitive under a real browser.
 *
 * The capabilities behavior (js/apex-capabilities.js) is attached by
 * ApexHooks::pageAttachments() on any page rendered by an APEX-active theme.
 * It stamps capability classes on <body> from media queries and sets a
 * modality class on the first deliberate pointer interaction. This test
 * asserts the behavior runs and does its job, and — by installing apex_theme
 * with its full dependency set — that the theme installs cleanly.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexCapabilitiesTest extends ApexThemeWebDriverTestBase {

  /**
   * The capability primitive stamps <body> and reacts to pointer modality.
   */
  public function testCapabilityClassesAndModality(): void {
    // Any front-end route rendered by the APEX theme carries the primitive.
    $this->drupalGet('user/login');
    $assert = $this->assertSession();

    // once() stamps data-once on <body> when the behavior attaches, which
    // proves apex/capabilities loaded and executed in the browser.
    $assert->waitForElementVisible('css', 'body[data-once~="apex-capabilities"]');

    $body = $this->getSession()->getPage()->find('css', 'body');
    $this->assertNotNull($body);

    // `pointer` is asserted because the media feature always resolves to
    // exactly one of none/coarse/fine, so exactly one class must be present
    // once the behavior has run. `hover` would be wrong: it can legitimately
    // be absent on a touch-only runner.
    $class = (string) $body->getAttribute('class');
    $this->assertTrue(
      str_contains($class, 'apex-pointer--fine')
      || str_contains($class, 'apex-pointer--coarse')
      || str_contains($class, 'apex-pointer--none'),
      'A pointer capability class is stamped on the body.',
    );

    // Modality is not asserted until a deliberate pointer interaction. A mouse
    // pointerdown sets the mouse-modality class and clears any touch class.
    $this->assertFalse(
      $body->hasClass('apex-modality--mouse'),
      'Mouse modality is absent before any pointer interaction.',
    );
    $this->getSession()->executeScript(
      "document.body.dispatchEvent(new PointerEvent('pointerdown', {pointerType: 'mouse', bubbles: true}));",
    );
    $this->assertJsCondition(
      "document.body.classList.contains('apex-modality--mouse')",
    );
  }

  /**
   * The capability script loads in the footer, not the head.
   *
   * It is a Drupal behavior, so loading it in <head> only pulled core/drupal,
   * drupalSettings and once into the head with no earlier effect.
   */
  public function testCapabilitiesScriptLoadsInFooter(): void {
    $this->drupalGet('user/login');
    $assert = $this->assertSession();
    $assert->waitForElementVisible('css', 'body[data-once~="apex-capabilities"]');
    $assert->elementNotExists('xpath', '//head/script[contains(@src, "apex-capabilities.js")]');
    $assert->elementExists('xpath', '//body//script[contains(@src, "apex-capabilities.js")]');
  }

}
