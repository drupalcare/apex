<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A trigger the theme rendered is bound whatever `useDefaultTrigger` says.
 *
 * `attach()` once skipped `initializeDefaultTrigger()` when the flag was
 * FALSE, and that method is the only place a click handler is bound to the
 * default trigger. apex_theme renders the trigger regardless
 * (`partials/_header.html.twig:48`, on `{% if page.overlay_search %}`), so the
 * result was a button that did nothing, with a clean console.
 *
 * The setting only means "create a button if none exists": binding is
 * unconditional and only creation is gated, so the order of two statements
 * inside one method is the contract. The test asserts that order, including
 * two evasions a presence-only check misses: an early `return` gated on the
 * flag above the existing-button branch, and the same gate through a local
 * alias.
 *
 * It asserts structure, so it cannot prove a click works; the end-to-end guard
 * is `OverlaySearchTriggerSinkTest` in the FunctionalJavascript tier.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
final class DefaultTriggerBindingDriftTest extends TestCase {

  /**
   * The behavior script under test.
   */
  private const JS = __DIR__ . '/../../../js/overlay-search.js';

  /**
   * Any read of the setting, however it is spelled.
   *
   * Matches the property name alone, not the full
   * `Drupal.apex.overlaySearch.settings.useDefaultTrigger` path, which a local
   * alias of the settings object would defeat.
   */
  private const READS_FLAG = '/\buseDefaultTrigger\b/';

  /**
   * The attach() hook reads the flag nowhere before calling the initializer.
   *
   * A gate anywhere between the top of `attach()` and the call could leave a
   * theme-rendered trigger unbound.
   */
  public function testAttachDoesNotReadTheFlagBeforeCallingTheInitializer(): void {
    $attach = self::methodBody(self::source(), 'attach(context, settings) {');

    self::assertNotNull($attach, 'attach() was not found — re-aim this test.');
    $attach = (string) $attach;

    $call = strpos($attach, 'this.initializeDefaultTrigger(');
    self::assertNotFalse(
      $call,
      'attach() no longer calls initializeDefaultTrigger() at all, so a '
      . 'theme-rendered trigger would never be bound.',
    );

    $before = substr($attach, 0, $call);
    self::assertDoesNotMatchRegularExpression(
      self::READS_FLAG,
      $before,
      "attach() reads `useDefaultTrigger` before it calls\n"
      . "initializeDefaultTrigger(), so the BINDING is gated again.\n\n"
      . 'apex_theme renders the trigger whenever the region has content and '
      . 'never consults this setting, so gating the binding on it leaves a '
      . "button that does nothing — silently, with a clean console.\n\n"
      . 'The setting may gate CREATION only, inside the initializer, and only '
      . 'AFTER the already-rendered-button branch has returned.',
    );
  }

  /**
   * The existing-button branch runs BEFORE the flag is ever consulted.
   *
   * A `return` gated on the flag above the branch that binds an
   * already-rendered button reproduces the defect inside the guarded method.
   * Presence of both tokens says nothing; their order is the contract.
   */
  public function testTheExistingButtonBranchPrecedesTheFlagCheck(): void {
    $body = self::methodBody(self::source(), 'initializeDefaultTrigger(context) {');

    self::assertNotNull(
      $body,
      'initializeDefaultTrigger() was not found — re-aim this test.',
    );
    $body = (string) $body;

    $existing = strpos($body, "wrapper.querySelector('button')");
    self::assertNotFalse(
      $existing,
      'The "a button is already rendered" branch is gone. That branch is what '
      . 'makes an unconditional call safe: without it the method would create a '
      . 'duplicate button every time it runs.',
    );

    self::assertMatchesRegularExpression(
      self::READS_FLAG,
      $body,
      'initializeDefaultTrigger() no longer consults `useDefaultTrigger` at '
      . 'all, so a site that supplies its own trigger via `customTriggers` gets '
      . 'a second, unwanted button appended next to it. The flag moved INSIDE '
      . 'this method; it was not deleted.',
    );

    preg_match(self::READS_FLAG, $body, $m, PREG_OFFSET_CAPTURE);
    $flag = (int) $m[0][1];

    self::assertLessThan(
      $flag,
      $existing,
      sprintf(
        "`useDefaultTrigger` is read at offset %d, BEFORE the "
        . "already-rendered-button branch at offset %d.\n\n"
        . "That is the dead button reproduced inside this very method: a "
        . "theme-rendered trigger is skipped before anything can bind to it. "
        . "The branch must come first and return; the flag may only gate what "
        . "follows it.",
        $flag,
        $existing,
      ),
    );
  }

