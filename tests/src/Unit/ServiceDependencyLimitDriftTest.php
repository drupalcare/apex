<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * No registered service takes more than eight constructor arguments.
 *
 * A constructor past eight dependencies is doing more than one job. Services
 * over the limit are ::KNOWN rather than split, because splitting one changes
 * a compiled constructor and needs each site's container rebuilt. The count
 * is of constructor parameters, so a scalar such as `$appRoot` counts: it is
 * still something the container has to supply.
 *
 * The service-id shape is not graded here; ids follow Drupal core's
 * `{module}.{name}` (see ServiceIdShapeDriftTest).
 */
#[Group('apex')]
final class ServiceDependencyLimitDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The limit.
   */
  private const LIMIT = 8;

  /**
   * Services over the limit, awaiting a coordinated split: id => arguments.
   *
   * @var array<string, int>
   */
  private const KNOWN = [
    'apex_preloader.decision' => 11,
    'apex_schemes.custom_scheme_css_generator' => 9,
    'apex_schemes.scheme_generator' => 9,
    'Drupal\\apex_schemes\\Hook\\ApexSchemesHooks' => 10,
  ];

  /**
   * No service exceeds the limit, and no known one grows.
   */
  public function testNoServiceExceedsTheDependencyLimit(): void {
    $counts = $this->counts();
    self::assertGreaterThanOrEqual(
      150,
      count($counts),
      'Only ' . count($counts) . ' services were read, against 193 when this '
      . 'was written. The walk is broken.'
    );

    $violations = [];
    foreach ($counts as $id => $count) {
      $allowed = self::KNOWN[$id] ?? self::LIMIT;
      if ($count > $allowed) {
        $violations[] = "{$id}: {$count} constructor arguments (limit "
          . "{$allowed})";
      }
    }
    self::assertSame(
      [],
      $violations,
      "PATCH 003: at most eight dependencies. Split the service by concern "
      . "(rule 4a) instead of adding another.\n\n  "
      . implode("\n  ", $violations)
    );
  }

  /**
   * Each known service still exceeds the limit, so the list cannot go stale.
   */
  public function testEveryKnownServiceStillNeedsItsAllowance(): void {
    $counts = $this->counts();
    foreach (self::KNOWN as $id => $pinned) {
      self::assertArrayHasKey($id, $counts, "{$id} is no longer a service.");
      self::assertGreaterThan(
        self::LIMIT,
        $counts[$id],
        "{$id} is within the limit now; delete it from KNOWN."
      );
      self::assertSame(
        $pinned,
        $counts[$id],
        "{$id} changed from {$pinned}; update KNOWN to lock the gain."
      );
    }
  }

  /**
   * The argument counter handles defaults, attributes and promotion.
   */
  public function testTheCounterReadsParameters(): void {
    $source = <<<'PHP'
      <?php
      final class X {
        public function __construct(
          #[Autowire(service: 'a.b')]
          private readonly A $a,
          private readonly array $list = [1, 2],
          ?B $b = NULL,
          C $c = new C(1, 2),
        ) {}
      }
      PHP;
    self::assertSame(4, $this->parameterCount($source));
    self::assertSame(
      0,
      $this->parameterCount("<?php\nfinal class Y {}\n")
    );
  }

  /**
   * Constructor argument counts for every readable registered service.
   *
   * @return array<string, int>
   *   Service id => argument count.
   */
  private function counts(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }
    $moduleDirs = [];
    $definitions = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $this->root() . '/modules',
        \FilesystemIterator::SKIP_DOTS
      )
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      $relative = str_replace($this->root() . '/', '', $path);
      if (!str_starts_with($relative, 'modules/apex')
        || str_contains($path, '/tests/')
        || str_contains($path, '/node_modules/')) {
        continue;
      }
      if (str_ends_with($path, '.info.yml')) {
        $moduleDirs[basename($path, '.info.yml')] = dirname($path);
      }
      elseif (str_ends_with($path, '.services.yml')) {
        $definitions[] = $path;
      }
    }

    $counts = [];
    foreach ($definitions as $yml) {
      $services = Yaml::parseFile($yml, Yaml::PARSE_CUSTOM_TAGS)['services']
        ?? [];
      foreach ($services as $id => $definition) {
        if (!is_array($definition) || !isset($definition['class'])) {
          continue;
        }
        $class = ltrim((string) $definition['class'], '\\');
        if (!preg_match('/^Drupal\\\\(\w+)\\\\(.+)$/', $class, $m)
          || !isset($moduleDirs[$m[1]])) {
          continue;
        }
        $path = $moduleDirs[$m[1]] . '/src/'
          . str_replace('\\', '/', $m[2]) . '.php';
        if (is_file($path)) {
          $counts[(string) $id] = $this->parameterCount(
            (string) file_get_contents($path)
          );
        }
      }
    }
    ksort($counts);
    $cache = $counts;

    return $counts;
  }

  /**
   * The number of parameters a class's constructor declares.
   *
   * @param string $source
   *   PHP source of the class.
   *
   * @return int
   *   Parameter count; 0 when there is no constructor.
   */
  private function parameterCount(string $source): int {
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
      if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING
        || strtolower($tokens[$i][1]) !== '__construct') {
        continue;
      }
      $depth = 0;
      $parameters = 0;
      $pending = FALSE;
      for ($j = $i + 1; $j < $count; $j++) {
        $token = $tokens[$j];
        $text = is_array($token) ? $token[1] : $token;
        $opens = in_array($text, ['(', '['], TRUE)
          || (is_array($token) && $token[0] === T_ATTRIBUTE);
        if ($opens) {
          $depth++;
          continue;
        }
        if (in_array($text, [')', ']'], TRUE)) {
          $depth--;
          if ($depth === 0) {
            return $parameters + ($pending ? 1 : 0);
          }
          continue;
        }
        $variable = is_array($token) && $token[0] === T_VARIABLE;
        if ($depth === 1 && $variable && !$pending) {
          $pending = TRUE;
        }
        if ($depth === 1 && $text === ',') {
          $parameters += $pending ? 1 : 0;
          $pending = FALSE;
        }
      }
    }

    return 0;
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
