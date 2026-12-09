<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An affordance that exists only while focused.
 *
 * A skip link is in the DOM from the first byte, so a Functional test passes
 * on a link that is permanently invisible, permanently visible, or correctly
 * focus-revealed. Only a browser decides three things, one test each:
 *  1. The reveal: `skip-links.css` parks the link at
 *     `inset-inline-start: -10000px` at 1x1 and focusing it brings it on
 *     screen at a real size. The test does not require `position: fixed`,
 *     which the theme's reset layer deliberately overrides.
 *  2. Activation: focus moves to the landmark, which gains `tabindex="-1"` if
 *     it had none, a `role="status"` live region is created and removed a
 *     second later, and `preventDefault()` keeps the hash out of the URL.
 *  3. `detach(..., 'unload')` really unhooks the handler.
 *
 * Each test carries a control that could have differed: test 1 blurs and
 * requires the link to park again; test 3 asserts the hash does change once
 * the handler is gone, proving the click landed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
#[RunTestsInSeparateProcesses]
final class SkipLinkFocusRevealTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_a11y'];

  /**
   * The transient announcement the skip-link handler creates.
   *
   * Narrow on purpose: `[role="status"][aria-live="polite"]` alone also
   * matches the permanent `#messages` region apex_theme renders on every page.
   * The handler's region is a bare `div.visually-hidden` with no id, so
   * `:not([id])` separates the region that should vanish from the one that
   * should not.
   */
  private const ANNOUNCEMENT =
    "div.visually-hidden[role='status'][aria-live='polite']:not([id])";

  /**
   * The link under test.
   *
   * The first one a stock install emits; which links exist is the Functional
   * tier's question.
   */
  private const LINK = '.apex-skip-link';

  /**
   * The link is off-screen until focused, and goes back when it is not.
   *
   * The blur half is the control: without it this passes on a link that is
   * always visible, the regression a stray specificity change produces.
   */
  public function testTheLinkIsOffScreenUntilFocusedAndReturnsOnBlur(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement('css', self::LINK);

    $parked = $this->linkGeometry();
    $this->assertSame(
      'absolute',
      $parked['position'],
      'Unfocused, the skip link is absolutely positioned so it can be parked '
      . 'outside the viewport without affecting layout.',
    );
    $this->assertLessThan(
      -1000.0,
      $parked['left'],
      sprintf(
        'Unfocused, the link must sit far outside the viewport; its left edge '
        . 'computed to %.1fpx. A link at a sane coordinate is a visible link, '
        . 'and nothing in the markup would show that.',
        $parked['left'],
      ),
    );
    $this->assertLessThanOrEqual(
      2.0,
      $parked['width'],
      'Unfocused, the link is collapsed to a pixel. A real width means the '
      . 'reveal rule is winning when nothing is focused.',
    );

    // Focus it exactly as a keyboard user's first Tab would.
    $this->getSession()->executeScript(
      'document.querySelector("' . self::LINK . '").focus();',
    );

    // `position: fixed` is not asserted: it is inert because
    // `apex-normalize.css:147` sets `.visually-hidden:focus { position:
    // static !important }` in `@layer apex.reset`, which wins by design.
    // What is asserted is that the link leaves its parked state and becomes a
    // real, on-screen box.
    $this->assertJsCondition(
      'getComputedStyle(document.querySelector("' . self::LINK . '"))'
      . '.position !== "absolute"',
      5000,
      'On focus the link must leave the parked, absolutely-positioned state. '
      . 'Still "absolute" means no focus rule applied at all and the link is '
      . 'invisible to the keyboard user who just reached it.',
    );

    $revealed = $this->linkGeometry();
    $this->assertGreaterThanOrEqual(
      0.0,
      $revealed['left'],
      'Focused, the link is inside the viewport.',
    );
    $this->assertGreaterThan(
      $parked['width'],
      $revealed['width'],
      'Focused, the link has a real width. Equal widths mean the :focus rule '
      . 'never applied and the link is revealed in name only.',
    );

    // Control: take focus away and require the link to park again.
    $this->getSession()->executeScript(
      'document.querySelector("' . self::LINK . '").blur();',
    );
    $this->assertJsCondition(
      'getComputedStyle(document.querySelector("' . self::LINK . '"))'
      . '.position === "absolute"',
      5000,
      'Blurred, the link must return off-screen. A link that stays visible '
      . 'after focus leaves is a permanent banner on every page, and the '
      . 'focused-state assertions above would not have noticed.',
    );
  }

  /**
   * Activating it moves focus, announces the landmark, and eats the hash.
   *
   * Four claims that fail independently. The live region is removed after
   * 1000ms, so it exists in no server-rendered markup and its absence looks
   * like correct cleanup unless sampled twice.
   */
  public function testActivatingItMovesFocusAnnouncesAndSuppressesTheHash(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      self::LINK . '[data-once~="apex-a11y-skip-links"]',
    );

    $targetId = (string) $this->getSession()->evaluateScript(
      'document.querySelector("' . self::LINK . '")'
      . '.getAttribute("href").replace("#", "")',
    );
    $this->assertNotSame('', $targetId, 'The link points at an anchor.');
    $this->assertJsCondition(
      'document.getElementById(' . json_encode($targetId) . ') !== null',
      5000,
      'The landmark the link names is on the page. Without it the handler '
      . 'returns early and every assertion below would be measuring nothing.',
    );

    $this->getSession()->executeScript(
      'document.querySelector("' . self::LINK . '").click();',
    );

    // The handler waits 100ms before focusing, so poll rather than read once.
    $this->assertJsCondition(
      'document.activeElement === document.getElementById('
      . json_encode($targetId) . ')',
      5000,
      'Activating the link must move focus to the landmark. This is the whole '
      . 'point of a skip link, and a browser is the only thing that has an '
      . 'activeElement to check.',
    );

    $this->assertSame(
      '-1',
      (string) $this->getSession()->evaluateScript(
        'document.getElementById(' . json_encode($targetId) . ')'
        . '.getAttribute("tabindex")',
      ),
      'A landmark that was not focusable is given tabindex="-1" so it can take '
      . 'programmatic focus without joining the tab order.',
    );

    $this->assertSame(
      '',
      (string) $this->getSession()->evaluateScript('window.location.hash'),
      'The handler calls preventDefault(), so activating the link must NOT '
      . 'push a fragment into the address bar. A hash here means the default '
      . 'jump ran and the smooth-scroll and announcement were bypassed.',
    );

    // The live region exists once focus has moved and is gone a second later.
    $announced = (string) $this->getSession()->evaluateScript(
      '(document.querySelector(' . json_encode(self::ANNOUNCEMENT)
      . ') || {}).textContent || ""',
    );
    $this->assertNotSame(
      '',
      $announced,
      'A polite live region carrying the landmark name must exist right after '
      . 'the jump, or a screen-reader user is moved with no announcement.',
    );

    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::ANNOUNCEMENT) . ')'
      . ' === null',
      5000,
      'The live region is removed after it has been read. One left behind per '
      . 'activation is a leak that nothing else in the suite would surface.',
    );
  }

  /**
   * After detach("unload") the handler is genuinely gone.
   *
   * The positive control is the point: "no live region appeared" would pass
   * equally if the click never happened. So the hash must appear; with
   * `preventDefault()` gone the browser's own fragment jump takes over, which
   * only happens if the click landed.
   */
  public function testDetachOnUnloadUnhooksIt(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      self::LINK . '[data-once~="apex-a11y-skip-links"]',
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    $this->getSession()->executeScript(
      'document.querySelector("' . self::LINK . '").click();',
    );

    $this->assertJsCondition(
      'window.location.hash !== ""',
      5000,
      'With the handler detached the browser performs its own fragment jump, '
      . 'so a hash must appear. If it does not, the click never landed and '
      . 'the assertion below would be proving nothing.',
    );

    $this->getSession()->wait(600);

    $this->assertNull(
      $this->getSession()->evaluateScript(
        'document.querySelector(' . json_encode(self::ANNOUNCEMENT) . ')'
        . ' ? 1 : null',
      ),
      'A detached behavior must not still be announcing. A live region here '
      . 'means detach() left the listener attached, which leaks one more '
      . 'handler per attach for the lifetime of the document.',
    );
  }

  /**
   * The skip link's computed position and box.
   *
   * Computed rather than emitted: the class attribute is identical in both
   * states.
   *
   * @return array{position: string, left: float, width: float}
   *   The resolved position keyword and the border-box geometry.
   */
  private function linkGeometry(): array {
    $raw = $this->getSession()->evaluateScript(<<<'JS'
      (() => {
        const el = document.querySelector('.apex-skip-link');
        const box = el.getBoundingClientRect();
        return {
          position: getComputedStyle(el).position,
          left: box.left,
          width: box.width,
        };
      })()
    JS);

    return [
      'position' => (string) ($raw['position'] ?? ''),
      'left' => (float) ($raw['left'] ?? 0),
      'width' => (float) ($raw['width'] ?? 0),
    ];
  }

}
