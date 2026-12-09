<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The scroll fade cannot hide the page while the live color panel is open.
 *
 * With the scroll fade on, opening `#apex-color-panel` left grouped regions at
 * opacity 0. apex_color_editor's open() hands `window.scrollY` to
 * `.apex-color-preview`, so the page becomes a pane that scrolls inside the
 * panel; the fade is driven by `window` scroll, concludes every region is
 * below the fold and writes `opacity: 0`, and scrolling the preview fires no
 * window event.
 *
 * The fix is one CSS rule, which has no lifecycle to lose and cannot leak a
 * listener on detach (a JS listener on an `apex:color-panel:toggle` event was
 * inert and removed). This file pins the three things that make it work.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class ColorPanelSuspendContractDriftTest extends TestCase {

  /**
   * The stylesheet that defends the fade against the panel.
   */
  private const CSS = 'modules/apex_animation/assets/css/scroll-opacity.css';

  /**
   * Reads a file under modules/apex.
   *
   * @param string $relative
   *   Path relative to the apex module root.
   *
   * @return string
   *   The file contents.
   */
  private function source(string $relative): string {
    $path = dirname(__DIR__, 3) . '/' . $relative;
    $this->assertFileExists($path, sprintf(
      'The contract names %s, which no longer exists.',
      $relative,
    ));

    return (string) file_get_contents($path);
  }

  /**
   * The rule keys off the panel's own open class.
   *
   * The class is apex_color_editor's; if it is renamed this rule silently
   * stops matching, so the name is asserted at both ends.
   */
  public function testTheRuleKeysOffThePanelsOpenClass(): void {
    $css = $this->source(self::CSS);
    $js = $this->source('modules/apex_color_editor/js/live-editor.js');

    // Matched with its closing paren, not as a bare substring: the old name
    // is a prefix of `--opened`, so a substring cannot detect that rename.
    $this->assertStringContainsString('.apex-color-container--open)', $css,
      'The stylesheet no longer keys off the panel state.');
    $this->assertStringContainsString(
      "classList.add('apex-color-container--open')",
      $js,
      'apex_color_editor no longer sets the class the CSS rule depends on, so '
      . 'the rule matches nothing and the reported bug returns silently.',
    );
    $this->assertStringContainsString('.apex-fade', $css,
      'The rule no longer targets the faded region slots.');
  }

  /**
   * The declaration is `!important`, and that is load-bearing.
   *
   * Scroll-opacity.js writes `element.style.opacity` inline, and an inline
   * declaration outranks any normal stylesheet rule whatever its specificity
   * or cascade layer; only `!important` beats it.
   */
  public function testTheDeclarationCanBeatTheInlineOpacity(): void {
    $css = $this->source(self::CSS);

    $this->assertMatchesRegularExpression(
      '/opacity:\s*1\s*!important/',
      $css,
      'The rule sets opacity without !important, so the inline value written '
      . 'by scroll-opacity.js wins and the regions stay invisible.',
    );
    $this->assertStringNotContainsString('@layer', $css,
      'The rule was put in a cascade layer. Layered rules lose to un-layered '
      . 'ones before specificity is considered, and this one has to win.');
  }

  /**
   * The stylesheet actually ships with the behavior it defends.
   *
   * A rule in a file no library references is not a fix; it is a file.
   */
  public function testTheStylesheetIsAttachedWithTheScrollFade(): void {
    $builder = $this->source(
      'modules/apex_animation/src/Service/Animation/AnimationLibraryBuilder.php',
    );

    $this->assertStringContainsString('buildScrollOpacityLibrary', $builder,
      'Control: the scroll-fade library builder was not found.');
    $this->assertStringContainsString("/css/scroll-opacity.css' => []", $builder,
      'The stylesheet is not attached to the scroll-opacity library, so it '
      . 'never reaches a page and the fix is inert.');
  }

}
