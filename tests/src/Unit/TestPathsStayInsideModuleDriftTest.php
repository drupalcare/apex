<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No test under modules/apex counts `dirname()` levels out of the module.
 *
 * On drupal.org the module sits at `web/modules/custom/apex` (or `contrib/`),
 * with no `docs/`, `tools/` or `themes/` beside it. A test that reaches the
 * monorepo root by `dirname(__DIR__, n)` resolves there to an unrelated
 * directory and fails, or scans nothing and passes. The one sanctioned way
 * up is `Drupal\Tests\apex\Traits\MonorepoRootTrait`, which skips outside the
 * monorepo; this test fails on any path expression in a test file that
 * climbs above the module directory.
 *
 * A path expression is graded when it can be resolved to a climb from
 * `__DIR__`:
 * - `dirname(X, n)` and `dirname(X)`, positional or with the named arguments
 *   `path:` and `levels:`, where X is itself a path expression;
 * - `__DIR__`, and `X . '/../..'` chains of literal strings after one;
 * - `__FILE__`, one level below `__DIR__`, so `dirname(__FILE__, n)` climbs
 *   one level less than `dirname(__DIR__, n)`;
 * - a same-file method with no parameters whose body is one `return X;`,
 *   called as `$this->name()`, `self::name()` or `static::name()`;
 * - a variable assigned once in the file, as `$name = X;`.
 * An expression that starts anywhere else (a file found by glob(), a
 * Reflection path, a non-literal level count) cannot be graded by reading
 * the file, and is not. Nor are climbs built by anything but `.` and literal
 * `'/..'` steps:
 * - `'..'` steps joined with `DIRECTORY_SEPARATOR`;
 * - `sprintf('%s/../..', __DIR__)` and other formatted paths;
 * - `str_repeat('/..', n)` and other computed step strings.
 *
 * Read with the PHP tokenizer, so a call quoted in a comment or a string is
 * not a call.
 *
 * @see \Drupal\Tests\apex\Traits\MonorepoRootTrait
 */
#[Group('apex')]
final class TestPathsStayInsideModuleDriftTest extends TestCase {

  /**
   * The shared helper, relative to the module.
   */
  private const HELPER = 'tests/src/Traits/MonorepoRootTrait.php';

  /**
   * Directory names never walked.
   */
  private const SKIP_DIRS = ['node_modules', 'vendor', '.git'];

  /**
   * No test file climbs out of the module with `dirname(__DIR__, n)`.
   */
  public function testNoTestClimbsAboveTheModule(): void {
    $module = $this->moduleRoot();
    $files = 0;
    $calls = 0;
    $escapes = [];

    foreach ($this->testFiles($module) as $relative) {
      $files++;
      $source = (string) file_get_contents($module . '/' . $relative);
      $calls += count(self::dirnameCalls($source));
      // The helper is the one sanctioned climb; ::testTheHelperExists()
      // checks the detector still sees it.
      if ($relative === self::HELPER) {
        continue;
      }
      foreach (self::escapes($relative, $source) as $escape) {
        $escapes[] = $escape;
      }
    }

    // Controls: the walk reached the test trees, and the tokenizer still
    // recognizes the in-module calls they are full of. Either at zero means a
    // broken instrument, not a clean module.
    $this->assertGreaterThan(300, $files, 'The walk found too few test files to be a sweep of modules/apex.');
    $this->assertGreaterThan(100, $calls, 'The scan recognized too few dirname(__DIR__, n) calls; the tokenizer match is broken.');

    $this->assertSame([], $escapes, sprintf(
      "These test files count dirname() levels above modules/apex. On drupal.org that path is not the monorepo root. Use %s instead (requireMonorepoRoot() skips outside the monorepo):\n  %s",
      'Drupal\Tests\apex\Traits\MonorepoRootTrait',
      implode("\n  ", $escapes),
    ));
  }

