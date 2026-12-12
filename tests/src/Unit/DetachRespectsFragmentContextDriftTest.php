<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A behavior's detach() tears down only what lives inside its context.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js:218) and
 * detaches FRAGMENTS with that default: Ajax (core/misc/ajax.js:1375, :1432),
 * BigPipe through htmx (big_pipe.commands.js:76 -> htmx-behaviors.js:23, on
 * every logged-in page that streams a placeholder) and dialog close
 * (dialog.js:38). So `trigger === 'unload'` does NOT mean "the page is
 * ending". A detach() that treats it so kills page-level state - listeners on
 * window or document, abort controllers, intervals, registries - whenever an
 * unrelated fragment is swapped.
 *
 * The canonical rule (docs/planning/plans/PLAN-B-DETACH-AND-BUG-CLASSES.md):
 *
 * - Rule A, no widened scope: detach() never reaches outside its context. No
 *   `document`/`document.body` fallback root, no `once.remove(..., document)`,
 *   and no string-selector `once.filter()`/`once.remove()` without a context
 *   (once() then defaults to the whole document).
 * - Rule B, page-level teardown needs a containment guard: the teardown runs
 *   only when the owning element is inside the detached context -
 *   `context === el || context.contains(el)`, or a non-empty
 *   `once.remove(..., context)` result, or a last-one-out check.
 * - The `context !== document` form is deliberately NOT a containment guard:
 *   five existing tests detach `document.body`, and that form would skip the
 *   teardown they expect.
 *
 * Reference implementations: js/apex-capabilities.js (once.remove result),
 * apex_toast/js/apex-toast.js (once.remove result) and
 * apex_animation/assets/js/scroll-opacity.js (context.contains, a89793c6).
 *
 * KNOWN_OFFENDERS is the debt Plan B burns down batch by batch, and it must
 * end empty. Each entry pins the file's violation count: a new violation in a
 * rostered file fails, a partial fix must lower the count, and an entry that
 * no longer offends fails, so the roster cannot outlive the fix that retired
 * it.
 *
 * The scan is static and heuristic: comments, string and regex interiors are
 * masked and detach bodies are found by brace matching. Every detach() is
 * scanned except one that names another trigger ('serialize', 'move') and
 * never 'unload' - a detach naming no trigger runs on 'unload' too. A
 * teardown token is guarded when an enclosing block's header, or an early
 * return among that block's OWN top-level statements (nested blocks that
 * already closed do not count), names the containment check AND points the
 * right way: a header must admit only a contained element or a non-empty
 * once.remove() result; an early return must leave for an outside element or
 * an empty result. A last-one-out check counts only a registry the body calls
 * .delete() on or a once()/once.filter() result; `errors.length === 0` says
 * nothing about who is left. The classifier tests below pin each accepted
 * guard and each violation shape, so a change to the heuristic that loosens
 * it goes red there rather than silently here.
 *
 * Known gaps, not detected:
 * - A context-less once.remove()/once.filter() whose second argument is a
 *   lowercase variable (`once.remove('x', selector)`): it may hold an element
 *   list, which is correct, so only string literals and CONSTANTS are
 *   flagged. Measured 2026-10-10: the two such calls in a detach() today
 *   (apex_social/js/apex-social-admin.js) both pass a list taken from
 *   `context.querySelectorAll()`.
 * - A guard made true by something else (`contains(x) || true`); measured
 *   2026-10-10, none in a detach() today. `contains(el) === false` and the
 *   Yoda `0 === removed.length` ARE read in the right direction.
 * - An early-return block whose return is itself conditional
 *   (`{ if (y) return; }`) is deliberately not an exit; statements before an
 *   unconditional return (`{ log(); return; }`) are.
 * - A document listener reached through `el.ownerDocument` (none in a
 *   detach() today), or an alias not bound by
 *   `const|let|var name = window|document[.body|.documentElement]`.
 * - `once.filter('x', document.querySelectorAll(...))` is NOT flagged on
 *   purpose: a read-only page-wide count is how a last-one-out check knows
 *   nothing is left.
 */
