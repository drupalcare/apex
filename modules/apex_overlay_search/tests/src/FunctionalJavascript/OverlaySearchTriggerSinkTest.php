<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Does a hostile trigger SVG EXECUTE once it is in a live document?
 *
 * The stored SVG reaching markup and payload is graded by
 * `OverlaySearchRenderTest::testAStoredSvgReachesTheMarkupAndThePayload`. The
 * sanitizer is fail-closed: given clean plus hostile content it logs "Blocked
 * potentially dangerous SVG content" and returns the empty string, so the
 * clean and hostile states are the discriminating pair.
 *
 * What remains is whether the payload runs: neither Twig `|raw` nor
 * `innerHTML` executes a `<script>`, but a surviving `onload` would, silently.
 * Only a live page shows that.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlaySearchTriggerSinkTest extends ApexThemeWebDriverTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    // The block apex_theme seeds into the overlay region is
    // `plugin: apex_search_form` with `dependencies.module: [apex_search]`.
    // Core skips optional config with unmet dependencies, so without this the
    // trigger never renders.
    'apex_search',
    // The engine: Search API is what apex_search detects.
    'search_api',
    // Separate from `search_api`: apex_search's shipped server declares this
    // backend, and without it the server and index are skipped (see
    // SearchApiEngineFixtureTrait).
    'search_api_db',
    // The search box renders only when a results page (a view) exists.
    'views',
  ];

  /**
   * A clean SVG arrives; a hostile one is dropped and never runs.
   */
  public function testAHostileTriggerSvgDoesNotExecuteWhileACleanOneArrives(): void {
    $this->enableSearchEngine();
    // Settings are written before logging in: `setOverlaySearchSettings()`
    // calls `rebuildAll()`, and logging in first leaves the session behind it
    // so the trigger never renders.
    $this->setOverlaySearchSettings([
      ['overlay_search__use_default_trigger', TRUE],
      [
        'overlay_search__trigger_svg',
        '<svg viewBox="0 0 13 13"><circle cx="6" cy="6" r="5"></circle></svg>',
      ],
    ]);
    $this->loginAsOverlaySearchAdmin();

    // State 1, the control: a clean SVG reaches the trigger, proving the
    // region, permission, gate and preprocess work.
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      '.apex-overlay-search__trigger--open button',
    );
    // Not `elementExists('css', '… svg circle')`: Mink converts CSS to XPath
    // and SVG children live in the SVG namespace, so an un-namespaced step
    // cannot match in a real WebDriver DOM (it works in the Functional tier's
    // lenient HTML parse). querySelectorAll asks the DOM directly.
    $this->assertSame(
      1,
      (int) $this->getSession()->evaluateScript(
        "document.querySelectorAll('.apex-overlay-search__trigger--open button svg circle').length",
      ),
      'The stored SVG did not reach the rendered trigger.',
    );
    $this->assertSession()->responseContains('viewBox="0 0 13 13"');

    // State 2, hostile: fail-closed, so the whole payload is dropped and the
    // theme's icon is printed by `|default(svg_search)`.
    $this->setOverlaySearchSettings([
      [
        'overlay_search__trigger_svg',
        '<svg viewBox="0 0 13 13">'
          . '<rect x="1" y="1" width="4" height="4" '
          . 'onload="window.__apexPwned = true"></rect>'
          . '<script>window.__apexPwned = true;</script></svg>',
      ],
    ]);

    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      '.apex-overlay-search__trigger--open button',
    );

    // The trigger still renders via the theme fallback.
    $this->assertGreaterThan(
      0,
      (int) $this->getSession()->evaluateScript(
        "document.querySelectorAll('.apex-overlay-search__trigger--open button svg').length",
      ),
      'The trigger lost its icon entirely, so the assertions below would be '
      . 'about an absent button rather than a rejected payload.',
    );
    $this->assertSession()->responseNotContains('viewBox="0 0 13 13"');
    $this->assertSession()->responseNotContains('onload');
    $this->assertSession()->responseNotContains('__apexPwned');

    // The decisive assertion, and the only one here a Functional test could not
    // make: not merely absent from the markup, never run.
    $this->assertNull(
      $this->getSession()->evaluateScript('window.__apexPwned ?? null'),
      'The hostile trigger SVG EXECUTED in a live page. Neither |raw nor '
      . 'innerHTML runs <script>, so this firing would mean an event-handler '
      . 'attribute survived sanitizing onto a rendered element.',
    );
  }

}
