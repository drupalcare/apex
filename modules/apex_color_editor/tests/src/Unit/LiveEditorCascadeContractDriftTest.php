<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins where `live-editor.css` sits in the cascade, and why it needs no force.
 *
 * **The decision this guards, measured on dd.local 2026-09-01.** The live
 * editor looks like admin CSS — only an administrator ever sees it, and a
 * checkup listed it beside the module tree's admin stylesheets as a candidate
 * for un-layering. It is not admin CSS. Both attachment points return early
 * unless `ThemeDetectionServiceInterface::isApexTheme()` is TRUE, so the
 * library only ever reaches a page the APEX theme is rendering: absent from
 * `/admin/content` under Gin, present on the front page under `apex_theme`.
 * The `apex/layers` ladder is parsed alongside it there, which makes
 * `@layer apex.components` the correct home. Un-layering it — the right fix
 * for the six stylesheets that really do render under Gin or Claro — would
 * make it outrank `apex_theme`'s own front-end CSS instead.
 *
 * **Two facts, one of which is not in this file.** The layer is only correct
 * *because* of the gate, and the gate lives in PHP. Nothing else compares
 * them, so a future change making the editor attach on admin routes would
 * leave a stylesheet that quietly loses to Gin at any specificity — the
 * project's own defect class, a control you set and watch do nothing.
 * `testTheAttachmentStillGatesOnAnApexTheme()` is what turns that into a red
 * test with the reason attached.
 *
 * **And the `!important` half.** The file carried 11 until the same day. Every
 * one was removed after enumerating all 2,394 author rules in the live CSSOM
 * and finding no rule outside this file that declares those properties for
 * `.apex-color-toast`, `.apex-color-panel` or `.apex-color-preview`. Stripping
 * the importance changed no computed value; the identical strip flipped every
 * value once a competitor was injected, so the probe discriminated. The one
 * real competitor — `apex-base.css`'s print reset `*, ::before, ::after` — is
 * itself `!important` in `@layer apex.base`, and because layer order is
 * reversed for important declarations it *beat* the toast's own `!important`.
 * The force lost where a competitor existed and was unnecessary where none
 * did. This test keeps it from drifting back in without that measurement.
 *
 * @group apex_color_editor
 */
#[Group('apex_color_editor')]
final class LiveEditorCascadeContractDriftTest extends TestCase {

  /**
   * The layer the stylesheet must declare itself into.
   */
  private const LAYER = '@layer apex.components';

  /**
   * The stylesheet declares no `!important`.
   *
   * Comments are stripped first, deliberately: the file's own docblock
   * discusses `!important` four times, and a scan that can match its own
   * documentation reports a defect that is not there.
   */
  public function testTheStylesheetDeclaresNoImportant(): void {
    $found = $this->countImportant($this->stylesheet());

    $this->assertSame(
      0,
      $found,
      'live-editor.css declares ' . $found . ' `!important`. All 11 it used '
      . 'to carry were removed after measuring that nothing competes for '
      . 'those properties. Adding one back needs a measurement naming the '
      . 'declaration it is losing to — and note that in `@layer '
      . 'apex.components` an `!important` still loses to any earlier layer, '
      . 'which is what apex-base.css\'s print reset already does to it.',
    );
  }

  /**
   * The counter finds importance, and ignores importance inside a comment.
   *
   * Without this the assertion above passes just as happily when the regex is
   * wrong as when the file is clean — an empty result and a broken instrument
   * are the same output.
   */
  public function testTheImportantCounterDiscriminates(): void {
    $fixture = "/* a comment saying !important twice: !important */\n"
      . "a { color: red !important; }\n"
      . "b { color: blue !IMPORTANT; }\n"
      . "c { color: green; }\n";

    $this->assertSame(
      2,
      $this->countImportant($fixture),
      'The counter must see both declarations and neither of the two '
      . 'occurrences inside the comment.',
    );
  }

