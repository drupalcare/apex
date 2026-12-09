<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Decorate on attach, undo on detach — the mechanism S2-E's seven do not name.
 *
 * WHAT THESE TWO BEHAVIORS ARE. Neither installs a listener. Each adds
 * classes (and, for files, an inline custom property) to markup core rendered,
 * and the browser does the rest. `clickable-images.js` adds
 * `.apex-display-img--clickable` to the ancestor `<a>` of a linked image
 * unless it sits inside one of eleven excluded ancestors;
 * `file-extensions.js` adds `.apex-display-file` and
 * `.apex-display-file--{ext}` to a file span and sets `--apex-file-icon`.
 *
 * WHY NO OTHER TIER CAN SEE THEM: **a Functional test cannot observe a class
 * JavaScript adds.** The module's existing Functional coverage asserts on
 * server-rendered markup and is structurally blind to all of this.
 *
 * THE THREE ASSERTIONS COME FROM THE STAGE 2 RECORD, § S2-E, which wrote them
 * out so the class could be written without re-deriving them:
 *
 *  1. the clickable class lands on a linked image's `<a>` and does **not**
 *     land on one inside an excluded ancestor — *the exclusion list is the
 *     interesting half, and it is the control that can differ*;
 *  2. a `report.pdf` span gets `--pdf` and an icon URL ending `/pdf.svg`,
 *     while an extension absent from the 72-entry `ICON_MAP` gets the
 *     documented fallback rather than a broken URL;
 *  3. `detach(.., 'unload')` removes what `attach()` added.
 *
 * **ASSERTION 3 FAILED ON ONE OF THE TWO WHEN THIS WAS WRITTEN**, which is
 * why the record filed it as a runtime defect rather than a coverage gap:
 * `file-extensions.js` called `once.remove()` and iterated nothing, so both
 * classes and the inline icon survived unload. Its sibling in the same module
 * had always done it correctly — which is what makes it an oversight rather
 * than a policy, and what gave the fix its shape.
 *
 * WHAT THIS TEST DOES NOT PROVE, said plainly. The fixture is authored markup
 * matching the selectors these behaviors document, not a rendered file field.
 * So it pins the decorate/undo contract exactly, and it does **not** pin that
 * core still emits `.field--type-file span.file` for a file field. That second
 * question belongs to core's own markup and would need a file-field fixture;
 * naming the gap here is cheaper than a test that silently stops covering it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_display')]