#[Group('apex')]
final class DetachRespectsFragmentContextDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Directory names never walked: vendored code and the other lane's module.
   *
   * @var list<string>
   */
  private const EXCLUDED_DIRS = ['node_modules', 'apex_widgets'];

  /**
   * Measured 2026-10-10: 45 detach() handlers in scope, all naming 'unload'.
   */
  private const MINIMUM_DETACHES = 40;

  /**
   * Files whose detach() breaks the rule today, keyed by suite-relative path.
   *
   * Each value is the file's exact violation count today, then the Plan B
   * offender number and the batch that fixes it. The count is pinned so a
   * NEW violation in a file already on the roster fails rather than hiding
   * behind the old ones, and so a partial fix has to lower it. Remove the
   * entry in the same commit as the fix; a stale entry fails.
   *
   * @var array<string, array{0: int, 1: string}>
   */
  private const KNOWN_OFFENDERS = [
    'modules/apex_menu/js/menu/apex-menu.js' => [4, '#3, B5b: drops the resize handler, resets the WeakMap.'],
  ];

  /**
   * Detach handlers that are the canonical rule, and must classify compliant.
   *
   * @var list<string>
   */
  private const REFERENCES = [
    'js/apex-capabilities.js',
    'modules/apex_toast/js/apex-toast.js',
    'modules/apex_animation/assets/js/scroll-opacity.js',
  ];

  /**
   * Page-level teardown, keyed by a label for the failure message.
   *
   * Matched against masked code, so a comment naming one never counts.
   *
   * @var array<string, string>
   */
  private const TEARDOWN_TOKENS = [
    '.abort()' => '/\.abort\s*\(\s*\)/',
    'window/document removeEventListener' => '/\b(?:window|document(?:\s*\.\s*(?:body|documentElement))?)\s*\.\s*removeEventListener\s*\(/',
    'unregisterComponent()' => '/\.unregisterComponent\s*\(/',
    '.clear()' => '/\.clear\s*\(\s*\)/',
    'clearInterval()' => '/\bclearInterval\s*\(/',
    'cancelAnimationFrame()' => '/\bcancelAnimationFrame\s*\(/',
    'new WeakMap()' => '/\bnew\s+WeakMap\s*\(\s*\)/',
    '.disconnect()' => '/\.disconnect\s*\(\s*\)/',
    'clearTimeout()' => '/\bclearTimeout\s*\(/',
  ];

  /**
   * Every detach() is compliant or on the roster, and the roster is current.
   */
  public function testEveryDetachRespectsItsContext(): void {
    $scan = $this->scanSuite();

    // An empty walk and a compliant suite look identical.
    self::assertGreaterThanOrEqual(
      self::MINIMUM_DETACHES,
      $scan['count'],
      'Only ' . $scan['count'] . ' detach() handlers in scope were '
      . 'found; 45 were measured on 2026-10-10. Fix the walk or the detach '
      . 'pattern before trusting a PASS.'
    );

    $new = array_diff_key($scan['offenders'], self::KNOWN_OFFENDERS);
    self::assertSame(
      [],
      $this->describe($new),
      "A detach() tears down page-level state on a fragment detach, or reaches\n"
      . "outside its context. Core detaches Ajax, BigPipe and dialog fragments\n"
      . "with trigger 'unload'. Guard the teardown with\n"
      . "`context === el || context.contains(el)`, a non-empty\n"
      . "`once.remove(..., context)` result, or a last-one-out check.\n"
      . "Do not add the file to KNOWN_OFFENDERS: that roster only shrinks.\n"
    );

    $drifted = [];
    foreach (self::KNOWN_OFFENDERS as $file => [$pinned]) {
      $now = count($scan['offenders'][$file] ?? []);
      if ($now > $pinned) {
        $drifted[] = $file . ': ' . $now . ' violations, ' . $pinned
          . " pinned. A NEW violation was added:\n  "
          . implode("\n  ", $scan['offenders'][$file]);
      }
      elseif ($now > 0 && $now < $pinned) {
        $drifted[] = $file . ': ' . $now . ' violations, ' . $pinned
          . ' pinned. Lower the pinned count to ' . $now . '.';
      }
    }
    self::assertSame(
      [],
      $drifted,
      "A rostered file's violation count moved. The roster only shrinks.\n"
    );

    $stale = [];
    foreach (array_keys(self::KNOWN_OFFENDERS) as $file) {
      if (!isset($scan['offenders'][$file])) {
        $stale[] = $file;
      }
    }
    self::assertSame(
      [],
      $stale,
      "KNOWN_OFFENDERS lists a file that no longer offends (fixed, renamed\n"
      . "or deleted). Remove the entry in the same commit as the fix.\n"
    );
  }

  /**
   * The reference implementations classify as compliant.
   *
   * If one of these flags, the classifier is wrong, not the reference.
   */
  public function testReferenceImplementationsAreCompliant(): void {
    $scan = $this->scanSuite();

    foreach (self::REFERENCES as $file) {
      self::assertArrayHasKey(
        $file,
        $scan['seen'],
        $file . ' has no detach() in scope; the reference moved.'
      );
      self::assertArrayNotHasKey(
        $file,
        $scan['offenders'],
        $file . ' is a reference implementation of the rule and must classify '
        . "compliant:\n" . implode("\n", $scan['offenders'][$file] ?? [])
      );
    }
  }

  /**
   * Each violation shape is caught when planted.
   */
  public function testPlantedViolationsAreCaught(): void {
    $planted = [
      'unguarded abort' => "if (trigger === 'unload') {\n"
        . "  once.remove('x', '.x', context);\n  controller.abort();\n}",
      'document listener' => "if (trigger !== 'unload') { return; }\n"
        . "document.removeEventListener('keydown', onKey);",
      'window listener' => "window.removeEventListener('resize', fn);",
      'unregister' => "Drupal.apexMenu.menuState.unregisterComponent('x');",
      'clear' => "inFlight.forEach((c) => c.abort());\ninFlight.clear();",
      'interval' => 'clearInterval(id);',
      'frame' => 'cancelAnimationFrame(frameId);',
      'weakmap' => 'handlers = new WeakMap();',
      'document inequality is not containment' => "if (trigger !== 'unload'"
        . " || context !== document) {\n  return;\n}\n"
        . "document.removeEventListener('keydown', onKey);",
      'unused once.remove result' => "once.remove('x', '.x', context);\n"
        . "window.removeEventListener('resize', fn);",
      'once.remove on document' => "once.remove('x', 'body', document);",
      'once.filter on document.body' => "once.filter('x', '.x', document.body);",
      'context-less once.filter' => "once.filter('x', '.menu button');",
      'context-less constant selector' => 'once.remove(\'x\', SELECTORS.ALL);',
      'document.body fallback root' => "const root = context.querySelector('.x')"
        . "\n  ? context\n  : document.body;\nonce.remove('x', '.x', root);",
      'document fallback root' => 'const root = context || document;',
      'document.body ternary branch' => "const root = isPage ? document.body"
        . " : context;\nonce.remove('x', '.x', root);",
      'early return inside a closed sibling callback' => "items.forEach((i)"
        . " => {\n  if (!context.contains(i)) {\n    return;\n  }\n  i.x();\n"
        . "});\ncontroller.abort();",
      'negated containment header' => "if (!context.contains(el)) {\n"
        . "  controller.abort();\n}",
      'negated containment group' => "if (!(context === el || context"
        . ".contains(el))) {\n  controller.abort();\n}",
      'inverted containment early return' => "if (context.contains(el)) {\n"
        . "  return;\n}\ncontroller.abort();",
      'empty once.remove result admits' => "const removed = once.remove('x',"
        . " '.x', context);\nif (removed.length === 0) {\n"
        . "  controller.abort();\n}",
      'negated once.remove result admits' => "const removed = once.remove('x',"
        . " '.x', context);\nif (!removed.length) {\n  controller.abort();\n}",
      'non-empty once.remove result exits' => "const removed = once.remove("
        . "'x', '.x', context);\nif (removed.length) {\n  return;\n}\n"
        . 'controller.abort();',
      'unrelated empty length' => "if (errors.length === 0) {\n"
        . "  window.removeEventListener('resize', fn);\n}",
      'observer disconnect' => 'observer.disconnect();',
      'timeout' => 'clearTimeout(timer);',
      'document.body listener' => "document.body.removeEventListener('click',"
        . ' fn);',
      'aliased document listener' => "const doc = document;\n"
        . "doc.removeEventListener('keydown', fn);",
      'negated chained once.remove length' => "if (!once.remove('x', '.x',"
        . " context).length) {\n  controller.abort();\n}",
      'empty chained once.remove length' => "if (once.remove('x', '.x',"
        . " context).length === 0) {\n  controller.abort();\n}",
      'Yoda empty once.remove result admits' => "const removed = once.remove("
        . "'x', '.x', context);\nif (0 === removed.length) {\n"
        . "  controller.abort();\n}",
      'containment compared to false' => "if (context.contains(el) === false)"
        . " {\n  controller.abort();\n}",
      'conditional return inside the exit block' => "if (!context.contains("
        . "el)) {\n  if (ready) return;\n}\ncontroller.abort();",
    ];

    foreach ($planted as $label => $body) {
      self::assertNotSame(
        [],
        $this->classify($this->wrap($body)),
        'The planted violation "' . $label . '" was not caught, so the scan '
        . 'cannot see that shape.'
      );
    }

    // A detach() that names no trigger runs on 'unload' too, so it is in
    // scope; one that names only another trigger is not.
    $handlers = 0;
    self::assertNotSame(
      [],
      $this->classify("Drupal.behaviors.fixture = {\n  detach(context) {\n"
        . "    controller.abort();\n  },\n};\n", $handlers),
      'A detach() that names no trigger was not scanned.'
    );
    self::assertSame(1, $handlers);
    self::assertSame(
      [],
      $this->classify("Drupal.behaviors.fixture = {\n"
        . "  detach(context, settings, trigger) {\n"
        . "    if (trigger === 'serialize') {\n      controller.abort();\n"
        . "    }\n  },\n};\n", $handlers),
      "A detach() that names only 'serialize' was scanned."
    );
    self::assertSame(0, $handlers);
  }

  /**
   * Each accepted guard shape classifies compliant.
   *
   * A classifier that flagged these would push every fix into one shape and
   * would fail the reference implementations.
   */
  public function testAcceptedGuardsClassifyCompliant(): void {
    $compliant = [
      'assigned once.remove length' => "const removed = once.remove('x', 'body',"
        . " context);\nif (removed.length > 0) {\n  controller.abort();\n}",
      'chained once.remove forEach' => "once.remove('x', '.x', context)"
        . ".forEach((el) => {\n  el.state.controller.abort();\n"
        . "  window.removeEventListener('scroll', el.handler);\n});",
      'assigned once.remove forEach' => "const bars = once.remove('x', '.x',"
        . " context);\nbars.forEach((bar) => {\n"
        . "  window.removeEventListener('scroll', bar.handler);\n});",
      'containment header' => "if (context === el || context.contains(el)) {\n"
        . "  window.removeEventListener('resize', fn);\n}",
      'containment early return' => "handlers.forEach((h) => {\n"
        . "  if (!h.elements.every((e) => context.contains(e))) {\n"
        . "    return;\n  }\n  window.removeEventListener('scroll', h.fn);\n});",
      'last one out' => "registry.delete(el);\nif (registry.size === 0) {\n"
        . "  window.removeEventListener('resize', fn);\n}",
      'last one out by once.filter' => "once.remove('x', '.x', context);\n"
        . "if (!once.filter('x', document.querySelectorAll('.x')).length) {\n"
        . "  window.removeEventListener('resize', fn);\n}",
      'negated containment early return' => "if (!context.contains(el)) {\n"
        . "  return;\n}\ncontroller.abort();",
      'empty once.remove result exits' => "const removed = once.remove('x',"
        . " '.x', context);\nif (removed.length === 0) {\n  return;\n}\n"
        . 'controller.abort();',
      'guarded observer and timeout' => "once.remove('x', '.x', context)"
        . ".forEach((el) => {\n  el.observer.disconnect();\n"
        . "  clearTimeout(el.timer);\n});",
      'containment beside another test' => "if (ready && context.contains(el)"
        . ") {\n  controller.abort();\n}",
      'non-empty chained once.remove length' => "if (once.remove('x', '.x',"
        . " context).length > 0) {\n  controller.abort();\n}",
      'Yoda empty once.remove result exits' => "const removed = once.remove("
        . "'x', '.x', context);\nif (0 === removed.length) {\n  return;\n}\n"
        . 'controller.abort();',
      'containment false exits' => "if (context.contains(el) === false) {\n"
        . "  return;\n}\ncontroller.abort();",
      'statements before the early return' => "if (!context.contains(el)) {\n"
        . "  log();\n  return;\n}\ncontroller.abort();",
      'for...of over once.remove result' => "const removed = once.remove('x',"
        . " '.x', context);\nfor (const el of removed) {\n"
        . "  el.controller.abort();\n}",
      'observer root property' => "io = new IntersectionObserver(cb, { root:"
        . " document });",
      'element-collection once.filter' => "const c = context.querySelectorAll"
        . "('.x');\nonce.remove('x', once.filter('x', c));",
      'element listener' => "el.removeEventListener('click', fn);",
      'comment mentioning document' => "// once.remove('x', 'body', document)"
        . "\n/* document.removeEventListener('x', y); */\n"
        . "once.remove('x', '.x', context);",
      'string mentioning abort' => "const msg = 'controller.abort() later';",
    ];

    foreach ($compliant as $label => $body) {
      self::assertSame(
        [],
        $this->classify($this->wrap($body)),
        'The accepted guard "' . $label . '" was flagged; the classifier is '
        . 'stricter than the rule.'
      );
    }
  }

  /**
   * Walk the suite and classify every detach() that handles 'unload'.
   *
   * @return array{count: int, seen: array<string, true>, offenders: array<string, list<string>>}
   *   The number of handlers, the files holding one, and the violations per
   *   file.
   */
  private function scanSuite(): array {
    $root = dirname(__DIR__, 3);
    $total = 0;
    $seen = [];
    $offenders = [];

    foreach ($this->jsFiles($root) as $path) {
      $relative = substr($path, strlen($root) + 1);
      $handlers = 0;
      $violations = $this->classify((string) file_get_contents($path), $handlers);
      $total += $handlers;
      if ($handlers > 0) {
        $seen[$relative] = TRUE;
      }
      if ($violations !== []) {
        $offenders[$relative] = $violations;
      }
    }

    ksort($offenders);

    return ['count' => $total, 'seen' => $seen, 'offenders' => $offenders];
  }

  /**
   * Classify every detach() in a JS source.
   *
   * @param string $source
   *   The JS source.
   * @param int $handlers
   *   Set to the number of detach() handlers in scope.
   *
   * @return list<string>
   *   One line per violation: "line N: rule: detail".
   */
  private function classify(string $source, int &$handlers = 0): array {
    $handlers = 0;
    [$code, $masked] = $this->mask($source);
    $violations = [];

    preg_match_all(
      '/\bdetach\s*(?::\s*(?:function\s*)?)?\(\s*([A-Za-z_$][\w$]*)[^)]*\)\s*(?:=>\s*)?\{/',
      $masked,
      $matches,
      PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );

    foreach ($matches as $match) {
      $open = $match[0][1] + strlen($match[0][0]) - 1;
      $close = $this->matchingBrace($masked, $open);
      $body = substr($code, $open, $close - $open + 1);
      // A detach that never names a trigger runs on 'unload' too; only one
      // that names another trigger and never 'unload' is out of scope.
      if (!preg_match('/([\'"`])unload\1/', $body)
        && preg_match('/([\'"`])(?:serialize|move)\1/', $body)) {
        continue;
      }
      $handlers++;
      $context = $match[1][0];

      foreach ($this->widenedScope($code, $masked, $open, $close, $context) as $offset => $detail) {
        $violations[] = 'line ' . $this->lineOf($source, $offset)
          . ': rule A (widened scope): ' . $detail;
      }
      foreach ($this->unguardedTeardown($masked, $open, $close, $context) as $offset => $detail) {
        $violations[] = 'line ' . $this->lineOf($source, $offset)
          . ': rule B (unguarded page-level teardown): ' . $detail;
      }
    }

    return $violations;
  }

  /**
   * Rule A: places where a detach body reaches outside its context.
   *
   * @param string $code
   *   Source with comments blanked.
   * @param string $masked
   *   Source with comments, strings and regex interiors blanked.
   * @param int $open
   *   Offset of the body's opening brace.
   * @param int $close
   *   Offset of the body's closing brace.
   * @param string $context
   *   The name of detach()'s first parameter.
   *
   * @return array<int, string>
   *   Detail per source offset.
   */
  private function widenedScope(string $code, string $masked, int $open, int $close, string $context): array {
    $found = [];
    $body = substr($masked, $open, $close - $open + 1);

    preg_match_all('/\bonce\s*\.\s*(remove|filter)\s*\(/', $body, $calls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($calls as $call) {
      $offset = $open + $call[0][1];
      $args = $this->callArgs($code, $masked, $offset + strlen($call[0][0]) - 1);
      $method = 'once.' . $call[1][0] . '()';
      if (count($args) >= 3 && preg_match('/^document(?:\s*\.\s*(?:body|documentElement))?$/', $args[2])) {
        $found[$offset] = $method . ' scoped to ' . $args[2] . ', not ' . $context;
      }
      elseif (count($args) === 2 && preg_match('/^[\'"`]|(?:^|\.)[A-Z][A-Z0-9_]*$/', $args[1])) {
        $found[$offset] = $method . ' with a selector and no context, so it '
          . 'searches the whole document';
      }
    }

    preg_match_all(
      '/(?:\?\?|\|\||[?:])\s*(document(?:\s*\.\s*(?:body|documentElement))?)\s*(?=[;,)\]}:]|$)/',
      $body,
      $fallbacks,
      PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );
    foreach ($fallbacks as $fallback) {
      // `{ root: document }` is a property value, not a fallback branch.
      if (str_starts_with($fallback[0][0], ':') && preg_match(
        '/[{,]\s*[A-Za-z_$][\w$]*\s*$/',
        substr($body, 0, $fallback[0][1])
      )) {
        continue;
      }
      $found[$open + $fallback[1][1]] = $fallback[1][0] . ' used as a fallback '
        . 'root instead of ' . $context;
    }

    ksort($found);

    return $found;
  }

  /**
   * Rule B: page-level teardown with no containment guard around it.
   *
   * @param string $masked
   *   Source with comments, strings and regex interiors blanked.
   * @param int $open
   *   Offset of the body's opening brace.
   * @param int $close
   *   Offset of the body's closing brace.
   * @param string $context
   *   The name of detach()'s first parameter.
   *
   * @return array<int, string>
   *   Detail per source offset.
   */
  private function unguardedTeardown(string $masked, int $open, int $close, string $context): array {
    $found = [];
    $body = substr($masked, $open, $close - $open + 1);
    $onceVars = $this->onceResultVariables($masked, $open, $close, $context);
    $lastOutVars = $this->lastOutVariables($body);

    $tokens = self::TEARDOWN_TOKENS;
    $aliases = $this->pageAliases($masked);
    if ($aliases !== []) {
      $tokens['aliased window/document removeEventListener'] = '/(?<![\w$.])(?:'
        . $this->alternation($aliases) . ')\s*\.\s*removeEventListener\s*\(/';
    }

    foreach ($tokens as $label => $pattern) {
      preg_match_all($pattern, $body, $hits, PREG_OFFSET_CAPTURE);
      foreach ($hits[0] as [, $local]) {
        $offset = $open + $local;
        if (!$this->isGuarded($masked, $open, $offset, $context, $onceVars, $lastOutVars)) {
          $found[$offset] = $label;
        }
      }
    }

    ksort($found);

    return $found;
  }

  /**
   * Whether a teardown offset sits under a containment guard.
   *
   * @param string $masked
   *   Masked source.
   * @param int $open
   *   Offset of the detach body's opening brace.
   * @param int $offset
   *   Offset of the teardown token.
   * @param string $context
   *   The context parameter name.
   * @param list<string> $onceVars
   *   Variables holding a once.remove(..., context) result.
   * @param list<string> $lastOutVars
   *   Collections a last-one-out check may count: registries the body calls
   *   .delete() on, and variables holding a once()/once.filter() result.
   *
   * @return bool
   *   TRUE when an enclosing block or an earlier early return guards it.
   */
  private function isGuarded(string $masked, int $open, int $offset, string $context, array $onceVars, array $lastOutVars): bool {
    foreach ($this->enclosingBlocks($masked, $open, $offset) as $block) {
      $header = $this->blockHeader($masked, $open, $block);
      if ($this->headerRemovesFromContext($header, $context)
        || $this->conditionGuards($header, $context, $onceVars, $lastOutVars, FALSE)) {
        return TRUE;
      }
      if ($this->earlyReturnGuards($this->topLevel($masked, $block, $offset), $context, $onceVars)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether a condition admits only an element inside the context.
   *
   * @param string $text
   *   A masked block header, or an early-return condition.
   * @param string $context
   *   The context parameter name.
   * @param list<string> $onceVars
   *   Variables holding a once.remove(..., context) result.
   * @param list<string> $lastOutVars
   *   Collections a last-one-out check may count.
   * @param bool $exits
   *   FALSE when the condition gates the teardown (it runs when the condition
   *   holds), TRUE when it gates an early return (the teardown runs when the
   *   condition fails), which inverts the direction a guard must point.
   *
   * @return bool
   *   TRUE when the condition is a containment guard in the right direction.
   */
  private function conditionGuards(string $text, string $context, array $onceVars, array $lastOutVars, bool $exits): bool {
    $ctx = preg_quote($context, '/');
    preg_match_all('/\b' . $ctx . '\s*\.\s*contains\s*\(/', $text, $hits, PREG_OFFSET_CAPTURE);
    foreach ($hits[0] as [, $at]) {
      $close = $this->matchingParen($text, (int) strpos($text, '(', $at));
      $flipped = (bool) preg_match('/\G\s*(?:===?\s*false|!==?\s*true)\b/', $text, $unused, 0, $close + 1);
      if (($this->isNegated($text, $at) xor $flipped) === $exits) {
        return TRUE;
      }
    }

    if ($onceVars !== []) {
      $vars = $this->alternation($onceVars);
      // Iterating the removed elements is containment by construction.
      if (!$exits && preg_match('/\b(?:' . $vars . ')\s*\.\s*forEach\b|\bfor\s*\(\s*(?:const|let|var)\s+[A-Za-z_$][\w$]*\s+of\s+(?:' . $vars . ')\s*\)/', $text)) {
        return TRUE;
      }
      preg_match_all('/\b(?:' . $vars . ')\s*\.\s*length\b/', $text, $hits, PREG_OFFSET_CAPTURE);
      foreach ($hits[0] as [$match, $at]) {
        // A non-empty result admits the teardown; an empty one must exit.
        if ($this->testsEmpty($text, $at, $at + strlen($match)) === $exits) {
          return TRUE;
        }
      }
    }

    if ($exits) {
      return FALSE;
    }

    // Last one out: the shared resource goes when nothing is left to use it.
    $counted = [];
    if ($lastOutVars !== []) {
      preg_match_all('/(?<![\w$.])(?:' . $this->alternation($lastOutVars) . ')\s*\.\s*(?:size|length)\b/', $text, $hits, PREG_OFFSET_CAPTURE);
      foreach ($hits[0] as [$match, $at]) {
        $counted[] = [$at, $at + strlen($match)];
      }
    }
    preg_match_all('/\bonce\s*(?:\.\s*filter\s*)?\(/', $text, $calls, PREG_OFFSET_CAPTURE);
    foreach ($calls[0] as [$match, $at]) {
      $close = $this->matchingParen($text, $at + strlen($match) - 1);
      if (preg_match('/\G\s*\.\s*length\b/', $text, $tail, 0, $close + 1)) {
        $counted[] = [$at, $close + 1 + strlen($tail[0])];
      }
    }
    foreach ($counted as [$from, $to]) {
      if ($this->testsEmpty($text, $from, $to)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether an early return before a teardown exits for outside elements.
   *
   * @param string $text
   *   The block's own top-level statements before the teardown.
   * @param string $context
   *   The context parameter name.
   * @param list<string> $onceVars
   *   Variables holding a once.remove(..., context) result.
   *
   * @return bool
   *   TRUE when an `if (...) return` there leaves when the element is outside
   *   the context or nothing was removed from it.
   */
  private function earlyReturnGuards(string $text, string $context, array $onceVars): bool {
    preg_match_all('/\bif\s*\(/', $text, $ifs, PREG_OFFSET_CAPTURE);
    foreach ($ifs[0] as [$match, $at]) {
      $paren = $at + strlen($match) - 1;
      $close = $this->matchingParen($text, $paren);
      if (!preg_match('/\G\s*(?:\{(?:[^{}]*;)?\s*)?return\b/', $text, $unused, 0, $close + 1)) {
        continue;
      }
      $condition = substr($text, $paren, $close - $paren + 1);
      if ($this->conditionGuards($condition, $context, $onceVars, [], TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether the operand at an offset is logically negated.
   *
   * Walks back through the enclosing groups and counts each `!` that applies
   * to the operand or to a group holding it; an `&&` or `||` operand beside
   * it is skipped to its group's opening parenthesis.
   *
   * @param string $text
   *   Masked text.
   * @param int $at
   *   Offset of the operand.
   *
   * @return bool
   *   TRUE when an odd number of `!` apply.
   */
  private function isNegated(string $text, int $at): bool {
    $negations = 0;
    $depth = 0;
    $skipping = FALSE;
    for ($i = $at - 1; $i >= 0; $i--) {
      $char = $text[$i];
      if ($char === ')' || $char === ']') {
        $depth++;
      }
      elseif ($char === '(' || $char === '[') {
        if ($depth > 0) {
          $depth--;
        }
        else {
          $skipping = FALSE;
        }
      }
      elseif ($depth === 0 && !$skipping) {
        if ($char === '!' && ($text[$i + 1] ?? '') !== '=') {
          $negations++;
        }
        elseif ($char === '&' || $char === '|' || $char === ':' || $char === ','
          || ($char === '?' && ($text[$i + 1] ?? '') !== '.')) {
          $skipping = TRUE;
        }
      }
    }

    return $negations % 2 === 1;
  }

  /**
   * Whether a count expression is tested for being empty.
   *
   * @param string $text
   *   Masked text.
   * @param int $from
   *   Offset where the count expression starts.
   * @param int $to
   *   Offset just past the expression's `.length` or `.size`.
   *
   * @return bool
   *   TRUE for `!x.length`, `x.length === 0`, `x.length == 0`,
   *   `x.length < 1` and the Yoda forms `0 === x.length`, `1 > x.length`;
   *   FALSE for a bare or non-zero test.
   */
  private function testsEmpty(string $text, int $from, int $to): bool {
    $before = substr($text, 0, $from);
    if (preg_match('/(?<![\w.])(?:0\s*===?|1\s*>)\s*$/', $before)) {
      return TRUE;
    }
    if (preg_match('/(?:[=!]==?|[<>]=?)\s*$/', $before)) {
      return FALSE;
    }
    if (preg_match('/\G\s*(?:===?\s*0|<\s*1)(?![\w.])/', $text, $unused, 0, $to)) {
      return TRUE;
    }
    if (preg_match('/\G\s*(?:!==?|>=?|<|===?)/', $text, $unused, 0, $to)) {
      return FALSE;
    }

    return $this->isNegated($text, $from);
  }

  /**
   * A regex alternation of literal names.
   *
   * @param list<string> $names
   *   The names.
   *
   * @return string
   *   The quoted names joined with `|`.
   */
  private function alternation(array $names): string {
    return implode('|', array_map(
      static fn (string $name): string => preg_quote($name, '/'),
      $names
    ));
  }

  /**
   * A block's own top-level statements between its brace and an offset.
   *
   * Nested blocks that already closed are blanked, so a `return` inside an
   * earlier sibling callback cannot pass for this block's early return; a
   * nested block holding nothing but `return` is kept, because that is the
   * early return itself. Text inside a nested block still open at the offset
   * belongs to that block and is blanked too.
   *
   * @param string $masked
   *   Masked source.
   * @param int $block
   *   Offset of the block's opening brace.
   * @param int $offset
   *   The offset the scan stops at.
   *
   * @return string
   *   The block's top-level text, offsets relative to $block + 1.
   */
  private function topLevel(string $masked, int $block, int $offset): string {
    $text = substr($masked, $block + 1, $offset - $block - 1);
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
      if ($text[$i] !== '{') {
        continue;
      }
      $depth = 0;
      $close = -1;
      for ($j = $i; $j < $length; $j++) {
        if ($text[$j] === '{') {
          $depth++;
        }
        elseif ($text[$j] === '}' && --$depth === 0) {
          $close = $j;
          break;
        }
      }
      if ($close < 0) {
        $this->blank($text, $i, $length);
        break;
      }
      if (!preg_match('/^(?:[^{}]*;)?\s*return\b[^{};]*;?\s*$/', substr($text, $i + 1, $close - $i - 1))) {
        $this->blank($text, $i, $close + 1);
      }
      $i = $close;
    }

    return $text;
  }

  /**
   * The offset of the parenthesis closing the one at $paren.
   *
   * @param string $text
   *   Masked text.
   * @param int $paren
   *   Offset of an opening parenthesis.
   *
   * @return int
   *   Offset of its closing parenthesis, or the last offset when unbalanced.
   */
  private function matchingParen(string $text, int $paren): int {
    $depth = 0;
    $length = strlen($text);
    for ($i = $paren; $i < $length; $i++) {
      if ($text[$i] === '(') {
        $depth++;
      }
      elseif ($text[$i] === ')' && --$depth === 0) {
        return $i;
      }
    }

    return $length - 1;
  }

  /**
   * Whether a block header chains off once.remove(..., context).
   *
   * @param string $header
   *   The masked statement head before a block's opening brace.
   * @param string $context
   *   The context parameter name.
   *
   * @return bool
   *   TRUE when the header iterates a once.remove() scoped to the context,
   *   or tests its .length for being non-empty.
   */
  private function headerRemovesFromContext(string $header, string $context): bool {
    preg_match_all('/\bonce\s*\.\s*remove\s*\(/', $header, $calls, PREG_OFFSET_CAPTURE);
    foreach ($calls[0] as [$text, $offset]) {
      $paren = $offset + strlen($text) - 1;
      $args = $this->callArgs($header, $header, $paren);
      if (count($args) < 3 || $args[2] !== $context) {
        continue;
      }
      // A chained .length guards only when it admits a non-empty result.
      $close = $this->matchingParen($header, $paren);
      if (preg_match('/\G\s*\.\s*length\b/', $header, $tail, 0, $close + 1)) {
        if (!$this->testsEmpty($header, $offset, $close + 1 + strlen($tail[0]))) {
          return TRUE;
        }
        continue;
      }
      return TRUE;
    }

    return FALSE;
  }

  /**
   * Variables assigned a once.remove(..., context) result in a body.
   *
   * @param string $masked
   *   Masked source.
   * @param int $open
   *   Offset of the body's opening brace.
   * @param int $close
   *   Offset of the body's closing brace.
   * @param string $context
   *   The context parameter name.
   *
   * @return list<string>
   *   The variable names.
   */
  private function onceResultVariables(string $masked, int $open, int $close, string $context): array {
    $body = substr($masked, $open, $close - $open + 1);
    preg_match_all(
      '/\b(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*once\s*\.\s*remove\s*\(/',
      $body,
      $assignments,
      PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );

    $vars = [];
    foreach ($assignments as $assignment) {
      $paren = $open + $assignment[0][1] + strlen($assignment[0][0]) - 1;
      $args = $this->callArgs($masked, $masked, $paren);
      if (count($args) >= 3 && $args[2] === $context) {
        $vars[] = $assignment[1][0];
      }
    }

    return $vars;
  }

  /**
   * Collections a last-one-out check may count in a detach body.
   *
   * A registry the body removes an element from (`registry.delete(el)`), or a
   * variable holding a once()/once.filter() result. Any other `.length` or
   * `.size` - `errors.length === 0` - says nothing about who is left.
   *
   * @param string $body
   *   The masked detach body.
   *
   * @return list<string>
   *   The collection expressions, as written.
   */
  private function lastOutVariables(string $body): array {
    preg_match_all('/([A-Za-z_$][\w$]*(?:\s*\.\s*[A-Za-z_$][\w$]*)*)\s*\.\s*delete\s*\(/', $body, $deleted);
    preg_match_all('/\b(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*once\s*(?:\.\s*filter\s*)?\(/', $body, $assigned);

    return array_values(array_unique(array_map(
      static fn (string $name): string => (string) preg_replace('/\s+/', '', $name),
      array_merge($deleted[1], $assigned[1])
    )));
  }

  /**
   * Variables a file binds to window, document or document.body.
   *
   * @param string $masked
   *   The masked file source.
   *
   * @return list<string>
   *   The alias names.
   */
  private function pageAliases(string $masked): array {
    preg_match_all(
      '/\b(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*(?:window|document)(?:\s*\.\s*(?:body|documentElement))?\s*[;,\n]/',
      $masked,
      $aliases
    );

    return array_values(array_unique($aliases[1]));
  }

  /**
   * Opening-brace offsets of every block enclosing an offset, innermost first.
   *
   * @param string $masked
   *   Masked source.
   * @param int $open
   *   Offset of the detach body's opening brace.
   * @param int $offset
   *   The offset inside the body.
   *
   * @return list<int>
   *   Opening-brace offsets, the body's own last.
   */
  private function enclosingBlocks(string $masked, int $open, int $offset): array {
    $stack = [];
    for ($i = $open; $i < $offset; $i++) {
      if ($masked[$i] === '{') {
        $stack[] = $i;
      }
      elseif ($masked[$i] === '}') {
        array_pop($stack);
      }
    }

    return array_reverse($stack);
  }

  /**
   * The statement head before a block's opening brace.
   *
   * Walks back across balanced parentheses and the call a callback is passed
   * to, so `once.remove(...).forEach((el) => {` yields the whole chain.
   *
   * @param string $masked
   *   Masked source.
   * @param int $limit
   *   Offset not to walk past (the detach body's opening brace).
   * @param int $brace
   *   Offset of the block's opening brace.
   *
   * @return string
   *   The masked header text.
   */
  private function blockHeader(string $masked, int $limit, int $brace): string {
    if ($brace === $limit) {
      return '';
    }
    $depth = 0;
    $i = $brace - 1;
    for (; $i > $limit; $i--) {
      $char = $masked[$i];
      if ($char === ')' || $char === ']') {
        $depth++;
      }
      elseif ($char === '(' || $char === '[') {
        $depth--;
      }
      elseif (($char === ';' || $char === '{' || $char === '}') && $depth <= 0) {
        break;
      }
    }

    return substr($masked, $i + 1, $brace - $i - 1);
  }

  /**
   * The top-level arguments of a call, read from the comment-free source.
   *
   * @param string $code
   *   Source the argument text is taken from.
   * @param string $masked
   *   Masked source used for structure.
   * @param int $paren
   *   Offset of the call's opening parenthesis.
   *
   * @return list<string>
   *   Trimmed argument texts; a trailing empty argument is dropped.
   */
  private function callArgs(string $code, string $masked, int $paren): array {
    $args = [];
    $depth = 0;
    $start = $paren + 1;
    $length = strlen($masked);
    for ($i = $paren + 1; $i < $length; $i++) {
      $char = $masked[$i];
      if ($char === '(' || $char === '[' || $char === '{') {
        $depth++;
      }
      elseif (($char === ')' || $char === ']' || $char === '}') && $depth > 0) {
        $depth--;
      }
      elseif ($char === ')' || ($char === ',' && $depth === 0)) {
        $args[] = trim(substr($code, $start, $i - $start));
        $start = $i + 1;
        if ($char === ')') {
          break;
        }
      }
    }
    if ($args !== [] && end($args) === '') {
      array_pop($args);
    }

    return $args;
  }

  /**
   * The offset of the brace closing the one at $open.
   *
   * @param string $masked
   *   Masked source.
   * @param int $open
   *   Offset of an opening brace.
   *
   * @return int
   *   Offset of its closing brace, or the last offset when unbalanced.
   */
  private function matchingBrace(string $masked, int $open): int {
    $depth = 0;
    $length = strlen($masked);
    for ($i = $open; $i < $length; $i++) {
      if ($masked[$i] === '{') {
        $depth++;
      }
      elseif ($masked[$i] === '}' && --$depth === 0) {
        return $i;
      }
    }

    return $length - 1;
  }

  /**
   * Blank comments, and separately string and regex interiors.
   *
   * Offsets and newlines are preserved, so an offset in either output is an
   * offset in the source.
   *
   * @param string $source
   *   The JS source.
   *
   * @return array{0: string, 1: string}
   *   The source with comments blanked, and with comments, string, template
   *   and regex-literal interiors blanked.
   */
  private function mask(string $source): array {
    $code = $source;
    $masked = $source;
    $length = strlen($source);
    $i = 0;

    while ($i < $length) {
      $char = $source[$i];
      $next = $source[$i + 1] ?? '';

      if ($char === '/' && $next === '/') {
        $end = strpos($source, "\n", $i);
        $end = $end === FALSE ? $length : $end;
        $this->blank($code, $i, $end);
        $this->blank($masked, $i, $end);
        $i = $end;
        continue;
      }
      if ($char === '/' && $next === '*') {
        $end = strpos($source, '*/', $i + 2);
        $end = $end === FALSE ? $length : $end + 2;
        $this->blank($code, $i, $end);
        $this->blank($masked, $i, $end);
        $i = $end;
        continue;
      }
      if ($char === '"' || $char === "'" || $char === '`') {
        $j = $i + 1;
        while ($j < $length && $source[$j] !== $char) {
          $j += $source[$j] === '\\' ? 2 : 1;
        }
        $this->blank($masked, $i + 1, min($j, $length));
        $i = $j + 1;
        continue;
      }
      if ($char === '/' && $this->startsRegex($masked, $i)) {
        $j = $i + 1;
        $inClass = FALSE;
        while ($j < $length && $source[$j] !== "\n") {
          $current = $source[$j];
          if ($current === '\\') {
            $j += 2;
            continue;
          }
          if ($current === '[') {
            $inClass = TRUE;
          }
          elseif ($current === ']') {
            $inClass = FALSE;
          }
          elseif ($current === '/' && !$inClass) {
            break;
          }
          $j++;
        }
        $this->blank($masked, $i + 1, min($j, $length));
        $i = $j + 1;
        continue;
      }
      $i++;
    }

    return [$code, $masked];
  }

  /**
   * Whether a slash at an offset opens a regex literal rather than dividing.
   *
   * @param string $masked
   *   The partly masked source (everything before $offset is final).
   * @param int $offset
   *   Offset of the slash.
   *
   * @return bool
   *   TRUE when the previous significant token cannot end an expression.
   */
  private function startsRegex(string $masked, int $offset): bool {
    $before = rtrim(substr($masked, 0, $offset));
    if ($before === '') {
      return TRUE;
    }
    if (preg_match('/(?:^|[^\w$])(return|typeof|case|in|of|delete|void|throw|new)$/', $before)) {
      return TRUE;
    }

    return str_contains('(,=:[!&|?{};+-*%<>~^', substr($before, -1));
  }

  /**
   * Replace a range with spaces, keeping newlines.
   *
   * @param string $text
   *   The text to modify.
   * @param int $from
   *   Start offset, inclusive.
   * @param int $to
   *   End offset, exclusive.
   */
  private function blank(string &$text, int $from, int $to): void {
    for ($k = $from; $k < $to; $k++) {
      if ($text[$k] !== "\n") {
        $text[$k] = ' ';
      }
    }
  }

  /**
   * The 1-based line of an offset.
   *
   * @param string $source
   *   The source.
   * @param int $offset
   *   The offset.
   *
   * @return int
   *   The line number.
   */
  private function lineOf(string $source, int $offset): int {
    return substr_count($source, "\n", 0, $offset) + 1;
  }

  /**
   * Wrap a fixture body in a behavior detach().
   *
   * @param string $body
   *   Statements to place inside detach().
   *
   * @return string
   *   A JS source with one detach() handling 'unload'.
   */
  private function wrap(string $body): string {
    return "Drupal.behaviors.fixture = {\n"
      . "  detach(context, settings, trigger) {\n"
      . "    if (trigger !== 'unload') {\n      return;\n    }\n"
      . $body . "\n  },\n};\n";
  }

  /**
   * Flatten an offender map into readable lines.
   *
   * @param array<string, list<string>> $offenders
   *   Violations per file.
   *
   * @return list<string>
   *   One "file line N: ..." line per violation.
   */
  private function describe(array $offenders): array {
    $lines = [];
    foreach ($offenders as $file => $violations) {
      foreach ($violations as $violation) {
        $lines[] = $file . ' ' . $violation;
      }
    }

    return $lines;
  }

  /**
   * Every JS file under the suite, minus excluded and minified files.
   *
   * @param string $root
   *   The suite root.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function jsFiles(string $root): array {
    $files = [];
    $iterator = self::sourceTreeWalker($root, static fn (\SplFileInfo $file): bool => !($file->isDir()
          && in_array($file->getFilename(), self::EXCLUDED_DIRS, TRUE)));
    foreach ($iterator as $file) {
      $name = $file->getFilename();
      if (str_ends_with($name, '.js') && !str_ends_with($name, '.min.js')) {
        $files[] = $file->getPathname();
      }
    }
    sort($files);

    return $files;
  }

}
