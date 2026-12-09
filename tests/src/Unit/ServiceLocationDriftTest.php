<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every registered service under src/Service sits in a Category directory.
 *
 * A service is `final class Name implements NameInterface`, with both files in
 * `src/Service/<Category>/` and the namespace
 * `Drupal\<module>\Service\<Category>`. "Interface first" is an ordering in
 * history no static check can see; what can be checked is where the class
 * lives and that it implements an interface a consumer can type against.
 *
 * Eight services sit directly in `src/Service/` with no Category directory;
 * they are ::EXEMPT because relocating them changes class names that each
 * site's compiled container holds, so it needs a cache rebuild in the same
 * step. Services implementing a shared interface (the AI and scheme
 * providers) are strategy implementations and pass.
 *
 * Value objects and static helpers under `src/Service/` that are not
 * registered as services are not graded.
 */
#[Group('apex')]
final class ServiceLocationDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees whose services are graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder'];

  /**
   * Services allowed outside a Category directory: path => reason.
   *
   * @var array<string, string>
   */
  private const EXEMPT = [
    'modules/apex/src/Service/RegionBlockStatusService.php' => self::MOVE,
    'modules/apex/src/Service/RegionValidatorService.php' => self::MOVE,
    'modules/apex/src/Service/ThemeDetectionService.php' => self::MOVE,
    'modules/apex/src/Service/RegionsProvider.php' => self::MOVE,
  ];

  /**
   * Why the exempt services have not been moved.
   */
  private const MOVE = 'Moving it renames a compiled service class; every '
    . 'site with the old container returns 500 until its cache is rebuilt '
    . '(measured on the 13 demo sites, 2026-09-25). Move it together with '
    . 'that rebuild.';

  /**
   * Every graded service is in a Category directory and has an interface.
   */
  public function testServicesLiveInACategoryAndImplementAnInterface(): void {
    $violations = [];
    $graded = 0;
    foreach ($this->serviceFiles() as $class => $path) {
      $relative = $this->relative($path);
      if (!str_contains($relative, '/src/Service/')) {
        continue;
      }
      $graded++;
      $source = (string) file_get_contents($path);
      foreach ($this->problems($relative, $source) as $problem) {
        $violations[] = $relative . '  ' . $problem . '  (' . $class . ')';
      }
    }

    self::assertGreaterThanOrEqual(
      150,
      $graded,
      "Only {$graded} services under src/Service were graded, against 186 "
      . 'when this was written. The services.yml walk or the PSR-4 mapping '
      . 'is broken.'
    );
    self::assertSame(
      [],
      $violations,
      sprintf(
        "%d service(s) break rules 4-5.\n\nA service is `final class Name "
        . "implements NameInterface` in src/Service/<Category>/. Put it in a "
        . "Category directory and give it an interface consumers can type "
        . "against.\n\n  %s",
        count($violations),
        implode("\n  ", $violations)
      )
    );
  }

  /**
   * Every exemption still names a registered service that still needs it.
   */
  public function testEveryExemptionIsStillNeeded(): void {
    $registered = array_map([$this, 'relative'], $this->serviceFiles());
    foreach (array_keys(self::EXEMPT) as $path) {
      self::assertContains(
        $path,
        $registered,
        "{$path} is no longer a registered service; delete its exemption."
      );
      self::assertSame(
        1,
        substr_count(explode('/src/Service/', $path)[1], '/') + 1,
        "{$path} is now in a Category directory; delete its exemption."
      );
    }
  }

  /**
   * The checker reports both defects and passes a conforming service.
   */
  public function testTheCheckerSeesBothDefects(): void {
    $good = "<?php\nfinal class Foo implements FooInterface {}\n";
    self::assertSame(
      [],
      $this->problems('m/src/Service/Cat/Foo.php', $good)
    );
    self::assertSame(
      ['no Category directory under src/Service'],
      $this->problems('m/src/Service/Foo.php', $good)
    );
    self::assertSame(
      ['implements no interface'],
      $this->problems(
        'm/src/Service/Cat/Foo.php',
        "<?php\nfinal class Foo {}\n"
      )
    );
    // A multi-line implements list still counts.
    self::assertSame(
      [],
      $this->problems(
        'm/src/Service/Cat/Foo.php',
        "<?php\nfinal class Foo implements\n  BarInterface,\n  Baz {}\n"
      )
    );
    // The known exemption is really discovered as a service.
    self::assertContains(
      'modules/apex/src/Service/ThemeDetectionService.php',
      array_map([$this, 'relative'], $this->serviceFiles())
    );
  }

  /**
   * Location and interface problems for one service file.
   *
   * @param string $relative
   *   Repository-relative path.
   * @param string $source
   *   The file's PHP source.
   *
   * @return list<string>
   *   Problems found; empty when it conforms or is exempt.
   */
  private function problems(string $relative, string $source): array {
    $problems = [];
    $afterService = explode('/src/Service/', $relative, 2)[1] ?? '';
    if (!str_contains($afterService, '/') && !isset(self::EXEMPT[$relative])) {
      $problems[] = 'no Category directory under src/Service';
    }
    if (!preg_match('/\bclass\s+\w+[^{]*\bimplements\b/s', $source)) {
      $problems[] = 'implements no interface';
    }

    return $problems;
  }

  /**
   * Registered service classes mapped to their files through PSR-4.
   *
   * @return array<string, string>
   *   Fully qualified class name => absolute path, for classes in the trees.
   */
  private function serviceFiles(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }

    $moduleDirs = [];
    $definitions = [];
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator(
          $this->root() . '/' . $tree,
          \FilesystemIterator::SKIP_DOTS
        )
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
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
    }

    $found = [];
    foreach ($definitions as $yml) {
      // Core's own service files use `!tagged_iterator`, so tags must parse.
      $services = Yaml::parseFile($yml, Yaml::PARSE_CUSTOM_TAGS)['services']
        ?? [];
      foreach ($services as $id => $definition) {
        if (!is_array($definition) || isset($definition['alias'])) {
          continue;
        }
        $class = $definition['class'] ?? (str_contains((string) $id, '\\')
          ? (string) $id : NULL);
        if (!is_string($class)
          || !preg_match(
            '/^Drupal\\\\(\w+)\\\\(.+)$/',
            ltrim($class, '\\'),
            $m
          )
          || !isset($moduleDirs[$m[1]])) {
          continue;
        }
        $path = $moduleDirs[$m[1]] . '/src/'
          . str_replace('\\', '/', $m[2]) . '.php';
        if (is_file($path)) {
          $found[ltrim($class, '\\')] = $path;
        }
      }
    }
    ksort($found);
    $cache = $found;

    return $found;
  }

  /**
   * A repository-relative path.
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