#[RunTestsInSeparateProcesses]
final class DecorateOnAttachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_display'];

  /**
   * The class clickable-images.js adds to a linked image's ancestor anchor.
   */
  private const CLICKABLE = 'apex-display-img--clickable';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // BOTH BEHAVIORS ARE OFF UNTIL A SETTING TURNS THEM ON, and the theme
    // attaches each library from `html.html.twig:119,122` on the variable
    // alone rather than on the presence of content. So switching both on is
    // necessary AND sufficient here -- which is why the fixture below can be
    // authored markup rather than a rendered file field.
    $this->config('apex_theme.settings')
      ->set('display__file_extensions_on', TRUE)
      ->set('display__clickable_images_on', TRUE)
      ->save();
    $this->rebuildAll();
  }

  /**
   * Fails loudly if the behaviors were never delivered to the page.
   *
   * Without this, a library that stopped being attached -- a renamed setting,
   * a changed Twig condition -- would surface as "the class is missing",
   * which reads as a broken behavior rather than an undelivered one. The two
   * have completely different fixes and identical symptoms.
   */
  private function assertBehaviorsArePresent(): void {
    $present = $this->getSession()->evaluateScript(
      'typeof Drupal.behaviors.apexDisplayClickableImages === "object" && '
      . 'typeof Drupal.behaviors.apexDisplayFileExtensions === "object"',
    );
    $this->assertTrue(
      (bool) $present,
      'One or both apex_display behaviors are not on the page at all, so '
      . 'nothing below is testing them. The libraries are attached from the '
      . 'theme when display__file_extensions_on / display__clickable_images_on '
      . 'are set -- check the setting names and the Twig condition before '
      . 'looking at the JS.',
    );
  }

  /**
   * Both behaviors decorate what they should and skip what they should not.
   */
  public function testAttachDecoratesOnlyWhatItShould(): void {
    $this->drupalGet('<front>');
    $this->assertBehaviorsArePresent();
    $this->buildFixture();

    $state = $this->decorationState();

    // 1a. The plain linked image is decorated.
    $this->assertTrue(
      $state['linkedImage'],
      'A linked image did not get ' . self::CLICKABLE . ' on its anchor.',
    );

    // 1b. THE CONTROL. Same markup, excluded ancestor, opposite answer. This
    // is the assertion that fails if the exclusion list is ever dropped, and
    // without it 1a would pass on a behavior that decorates every anchor on
    // the page.
    $this->assertFalse(
      $state['excludedImage'],
      'An image inside .site-logo WAS decorated. The eleven excluded '
      . 'ancestors are the whole judgment in this behavior -- decorating a '
      . 'logo or a menu image makes chrome look like content.',
    );

    // 2. The extension class and the icon that goes with it.
    $this->assertTrue($state['pdfHasBase'], 'No .apex-display-file on the pdf.');
    $this->assertTrue($state['pdfHasExt'], 'No .apex-display-file--pdf.');
    $this->assertStringEndsWith(
      '/pdf.svg")',
      $state['pdfIcon'],
      'The pdf span did not get the pdf icon.',
    );

    // 2b. An extension the 72-entry ICON_MAP does not know must fall back to
    // a real file, not to a URL naming an icon that was never shipped.
    $this->assertStringEndsWith(
      '/application-octet-stream.svg")',
      $state['unknownIcon'],
      'An unknown extension did not fall back to the documented icon. A URL '
      . 'built from the extension itself would 404 silently and leave the '
      . 'file with no icon at all.',
    );
  }

  /**
   * Detach removes everything both behaviors added.
   *
   * `file-extensions.js` failed this when the test was written: it cleared
   * the once marker and left the classes and the inline icon behind.
   */
  public function testDetachUndoesBothBehaviors(): void {
    $this->drupalGet('<front>');
    $this->assertBehaviorsArePresent();
    $this->buildFixture();

    // Control: it was all there a moment ago, so a clean sweep below is a
    // teardown rather than a fixture that never decorated anything.
    $before = $this->decorationState();
    $this->assertTrue($before['linkedImage'], 'Nothing to tear down.');
    $this->assertTrue($before['pdfHasExt'], 'Nothing to tear down.');
    $this->assertNotSame('', $before['pdfIcon'], 'Nothing to tear down.');

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors('
      . 'document.getElementById("apex-display-fixture"), drupalSettings, '
      . "'unload');",
    );

    $after = $this->decorationState();

    $this->assertFalse(
      $after['linkedImage'],
      'clickable-images.js left its class on the anchor after unload.',
    );
    $this->assertFalse(
      $after['pdfHasBase'],
      'file-extensions.js left .apex-display-file on the span after unload.',
    );
    $this->assertFalse(
      $after['pdfHasExt'],
      'file-extensions.js left .apex-display-file--pdf on the span after '
      . 'unload. This is the half that used to fail: detach() cleared the '
      . 'once marker and iterated nothing.',
    );
    $this->assertSame(
      '',
      $after['pdfIcon'],
      'The inline --apex-file-icon survived unload, so the span still '
      . 'carries an icon from a behavior that no longer owns it.',
    );
  }

  /**
   * Injects the fixture markup and runs the behaviors over it.
   *
   * The markup is authored rather than rendered -- see the class docblock for
   * what that does and does not prove. `attachBehaviors` is called on the
   * fixture element itself, so the surrounding page is not re-attached.
   */
  private function buildFixture(): void {
    $this->getSession()->executeScript(<<<'JS'
      var box = document.createElement('div');
      box.id = 'apex-display-fixture';
      box.innerHTML =
        '<a href="/node/1" id="plain-link"><img src="/a.png" alt="A"></a>' +
        '<div class="site-logo"><a href="/" id="logo-link">' +
        '<img src="/b.png" alt="B"></a></div>' +
        '<div class="field--type-file">' +
        '<span class="file" id="pdf-span">' +
        '<a href="/sites/default/files/report.pdf">report.pdf</a></span>' +
        '<span class="file" id="unknown-span">' +
        '<a href="/sites/default/files/archive.zzz">archive.zzz</a></span>' +
        '</div>';
      document.body.appendChild(box);
      Drupal.attachBehaviors(box, drupalSettings);
    JS);
  }

  /**
   * Reads every decoration the two behaviors can apply, in one round trip.
   *
   * @return array<string, mixed>
   *   The observed state.
   */
  private function decorationState(): array {
    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var byId = function (id) { return document.getElementById(id); };
        var pdf = byId('pdf-span');
        var unknown = byId('unknown-span');
        var plain = byId('plain-link');
        var logo = byId('logo-link');
        return {
          linkedImage: !!plain &&
            plain.classList.contains('apex-display-img--clickable'),
          excludedImage: !!logo &&
            logo.classList.contains('apex-display-img--clickable'),
          pdfHasBase: !!pdf && pdf.classList.contains('apex-display-file'),
          pdfHasExt: !!pdf && pdf.classList.contains('apex-display-file--pdf'),
          pdfIcon: pdf ? pdf.style.getPropertyValue('--apex-file-icon') : '',
          unknownIcon: unknown
            ? unknown.style.getPropertyValue('--apex-file-icon') : ''
        };
      })();
    JS);

    return is_array($state) ? $state : [];
  }

}