  /**
   * The helper this test points at exists, and its one climb is detected.
   *
   * The helper is exempt from the sweep because it is the sanctioned way up.
   * It reaches the root in two steps, `dirname(__DIR__, 3)` into a variable
   * and `dirname($module, 2)` from it, so seeing exactly that one climb is a
   * positive control, on real code, for variable resolution.
   */
  public function testTheHelperExists(): void {
    $helper = $this->moduleRoot() . '/' . self::HELPER;
    $this->assertFileExists($helper);
    $escapes = self::escapes(self::HELPER, (string) file_get_contents($helper));
    $this->assertCount(1, $escapes, 'The detector no longer sees the helper\'s one climb to the monorepo root: ' . implode(', ', $escapes));
    $this->assertStringContainsString('dirname($module, 2)', $escapes[0]);
  }

  /**
   * The detector flags a climb and only a climb.
   *
   * @param string $relative
   *   Path of the planted file, relative to the module.
   * @param string $source
   *   The planted PHP source.
   * @param int $expected
   *   How many escapes the detector must report.
   */
  #[DataProvider('plantedSources')]
  public function testTheDetectorFlagsOnlyAClimb(string $relative, string $source, int $expected): void {
    $this->assertCount($expected, self::escapes($relative, $source));
  }

  /**
   * Planted sources with a known number of escapes.
   *
   * @return array<string, array{string, string, int}>
   *   Case name => [relative path, source, expected escapes].
   */
  public static function plantedSources(): array {
    $unit = 'tests/src/Unit/PlantedTest.php';
    $sub = 'modules/apex_form/tests/src/Unit/PlantedTest.php';

    return [
      'parent test reaching the module' => [$unit, '<?php $a = dirname(__DIR__, 3);', 0],
      'parent test climbing one level out' => [$unit, '<?php $a = dirname(__DIR__, 4);', 1],
      'parent test reaching the repository root' => [$unit, '<?php $a = dirname(__DIR__, 5);', 1],
      'sub-module test reaching the parent module' => [$sub, '<?php $a = dirname(__DIR__, 5);', 0],
      'sub-module test reaching the repository root' => [$sub, '<?php $a = dirname(__DIR__, 7);', 1],
      'fully qualified call with spacing' => [$unit, '<?php $a = \dirname( __DIR__ , 5 );', 1],
      'call quoted in a comment' => [$unit, "<?php\n// dirname(__DIR__, 5)\n/* dirname(__DIR__, 9) */", 0],
      'call quoted in a string' => [$unit, "<?php \$a = 'dirname(__DIR__, 5)';", 0],
      'two climbs in one file' => [$unit, '<?php $a = dirname(__DIR__, 5); $b = dirname(__DIR__, 6);', 2],
      'named levels argument' => [$unit, '<?php $a = dirname(__DIR__, levels: 5);', 1],
      'named path and levels arguments' => [$unit, '<?php $a = dirname(levels: 4, path: __DIR__);', 1],
      'named levels argument staying inside' => [$unit, '<?php $a = dirname(__DIR__, levels: 3);', 0],
      'dirname of a nested dirname' => [$unit, '<?php $a = dirname(dirname(__DIR__, 3), 2);', 1],
      'dirname of a variable holding the module' => [$unit, '<?php $m = dirname(__DIR__, 3); $a = dirname($m, 2);', 1],
      'dirname of a variable assigned twice is not graded' => [
        $unit,
        '<?php $m = dirname(__DIR__); $m = $x; $a = dirname($m, 4);',
        0,
      ],
      'dirname of a method returning the module' => [
        $sub,
        '<?php class P {'
        . ' private function moduleRoot(): string { return dirname(__DIR__, 3); }'
        . ' private function root(): string { return dirname($this->moduleRoot(), 4); } }',
        1,
      ],
      'dirname of a static method returning the module' => [
        $unit,
        '<?php class P {'
        . ' private static function m(): string { return dirname(__DIR__, 3); }'
        . ' public function t(): void { $a = dirname(self::m(), 2); } }',
        1,
      ],
      'dirname of an unknown path is not graded' => [$unit, '<?php $a = dirname($file, 9);', 0],
      'dirname of __FILE__ climbing out' => [$unit, '<?php $a = dirname(__FILE__, 5);', 1],
      'dot-dot climb out of the module' => [$unit, "<?php \$a = __DIR__ . '/../../../../docs/x.md';", 1],
      'dot-dot climb inside the module' => [$unit, "<?php \$a = __DIR__ . '/../../../config/schema/x.yml';", 0],
      'dot-dot climb that comes back in' => [$unit, "<?php \$a = __DIR__ . '/../../../../apex/x.yml';", 1],
      'dot-dot climb in a double-quoted string' => [
        $unit,
        '<?php $a = __DIR__ . "/../../../../themes/$theme/x.svg";',
        1,
      ],
      'dot-dot climb split over two literals' => [$unit, "<?php \$a = __DIR__ . '/../..' . '/../..';", 1],
      'dot-dot climb after a dirname' => [$unit, "<?php \$a = dirname(__DIR__, 3) . '/../x';", 1],
      'dot-dot climb from a variable' => [$unit, "<?php \$m = dirname(__DIR__, 3); \$a = \$m . '/..';", 1],
      'variable read without a climb' => [$unit, "<?php \$m = dirname(__DIR__, 3); \$a = \$m . '/x';", 0],
      'dot-dot climb quoted in a comment' => [$unit, "<?php\n// __DIR__ . '/../../../../docs'", 0],
    ];
  }