  /**
   * The assertions catch all three known evasions when fed them directly.
   *
   * The positive control: three evasions a presence-only check would pass.
   */
  public function testTheAssertionsCatchEveryKnownEvasion(): void {
    // Evasion 1: the gate wrapped round the call.
    $gatedCall = "  if (Drupal.apex.overlaySearch.settings.useDefaultTrigger) {\n"
      . "    this.initializeDefaultTrigger(context);\n  }\n";
    $upTo = substr($gatedCall, 0, strpos($gatedCall, 'this.initializeDefaultTrigger('));
    self::assertMatchesRegularExpression(
      self::READS_FLAG,
      $upTo,
      'Evasion 1 missed: a flag read before the call was not seen.',
    );

    // Evasion 2: the same gate through a local alias.
    $aliased = "  const s = Drupal.apex.overlaySearch.settings;\n"
      . "  if (s.useDefaultTrigger) {\n    this.initializeDefaultTrigger(context);\n  }\n";
    $upTo = substr($aliased, 0, strpos($aliased, 'this.initializeDefaultTrigger('));
    self::assertMatchesRegularExpression(
      self::READS_FLAG,
      $upTo,
      'Evasion 2 missed: aliasing the settings object still hides the read, '
      . 'which is the hole the property-name pattern exists to close.',
    );

    // Evasion 3: an early return above the existing-button branch.
    $earlyReturn = "    if (!Drupal.apex.overlaySearch.settings.useDefaultTrigger) {\n"
      . "      return;\n    }\n    const existing = wrapper.querySelector('button');\n";
    preg_match(self::READS_FLAG, $earlyReturn, $m, PREG_OFFSET_CAPTURE);
    self::assertLessThan(
      strpos($earlyReturn, "wrapper.querySelector('button')"),
      (int) $m[0][1],
      'Evasion 3 missed: a flag read placed above the existing-button branch '
      . 'is the dead button, and the ordering check must see it.',
    );
  }

  /**
   * The script, read once and proved non-trivial.
   *
   * @return string
   *   The file contents.
   */
  private static function source(): string {
    self::assertFileExists(self::JS, 'The overlay behavior script has moved.');
    $js = (string) file_get_contents(self::JS);

    self::assertGreaterThan(
      10000,
      strlen($js),
      'The behavior script read as under 10,000 bytes, so this test is '
      . 'grading a file it did not really load.',
    );

    return self::stripComments($js);
  }

  /**
   * The script with every comment removed.
   *
   * Without this the ordering checks are satisfied by prose: a comment naming
   * `useDefaultTrigger` would match the pattern.
   *
   * The stripper is deliberately simple: it removes `/* … *\/` and `// …`
   * without parsing strings, so a `//` inside a string literal would be
   * truncated. `testTheStripperWorks()` pins both halves.
   *
   * @param string $js
   *   The script source.
   *
   * @return string
   *   The source with comments blanked.
   */
  private static function stripComments(string $js): string {
    $js = preg_replace('#/\*.*?\*/#s', ' ', $js) ?? $js;

    return preg_replace('#//[^\n]*#', ' ', $js) ?? $js;
  }

  /**
   * The stripper removes a comment mention and keeps a real read.
   *
   * Both halves: a stripper returning an empty string would pass every
   * ordering assertion, and one stripping nothing would match prose.
   */
  public function testTheStripperWorks(): void {
    $stripped = self::stripComments(
      "// a comment naming useDefaultTrigger\n"
      . "/* and a block one naming useDefaultTrigger */\n"
      . "if (settings.useDefaultTrigger) { real(); }\n",
    );

    self::assertSame(
      1,
      preg_match_all(self::READS_FLAG, $stripped),
      'The stripper must leave exactly the one REAL read and remove both '
      . 'comment mentions. Got: ' . trim($stripped),
    );
    self::assertStringContainsString(
      'real();',
      $stripped,
      'The stripper removed actual code, so every assertion using it is '
      . 'grading a file that is not there.',
    );
  }

  /**
   * A method body, from its signature to the matching closing brace.
   *
   * Anchors on a literal signature, so a reformat returns NULL and every
   * caller fails loudly with "re-aim this test"; a renamed method must not
   * read as compliant.
   *
   * @param string $js
   *   The script source.
   * @param string $signature
   *   The literal signature text, e.g. `attach(context, settings) {`.
   *
   * @return string|null
   *   The body including its braces, or NULL when the signature is absent.
   */
  private static function methodBody(string $js, string $signature): ?string {
    $start = strpos($js, $signature);
    if ($start === FALSE) {
      return NULL;
    }

    $open = strpos($js, '{', $start);
    if ($open === FALSE) {
      return NULL;
    }

    $depth = 0;
    $len = strlen($js);
    for ($i = $open; $i < $len; $i++) {
      if ($js[$i] === '{') {
        $depth++;
      }
      elseif ($js[$i] === '}') {
        $depth--;
        if ($depth === 0) {
          return substr($js, $open, $i - $open + 1);
        }
      }
    }

    return NULL;
  }

}