  /**
   * Every declaration in the stylesheet sits inside `@layer apex.components`.
   */
  public function testTheStylesheetStaysInTheComponentsLayer(): void {
    $css = trim($this->stripComments($this->stylesheet()));

    $this->assertStringStartsWith(
      self::LAYER,
      $css,
      'live-editor.css no longer opens with ' . self::LAYER . '. It renders '
      . 'on front-end pages under the APEX theme, where the apex/layers '
      . 'ladder is parsed, so un-layering it would make it outrank '
      . 'apex_theme\'s own CSS rather than cooperate with it.',
    );
    $this->assertStringEndsWith(
      '}',
      $css,
      'The ' . self::LAYER . ' block is no longer closed at the end of the '
      . 'file, so some declarations sit outside it.',
    );
  }

  /**
   * The stylesheet only ever loads under an APEX theme.
   *
   * This is the fact that makes the layer correct, and it lives in PHP rather
   * than in the CSS. Both attachment points must keep the gate.
   */
  public function testTheAttachmentStillGatesOnAnApexTheme(): void {
    $hooks = $this->read(
      dirname(__DIR__, 3) . '/src/Hook/ApexColorEditorHooks.php',
    );

    $this->assertNotEmpty(
      $hooks,
      'ApexColorEditorHooks.php is unreadable. Every assertion below would '
      . 'then pass by matching nothing.',
    );
    $this->assertStringContainsString(
      'apex_color_editor/live-editor',
      $hooks,
      'ApexColorEditorHooks no longer attaches the live-editor library. If '
      . 'the attachment moved, the theme gate below has to move with it.',
    );

    foreach (['pageAttachmentsAlter', 'pageBottom'] as $method) {
      $body = $this->methodBody($hooks, $method);
      $this->assertNotSame(
        '',
        $body,
        'ApexColorEditorHooks::' . $method . '() no longer exists. The '
        . 'stylesheet\'s layer position depends on this method refusing to '
        . 'run outside an APEX theme.',
      );
      $this->assertStringContainsString(
        'isApexTheme()',
        $body,
        'ApexColorEditorHooks::' . $method . '() no longer gates on '
        . 'isApexTheme(). live-editor.css can now reach an admin route, '
        . 'where Gin and Claro are un-layered and beat @layer '
        . 'apex.components at any specificity — the stylesheet would render '
        . 'as though it were not there. Either restore the gate, or re-make '
        . 'the layer decision recorded in the file\'s docblock.',
      );
    }
  }

  /**
   * Counts `!important` outside comments.
   *
   * @param string $css
   *   The stylesheet source.
   *
   * @return int
   *   The number of important declarations.
   */
  private function countImportant(string $css): int {
    return preg_match_all('/!\s*important/i', $this->stripComments($css));
  }

  /**
   * Removes every CSS comment.
   *
   * @param string $css
   *   The stylesheet source.
   *
   * @return string
   *   The source with comments replaced by a single space.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace('#/\\*.*?\\*/#s', ' ', $css);
  }

  /**
   * Returns the body of one method, from its signature to the next one.
   *
   * @param string $source
   *   The PHP source.
   * @param string $method
   *   The method name.
   *
   * @return string
   *   The method body, or an empty string when the method is absent.
   */
  private function methodBody(string $source, string $method): string {
    $start = strpos($source, ' function ' . $method . '(');
    if ($start === FALSE) {
      return '';
    }
    $next = strpos($source, ' function ', $start + 10);

    return $next === FALSE
      ? substr($source, $start)
      : substr($source, $start, $next - $start);
  }

  /**
   * Returns the stylesheet source.
   *
   * @return string
   *   The contents of css/live-editor.css.
   */
  private function stylesheet(): string {
    return $this->read(dirname(__DIR__, 3) . '/css/live-editor.css');
  }

  /**
   * Reads a file, failing the test when it is missing.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);

    return (string) file_get_contents($path);
  }

}