  /**
   * Lists the escaping path expressions in one file.
   *
   * @param string $relative
   *   The file's path relative to the module, used for its depth.
   * @param string $source
   *   The file's PHP source.
   *
   * @return list<string>
   *   One "relative/path:line <expression>" entry per escape.
   */
  private static function escapes(string $relative, string $source): array {
    $dir = dirname($relative);
    $depth = $dir === '.' ? 0 : count(explode('/', $dir));
    $escapes = [];
    foreach (self::climbs($source, $depth) as [$line, $code]) {
      $escapes[] = sprintf('%s:%d %s', $relative, $line, $code);
    }

    return $escapes;
  }

  /**
   * Finds every path expression that climbs more than $depth levels.
   *
   * An expression is reported once, at its outermost form: a `dirname()`
   * that escapes is not reported again for an escaping call nested inside
   * it. A chain that starts at a variable or a method call is reported only
   * when its literal `'/..'` parts climb higher than the value alone, so the
   * place the value was built is the one report for it.
   *
   * @param string $source
   *   PHP source.
   * @param int $depth
   *   Directories between the module and the file.
   *
   * @return list<array{int, string}>
   *   [line, expression as written] per escape.
   */
  private static function climbs(string $source, int $depth): array {
    $tokens = self::codeTokens($source);
    $methods = self::returningMethods($tokens);
    $variables = self::singleAssignments($tokens);

    $climbs = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
      $base = self::primaryEnd($tokens, $i, $methods, $variables);
      if ($base === NULL) {
        continue;
      }
      $end = self::chainEnd($tokens, $base);
      $height = self::height(array_slice($tokens, $i, $end - $i + 1), $methods, $variables);
      if ($height === NULL || $height <= $depth) {
        continue;
      }
      $resolved = self::isDirname($tokens, $i) || self::isToken($tokens[$i], T_DIR) || self::isToken($tokens[$i], T_FILE);
      if (!$resolved && $height <= (self::height(array_slice($tokens, $i, $base - $i + 1), $methods, $variables) ?? 0)) {
        continue;
      }
      $climbs[] = [self::lineOf($tokens, $i), self::render(array_slice($tokens, $i, $end - $i + 1))];
      $i = $end;
    }

