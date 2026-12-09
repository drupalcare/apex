<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every State API key the suite writes belongs to the extension writing it.
 *
 * `StateInterface::set()` accepts any string, so a hand-written key that core
 * owns (or has renamed) is written silently and never read. Core's
 * `AssetQueryStringInterface::reset()` is the pinned example
 * (`ApexCssFileManagerRegistrationTest`).
 *
 * A key this suite may write starts with the machine name of the extension
 * that owns the writing file, then a dot (core's convention, e.g.
 * `system.cron_last`). Any other prefix belongs to an owner with a service.
 *
 * Two ways the scan could go blind, and the guard for each:
 *
 * - A receiver it does not recognize (calls are found on `->state->` and
 *   `\Drupal::state()->`): ::testEveryStateConsumerIsGraded() fails for any
 *   shipped file naming the State or key-value API that yielded no graded
 *   call. Key-value collections are covered this way: the first file that
 *   ships one fails until a grader is written.
 * - A key it cannot read: a key built from a variable is reported, not
 *   skipped. Keep the owning prefix in a literal or class constant
 *   (`ChangeSnapshot::STATE_PREFIX`).
 *
 * ::testTheGraderReportsACoreKeyAndAcceptsAnOwnedOne() proves both
 * directions.
 */
#[Group('apex')]
final class StateKeyOwnershipDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded: everything this lane ships.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * File extensions that can hold PHP.
   *
   * @var list<string>
   */
  private const PHP_EXTENSIONS = ['php', 'module', 'install', 'theme', 'inc'];

  /**
   * State API methods whose first argument is a key or a list of keys.
   *
   * @var list<string>
   */
  private const KEY_METHODS = [
    'get',
    'set',
    'delete',
    'getMultiple',
    'setMultiple',
    'deleteMultiple',
  ];

  /**
   * Patterns that mean a file touches State or key-value storage.
   *
   * The lookbehind matters: `FormStateInterface` contains `StateInterface`,
   * and without it every form in the suite would count as a State consumer.
   *
   * @var list<string>
   */
  private const CONSUMER_MARKERS = [
    '/(?<![A-Za-z_])StateInterface\b/',
    '/\\\\Drupal::state\(/',
    '/(?<![A-Za-z_])KeyValue(?:Factory|Store)Interface\b/',
    '/\\\\Drupal::keyValue\(/',
  ];

  /**
   * Every graded key starts with its owning extension's machine name.
   */
  public function testEveryStateKeyIsPrefixedByItsOwner(): void {
    $violations = [];
    $graded = 0;

    foreach ($this->stateConsumers() as $path) {
      $owner = $this->owningExtension($path);
      $source = (string) file_get_contents($path);
      foreach ($this->gradeSource($source, $owner) as $finding) {
        $graded++;
        if ($finding['problem'] !== NULL) {
          $violations[] = $this->relative($path) . ':' . $finding['line']
            . '  ' . $finding['problem'];
        }
      }
    }

    // Floor: zero would mean the call pattern stopped matching.
    self::assertGreaterThanOrEqual(
      1,
      $graded,
      'No State API call was graded anywhere in the three trees, against at '
      . 'least one (apex_ai_bridge ChangeSnapshot) when this test was written. '
      . 'The call pattern is broken, not the suite clean.'
    );

    self::assertSame(
      [],
      $violations,
      sprintf(
        "%d State API key(s) are not owned by the extension writing them.\n\n"
        . "Rule 26a: a key under another prefix is core's or another "
        . "module's. Writing it by hand keeps working until the owner renames "
        . "it, then silently writes a dead key. Call the owner's service "
        . "instead (for asset URLs, AssetQueryStringInterface::reset()), or "
        . "prefix the key with this extension's machine name and a dot.\n\n"
        . "  %s",
        count($violations),
        implode("\n  ", $violations)
      )
    );
  }

  /**
   * Every file that touches State or key-value storage had a call graded.
   */
  public function testEveryStateConsumerIsGraded(): void {
    $ungraded = [];
    foreach ($this->stateConsumers() as $path) {
      $findings = $this->gradeSource(
        (string) file_get_contents($path),
        $this->owningExtension($path)
      );
      if ($findings === []) {
        $ungraded[] = $this->relative($path);
      }
    }

    self::assertSame(
      [],
      $ungraded,
      "These files use State or key-value storage, but this test found no "
      . "call in them to grade, so their keys are unchecked. Either the "
      . "receiver is not named `state` (rename it, or teach gradeSource() the "
      . "new shape), or it is key-value storage, which has no grader yet.\n\n  "
      . implode("\n  ", $ungraded)
    );
  }

  /**
   * The grader reports core and unreadable keys, and passes an owned one.
   *
   * Both directions, because both assertions above are absences.
   */
  public function testTheGraderReportsACoreKeyAndAcceptsAnOwnedOne(): void {
    // The original defect: a write to a key core no longer reads.
    $core = $this->gradeSource(
      "<?php\n\$this->state->set('system.css_js_query_string', 'x');\n",
      'apex'
    );
    self::assertCount(1, $core);
    self::assertNotNull(
      $core[0]['problem'],
      'The grader accepted system.css_js_query_string written from apex -- '
      . 'the exact defect rule 26a was written about.'
    );

    // The static accessor, and a key built from a variable.
    $unreadable = $this->gradeSource(
      "<?php\n\\Drupal::state()->get(\$key);\n",
      'apex'
    );
    self::assertCount(1, $unreadable);
    self::assertNotNull($unreadable[0]['problem']);

    // A multiple-key call must grade every key, not just the first.
    $multiple = $this->gradeSource(
      "<?php\n\$this->state->getMultiple(['apex.a', 'system.b']);\n",
      'apex'
    );
    self::assertCount(1, $multiple);
    self::assertStringContainsString(
      'system.b',
      (string) $multiple[0]['problem']
    );

    // Owned keys pass: a literal, and a class-constant prefix plus a suffix.
    $owned = $this->gradeSource(
      "<?php\nclass X {\n  private const P = 'apex_x.undo.';\n"
      . "  function f(\$t) { \$this->state->set(self::P . \$t, 1);"
      . " \$this->state->delete('apex_x.flag'); }\n}\n",
      'apex_x'
    );
    self::assertCount(2, $owned);
    self::assertNull($owned[0]['problem']);
    self::assertNull($owned[1]['problem']);

    // A sibling whose name merely starts with the owner's is not the owner.
    $sibling = $this->gradeSource(
      "<?php\n\$this->state->set('apex_x_other.k', 1);\n",
      'apex_x'
    );
    self::assertNotNull($sibling[0]['problem']);

    // The real known positive: it is discovered, attributed and passes.
    $real = $this->root()
      . '/modules/apex/modules/apex_ai_bridge/src/Service/Snapshot/'
      . 'ChangeSnapshot.php';
    self::assertContains(
      $real,
      $this->stateConsumers(),
      'ChangeSnapshot was not discovered as a State consumer. If it moved, '
      . 'point this control at the new path rather than deleting it.'
    );
    self::assertSame('apex_ai_bridge', $this->owningExtension($real));
    $findings = $this->gradeSource(
      (string) file_get_contents($real),
      'apex_ai_bridge'
    );
    self::assertNotSame([], $findings);
    foreach ($findings as $finding) {
      self::assertNull($finding['problem']);
    }
  }

  /**
   * Grades every State API key in one PHP source against its owner.
   *
   * @param string $source
   *   PHP source code.
   * @param string $owner
   *   Machine name of the extension that owns the source.
   *
   * @return list<array{line: int, problem: string|null}>
   *   One entry per graded call; `problem` is NULL when every key is owned.
   */
  private function gradeSource(string $source, string $owner): array {
    $tokens = array_values(array_filter(
      token_get_all($source),
      static fn($t): bool => !is_array($t)
        || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE)
    ));
    $constants = $this->classConstants($tokens);
    $findings = [];

    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
      $start = $this->callArgumentStart($tokens, $i);
      if ($start === NULL) {
        continue;
      }
      $keys = $this->firstArgumentKeys($tokens, $start, $constants);
      $problems = [];
      if ($keys === NULL) {
        $problems[] = 'key is built from something other than a literal or '
          . 'a class constant, so its owner cannot be checked';
      }
      else {
        foreach ($keys as $key) {
          if (!str_starts_with($key, $owner . '.')) {
            $problems[] = "'" . $key . "' is not under '" . $owner . ".'";
          }
        }
      }
      $findings[] = [
        'line' => is_array($tokens[$i]) ? $tokens[$i][2] : 0,
        'problem' => $problems === [] ? NULL : implode('; ', $problems),
      ];
    }

    return $findings;
  }

  /**
   * Index of a State call's first argument token, when one starts at $i.
   *
   * Two receivers: `->state->METHOD(` and `\Drupal::state()->METHOD(`.
   *
   * @param list<mixed> $tokens
   *   Tokens without whitespace or comments.
   * @param int $i
   *   Candidate index of the `state` identifier.
   *
   * @return int|null
   *   Index of the token after `(`, or NULL when no call starts here.
   */
  private function callArgumentStart(array $tokens, int $i): ?int {
    if (!$this->isToken($tokens[$i] ?? NULL, T_STRING, 'state')) {
      return NULL;
    }
    $before = $tokens[$i - 1] ?? NULL;
    $j = $i + 1;
    if ($this->isToken($before, T_OBJECT_OPERATOR)) {
      // `->state->`: a property.
    }
    elseif ($this->isToken($before, T_DOUBLE_COLON)
      && ($tokens[$j] ?? NULL) === '(' && ($tokens[$j + 1] ?? NULL) === ')') {
      // `\Drupal::state()`: skip the empty call.
      $j += 2;
    }
    else {
      return NULL;
    }
    if (!$this->isToken($tokens[$j] ?? NULL, T_OBJECT_OPERATOR)) {
      return NULL;
    }
    $method = $tokens[$j + 1] ?? NULL;
    if (!is_array($method) || $method[0] !== T_STRING
      || !in_array($method[1], self::KEY_METHODS, TRUE)
      || ($tokens[$j + 2] ?? NULL) !== '(') {
      return NULL;
    }

    return $j + 3;
  }

  /**
   * The key or keys named by a call's first argument.
   *
   * A scalar argument yields one key, read from its FIRST operand: a literal
   * or `self::`/`static::` constant, optionally followed by `. $suffix`. An
   * array argument yields every literal element, or every literal key for
   * `setMultiple()`.
   *
   * @param list<mixed> $tokens
   *   Tokens without whitespace or comments.
   * @param int $start
   *   Index of the first argument's first token.
   * @param array<string, string> $constants
   *   Class constants declared in the same source.
   *
   * @return list<string>|null
   *   The keys, or NULL when any key is unreadable.
   */
  private function firstArgumentKeys(
    array $tokens,
    int $start,
    array $constants,
  ): ?array {
    $first = $tokens[$start] ?? NULL;

    if ($first === '[') {
      $keys = [];
      $depth = 0;
      for ($k = $start; isset($tokens[$k]); $k++) {
        $t = $tokens[$k];
        $depth += match ($t) {
          '[', '(' => 1,
          ']', ')' => -1,
          default => 0,
        };
        if ($depth === 0) {
          break;
        }
        if ($depth !== 1) {
          continue;
        }
        $previous = $tokens[$k - 1] ?? NULL;
        $opensItem = $previous === '[' || $previous === ',';
        if (!$opensItem) {
          continue;
        }
        $value = $this->literal($t);
        if ($value === NULL) {
          return NULL;
        }
        $keys[] = $value;
      }

      return $keys;
    }

    $value = $this->literal($first);
    if ($value !== NULL) {
      return [$value];
    }
    if (($this->isToken($first, T_STRING, 'self')
      || $this->isToken($first, T_STATIC))
      && $this->isToken($tokens[$start + 1] ?? NULL, T_DOUBLE_COLON)) {
      $name = $tokens[$start + 2] ?? NULL;
      if (is_array($name) && isset($constants[$name[1]])) {
        return [$constants[$name[1]]];
      }
    }

    return NULL;
  }

  /**
   * String constants declared in a token stream, by name.
   *
   * @param list<mixed> $tokens
   *   Tokens without whitespace or comments.
   *
   * @return array<string, string>
   *   Constant name => its literal string value.
   */
  private function classConstants(array $tokens): array {
    $constants = [];
    foreach ($tokens as $k => $t) {
      if (!$this->isToken($t, T_CONST)) {
        continue;
      }
      $name = $tokens[$k + 1] ?? NULL;
      // A typed constant (PHP 8.3) puts the type before the name.
      if ($this->isToken($tokens[$k + 2] ?? NULL, T_STRING)) {
        $name = $tokens[$k + 2];
      }
      $offset = $name === ($tokens[$k + 1] ?? NULL) ? 2 : 3;
      if (!is_array($name) || ($tokens[$k + $offset] ?? NULL) !== '=') {
        continue;
      }
      $value = $this->literal($tokens[$k + $offset + 1] ?? NULL);
      if ($value !== NULL) {
        $constants[$name[1]] = $value;
      }
    }

    return $constants;
  }

  /**
   * The value of a single-quoted or plain double-quoted string token.
   *
   * @param mixed $token
   *   A token.
   *
   * @return string|null
   *   The unquoted string, or NULL when the token is not a string literal.
   */
  private function literal(mixed $token): ?string {
    if (!$this->isToken($token, T_CONSTANT_ENCAPSED_STRING)) {
      return NULL;
    }

    return stripcslashes(substr($token[1], 1, -1));
  }

  /**
   * Whether a token has the given type and, optionally, the given text.
   *
   * @param mixed $token
   *   A token.
   * @param int $type
   *   The token type.
   * @param string|null $text
   *   Required text, compared case-insensitively.
   *
   * @return bool
   *   TRUE when it matches.
   */
  private function isToken(
    mixed $token,
    int $type,
    ?string $text = NULL,
  ): bool {
    return is_array($token) && $token[0] === $type
      && ($text === NULL || strcasecmp($token[1], $text) === 0);
  }

  /**
   * Shipped files that name the State or key-value API.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function stateConsumers(): array {
    $found = [];
    foreach ($this->files() as $path) {
      $source = (string) file_get_contents($path);
      foreach (self::CONSUMER_MARKERS as $marker) {
        if (preg_match($marker, $source) === 1) {
          $found[] = $path;
          break;
        }
      }
    }

    return $found;
  }

  /**
   * The machine name of the extension that owns a file.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   The nearest ancestor directory's `*.info.yml` basename.
   */
  private function owningExtension(string $path): string {
    $dir = dirname($path);
    while (strlen($dir) > strlen($this->root())) {
      $info = glob($dir . '/*.info.yml') ?: [];
      if ($info !== []) {
        return basename($info[0], '.info.yml');
      }
      $dir = dirname($dir);
    }

    self::fail('No *.info.yml above ' . $this->relative($path));
  }

  /**
   * Every shipped PHP file in the graded trees.
   *
   * `tests/` and `scripts/` are excluded because neither ships: every
   * `scripts/` directory is `export-ignore`d (`modules/apex/.gitattributes:78`,
   * `modules/apex_builder/.gitattributes:7`,
   * `themes/apex_theme/.gitattributes:33`).
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }

    $found = [];
    foreach (self::TREES as $tree) {
      $dir = $this->root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
          || str_contains($path, '/scripts/')
          || str_contains($path, '/node_modules/')
          || str_contains($path, '/vendor/')) {
          continue;
        }
        if (in_array($file->getExtension(), self::PHP_EXTENSIONS, TRUE)) {
          $found[] = $path;
        }
      }
    }

    sort($found);
    $cache = $found;

    return $found;
  }

  /**
   * A repository-relative path, for readable failure messages.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The path with the repository root removed.
   */
  private function relative(string $file): string {
    return str_replace($this->root() . '/', '', $file);
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