    return $climbs;
  }

  /**
   * How far above the file's directory an expression climbs, if knowable.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   The expression's code tokens.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $methods
   *   Same-file method name (lowercase) => tokens of its returned expression.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $variables
   *   Variable name => tokens of its one assigned expression.
   * @param int $guard
   *   Resolution depth so far, so a self-referencing value cannot loop.
   *
   * @return int|null
   *   The most levels above `__DIR__` the path passes through, or NULL when
   *   the expression does not start from `__DIR__` or `__FILE__`.
   */
  private static function height(array $tokens, array $methods, array $variables, int $guard = 0): ?int {
    $walk = self::walk($tokens, $methods, $variables, $guard);

    return $walk === NULL ? NULL : -$walk[1];
  }

  /**
   * Walks an expression from `__DIR__`, one directory step at a time.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   The expression's code tokens.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $methods
   *   Same-file method name (lowercase) => tokens of its returned expression.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $variables
   *   Variable name => tokens of its one assigned expression.
   * @param int $guard
   *   Resolution depth so far.
   *
   * @return array{int, int}|null
   *   [final level, lowest level reached], 0 being `__DIR__` and -1 its
   *   parent, or NULL when the expression does not start from `__DIR__` or
   *   `__FILE__`.
   */
  private static function walk(array $tokens, array $methods, array $variables, int $guard): ?array {
    if ($guard > 10 || $tokens === []) {
      return NULL;
    }
    $parts = self::splitTopLevel($tokens, '.');
    $walk = self::walkPrimary($parts[0], $methods, $variables, $guard);
    if ($walk === NULL) {
      return NULL;
    }
    // Apply the literal directory steps that follow, up to the first part
    // that is not a literal: past it the path is no longer known.
    foreach (array_slice($parts, 1) as $part) {
      $text = self::leadingLiteral($part);
      if ($text === NULL) {
        break;
      }
      foreach (explode('/', $text) as $segment) {
        if ($segment === '' || $segment === '.') {
          continue;
        }
        $walk[0] += $segment === '..' ? -1 : 1;
        $walk[1] = min($walk[1], $walk[0]);
      }
      if (count($part) !== 1) {
        break;
      }
    }

    return $walk;
  }

  /**
   * Walks one operand: `__DIR__`, `__FILE__`, `dirname()`, method, variable.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   The operand's code tokens.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $methods
   *   Same-file method name (lowercase) => tokens of its returned expression.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $variables
   *   Variable name => tokens of its one assigned expression.
   * @param int $guard
   *   Resolution depth so far.
   *
   * @return array{int, int}|null
   *   [final level, lowest level reached], or NULL when unknown.
   */
  private static function walkPrimary(array $tokens, array $methods, array $variables, int $guard): ?array {
    $count = count($tokens);
    if ($count === 1 && self::isToken($tokens[0], T_DIR)) {
      return [0, 0];
    }
    // The file sits one level below its directory.
    if ($count === 1 && self::isToken($tokens[0], T_FILE)) {
      return [1, 1];
    }
    if ($count === 1 && self::isToken($tokens[0], T_VARIABLE) && isset($variables[$tokens[0][1]])) {
      return self::walk($variables[$tokens[0][1]], $methods, $variables, $guard + 1);
    }
    $method = self::calledMethod($tokens, 0);
    if ($method !== NULL && $method[1] === $count - 1 && isset($methods[$method[0]])) {
      return self::walk($methods[$method[0]], $methods, $variables, $guard + 1);
    }
    if (!self::isDirname($tokens, 0) || self::closingParen($tokens, 1) !== $count - 1) {
      return NULL;
    }

    $path = NULL;
    // dirname($path) climbs one level.
    $levels = [[T_LNUMBER, '1', 0]];
    $position = 0;
    foreach (self::splitTopLevel(array_slice($tokens, 2, $count - 3), ',') as $argument) {
      $name = NULL;
      if (count($argument) > 2 && self::isToken($argument[0], T_STRING) && $argument[1] === ':') {
        $name = strtolower($argument[0][1]);
        $argument = array_slice($argument, 2);
      }
      $name ??= [0 => 'path', 1 => 'levels'][$position] ?? NULL;
      $position++;
      if ($name === 'path') {
        $path = $argument;
      }
      elseif ($name === 'levels') {
        $levels = $argument;
      }
    }
    if ($path === NULL || count($levels) !== 1 || !self::isToken($levels[0], T_LNUMBER)) {
      return NULL;
    }
    $walk = self::walk($path, $methods, $variables, $guard + 1);
    if ($walk === NULL) {
      return NULL;
    }
    $walk[0] -= (int) $levels[0][1];

    return [$walk[0], min($walk[1], $walk[0])];
  }

  /**
   * Returns the index of the last token of an operand starting at $i.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $i
   *   Candidate start.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $methods
   *   Same-file method name (lowercase) => tokens of its returned expression.
   * @param array<string, list<array{0: int, 1: string, 2: int}|string>> $variables
   *   Variable name => tokens of its one assigned expression.
   *
   * @return int|null
   *   The operand's last index, or NULL when no gradable operand starts here.
   */
  private static function primaryEnd(array $tokens, int $i, array $methods, array $variables): ?int {
    if (self::isToken($tokens[$i], T_DIR) || self::isToken($tokens[$i], T_FILE)) {
      return $i;
    }
    if (self::isToken($tokens[$i], T_VARIABLE)) {
      return isset($variables[$tokens[$i][1]]) ? $i : NULL;
    }
    $method = self::calledMethod($tokens, $i);
    if ($method !== NULL) {
      return isset($methods[$method[0]]) ? $method[1] : NULL;
    }

    return self::isDirname($tokens, $i) ? self::closingParen($tokens, $i + 1) : NULL;
  }

  /**
   * Extends an operand ending at $end over the `. 'literal'` parts after it.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $end
   *   The operand's last index.
   *
   * @return int
   *   The last index of the chain.
   */
  private static function chainEnd(array $tokens, int $end): int {
    $count = count($tokens);
    while ($end + 2 < $count && $tokens[$end + 1] === '.') {
      $next = $tokens[$end + 2];
      if (self::isToken($next, T_CONSTANT_ENCAPSED_STRING)) {
        $end += 2;
        continue;
      }
      if ($next === '"' && $end + 3 < $count && self::isToken($tokens[$end + 3], T_ENCAPSED_AND_WHITESPACE)) {
        $end += 3;
      }
      break;
    }

    return $end;
  }

  /**
   * The literal text a concatenation operand starts with, if any.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $part
   *   The operand's code tokens.
   *
   * @return string|null
   *   The unquoted text, or NULL when the operand does not start literally.
   */
  private static function leadingLiteral(array $part): ?string {
    if (self::isToken($part[0], T_CONSTANT_ENCAPSED_STRING)) {
      return substr($part[0][1], 1, -1);
    }
    if ($part[0] === '"' && isset($part[1]) && self::isToken($part[1], T_ENCAPSED_AND_WHITESPACE)) {
      return $part[1][1];
    }

    return NULL;
  }

  /**
   * Methods with no parameters whose whole body is one return statement.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens of the file.
   *
   * @return array<string, list<array{0: int, 1: string, 2: int}|string>>
   *   Method name (lowercase) => tokens of the returned expression.
   */
  private static function returningMethods(array $tokens): array {
    $methods = [];
    $count = count($tokens);
    for ($i = 0; $i + 6 < $count; $i++) {
      if (!self::isToken($tokens[$i], T_FUNCTION) || !self::isToken($tokens[$i + 1], T_STRING)
        || $tokens[$i + 2] !== '(' || $tokens[$i + 3] !== ')') {
        continue;
      }
      $open = $i + 4;
      while ($open < $count && $tokens[$open] !== '{' && $tokens[$open] !== ';') {
        $open++;
      }
      if ($open + 1 >= $count || $tokens[$open] !== '{' || !self::isToken($tokens[$open + 1], T_RETURN)) {
        continue;
      }
      $close = self::closingParen($tokens, $open);
      if ($close === NULL) {
        continue;
      }
      // The body must be exactly `return <expression>;`.
      $statements = self::splitTopLevel(array_slice($tokens, $open + 2, $close - $open - 2), ';');
      if (count($statements) === 2 && $statements[1] === [] && $statements[0] !== []) {
        $methods[strtolower($tokens[$i + 1][1])] = $statements[0];
      }
    }

    return $methods;
  }

  /**
   * Variables assigned exactly once in the file, as `$name = expression;`.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens of the file.
   *
   * @return array<string, list<array{0: int, 1: string, 2: int}|string>>
   *   Variable name => tokens of the assigned expression.
   */
  private static function singleAssignments(array $tokens): array {
    $assigned = [];
    $seen = [];
    $count = count($tokens);
    for ($i = 0; $i + 1 < $count; $i++) {
      if (!self::isToken($tokens[$i], T_VARIABLE)) {
        continue;
      }
      // A foreach value variable is assigned on every pass.
      if ($i > 0 && self::isToken($tokens[$i - 1], T_AS)) {
        $seen[$tokens[$i][1]] = 2;
        continue;
      }
      $next = $tokens[$i + 1];
      $plain = $next === '=';
      $compound = is_array($next) && str_ends_with($next[1], '=')
        && !in_array($next[1], ['==', '===', '!=', '!==', '<=', '>='], TRUE);
      if (!$plain && !$compound) {
        continue;
      }
      $name = $tokens[$i][1];
      $seen[$name] = ($seen[$name] ?? 0) + 1;
      if (!$plain) {
        continue;
      }
      $end = $i + 2;
      $level = 0;
      while ($end < $count && !($level === 0 && in_array($tokens[$end], [';', ',', ')'], TRUE))) {
        $level += match ($tokens[$end]) {
          '(', '[', '{' => 1,
          ')', ']', '}' => -1,
          default => 0,
        };
        $end++;
      }
      $assigned[$name] = array_slice($tokens, $i + 2, $end - $i - 2);
    }

    return array_intersect_key($assigned, array_filter($seen, static fn (int $n): bool => $n === 1));
  }

  /**
   * Recognizes `$this->name()`, `self::name()` and `static::name()` at $i.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $i
   *   Candidate start.
   *
   * @return array{string, int}|null
   *   [method name lowercase, index of the closing parenthesis], or NULL.
   */
  private static function calledMethod(array $tokens, int $i): ?array {
    if (!isset($tokens[$i + 4]) || $tokens[$i + 3] !== '(' || $tokens[$i + 4] !== ')'
      || !self::isToken($tokens[$i + 2], T_STRING)) {
      return NULL;
    }
    $object = self::isToken($tokens[$i], T_VARIABLE) && $tokens[$i][1] === '$this'
      && (self::isToken($tokens[$i + 1], T_OBJECT_OPERATOR) || self::isToken($tokens[$i + 1], T_NULLSAFE_OBJECT_OPERATOR));
    $class = (self::isToken($tokens[$i], T_STRING) || self::isToken($tokens[$i], T_STATIC))
      && in_array(strtolower($tokens[$i][1]), ['self', 'static'], TRUE)
      && self::isToken($tokens[$i + 1], T_DOUBLE_COLON);

    return $object || $class ? [strtolower($tokens[$i + 2][1]), $i + 4] : NULL;
  }

  /**
   * Whether a `dirname(` call starts at $i.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $i
   *   Candidate start.
   */
  private static function isDirname(array $tokens, int $i): bool {
    $name = $tokens[$i];

    return is_array($name)
      && in_array($name[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE)
      && strtolower(ltrim($name[1], '\\')) === 'dirname'
      && ($tokens[$i + 1] ?? NULL) === '(';
  }

  /**
   * Returns the index of the bracket closing the one at $open.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $open
   *   Index of an opening `(`, `[` or `{`.
   *
   * @return int|null
   *   The closing index, or NULL when the brackets do not balance.
   */
  private static function closingParen(array $tokens, int $open): ?int {
    $level = 0;
    $count = count($tokens);
    for ($i = $open; $i < $count; $i++) {
      $token = $tokens[$i];
      if (in_array($token, ['(', '[', '{'], TRUE)
        || self::isToken($token, T_CURLY_OPEN) || self::isToken($token, T_DOLLAR_OPEN_CURLY_BRACES)) {
        $level++;
      }
      elseif (in_array($token, [')', ']', '}'], TRUE) && --$level === 0) {
        return $i;
      }
    }

    return NULL;
  }

  /**
   * Splits tokens at a separator that is not inside brackets.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param string $separator
   *   A one-character token such as `,` or `.`.
   *
   * @return non-empty-list<list<array{0: int, 1: string, 2: int}|string>>
   *   The parts, separators removed.
   */
  private static function splitTopLevel(array $tokens, string $separator): array {
    $parts = [[]];
    $level = 0;
    foreach ($tokens as $token) {
      if ($level === 0 && $token === $separator) {
        $parts[] = [];
        continue;
      }
      if (in_array($token, ['(', '[', '{'], TRUE) || self::isToken($token, T_CURLY_OPEN) || self::isToken($token, T_DOLLAR_OPEN_CURLY_BRACES)) {
        $level++;
      }
      elseif (in_array($token, [')', ']', '}'], TRUE)) {
        $level--;
      }
      $parts[array_key_last($parts)][] = $token;
    }

    return $parts;
  }

  /**
   * The source tokens without whitespace and comments.
   *
   * @param string $source
   *   PHP source.
   *
   * @return list<array{0: int, 1: string, 2: int}|string>
   *   Code tokens.
   */
  private static function codeTokens(string $source): array {
    return array_values(array_filter(
      token_get_all($source),
      static fn (array|string $token): bool => !is_array($token)
        || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE),
    ));
  }

  /**
   * Whether a token is of the given type.
   *
   * @param array{0: int, 1: string, 2: int}|string $token
   *   A token.
   * @param int $type
   *   A T_* constant.
   */
  private static function isToken(array|string $token, int $type): bool {
    return is_array($token) && $token[0] === $type;
  }

  /**
   * The line of the token at $i, or of the nearest token before it.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   * @param int $i
   *   Index.
   */
  private static function lineOf(array $tokens, int $i): int {
    for (; $i >= 0; $i--) {
      if (is_array($tokens[$i])) {
        return $tokens[$i][2];
      }
    }

    return 0;
  }

  /**
   * Writes tokens back as compact, readable code for a failure message.
   *
   * @param list<array{0: int, 1: string, 2: int}|string> $tokens
   *   Code tokens.
   */
  private static function render(array $tokens): string {
    $code = '';
    foreach ($tokens as $token) {
      $text = is_array($token) ? $token[1] : $token;
      $code .= match ($text) {
        ',', ':' => $text . ' ',
        '.' => ' . ',
        default => $text,
      };
    }

    return $code;
  }

  /**
   * Finds every `dirname(__DIR__, n)` call with a literal level count.
   *
   * @param string $source
   *   PHP source.
   *
   * @return list<array{int, int}>
   *   [line, n] per call.
   */
  private static function dirnameCalls(string $source): array {
    $tokens = array_values(array_filter(
      token_get_all($source),
      static fn (array|string $token): bool => !is_array($token)
        || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE),
    ));

    $calls = [];
    $count = count($tokens);
    for ($i = 0; $i + 5 < $count; $i++) {
      $name = $tokens[$i];
      if (!is_array($name)
        || !in_array($name[0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE)
        || strtolower(ltrim($name[1], '\\')) !== 'dirname') {
        continue;
      }
      if ($tokens[$i + 1] !== '('
        || !is_array($tokens[$i + 2]) || $tokens[$i + 2][0] !== T_DIR
        || $tokens[$i + 3] !== ','
        || !is_array($tokens[$i + 4]) || $tokens[$i + 4][0] !== T_LNUMBER
        || $tokens[$i + 5] !== ')') {
        continue;
      }
      $calls[] = [$name[2], (int) $tokens[$i + 4][1]];
    }

    return $calls;
  }

  /**
   * Every PHP file inside a `tests/` directory of the module.
   *
   * @param string $module
   *   Absolute path to the module.
   *
   * @return list<string>
   *   Paths relative to the module, sorted.
   */
  private function testFiles(string $module): array {
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($module, \FilesystemIterator::SKIP_DOTS),
        static fn (\SplFileInfo $file): bool => !($file->isDir() && in_array($file->getFilename(), self::SKIP_DIRS, TRUE)),
      ),
    );

    $files = [];
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
        continue;
      }
      $relative = substr($file->getPathname(), strlen($module) + 1);
      if (preg_match('#(^|/)tests/#', $relative) === 1) {
        $files[] = $relative;
      }
    }
    sort($files);

    return $files;
  }

  /**
   * The apex module directory.
   */
  private function moduleRoot(): string {
    // tests/src/Unit -> the apex module.
    return dirname(__DIR__, 3);
  }

}
