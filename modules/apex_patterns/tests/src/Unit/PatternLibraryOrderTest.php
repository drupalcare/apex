<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Hook\PatternLibraryHooks;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Asset\LibraryDependencyResolver;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tier libraries of a family load in tier order, through core's resolver.
 *
 * WHY THIS TEST EXISTS. Plan "one style file per APEX pattern" 3.3 and 5.4:
 * the tier files keep today's cascade only if every lower tier of a family
 * loads before every higher tier on every page. That order comes from core's
 * `after:` handling (LibraryDependencyResolver::doProcessBeforeAfter(), core
 * 11.5.0), not from this module, so a test of the builder's output alone
 * cannot prove it. This test runs the real builder over the real css/ tree,
 * serves its output plus apex_patterns.libraries.yml through a discovery
 * stub, and orders each page set with core's real LibraryDependencyResolver
 * in the sequence of AssetResolver::getLibrariesToLoad() (core 11.5.0,
 * AssetResolver.php:132-149: resolve, sort, minimal subset, resolve).
 *
 * Core below 11.5 has no `after:` handling, so the builder lists the lower
 * tiers as dependencies there. Every case runs for both branches, with the
 * core version passed to the builder, so the result does not depend on the
 * core of the rig. The `after:` branch is ordered by core's own resolver, so
 * it is skipped on a rig below 11.5; the dependency branch runs everywhere.
 */
#[Group('apex_patterns')]
final class PatternLibraryOrderTest extends UnitTestCase {

  /**
   * The two branches of the builder, by the core version it is given.
   *
   * @return array<string, array{string, bool}>
   *   Per case: the version, and whether it needs core 11.5 to be ordered.
   */
  public static function coreBranches(): array {
    return [
      'below 11.5 (dependencies)' => ['11.3.0', FALSE],
      'from 11.5 (after)' => ['11.5.0', TRUE],
    ];
  }

  /**
   * Skips a branch the rig's own core cannot order.
   */
  private function requireCore(bool $needsAfter): void {
    if ($needsAfter && version_compare(\Drupal::VERSION, '11.5.0', '<')) {
      $this->markTestSkipped('The `after:` branch is ordered by core 11.5 or later.');
    }
  }

  /**
   * The module folder.
   */
  private function moduleDirectory(): string {
    // tests/src/Unit -> tests/src -> tests -> apex_patterns.
    return dirname(__DIR__, 3);
  }

  /**
   * Builds the generated libraries for a registry over a module folder.
   *
   * @param list<array<string, mixed>> $patterns
   *   The registry patterns.
   * @param string $moduleDirectory
   *   The module folder whose css/ tree is read.
   * @param string $coreVersion
   *   The core version the builder decides on.
   *
   * @return array<string, array<string, mixed>>
   *   The generated libraries, keyed by name.
   */
  private function build(array $patterns, string $moduleDirectory, string $coreVersion): array {
    $registry = $this->createStub(PatternRegistryInterface::class);
    $registry->method('patterns')->willReturn($patterns);
    return (new PatternLibraryHooks($registry, $moduleDirectory, $coreVersion))->libraryInfoBuild();
  }

  /**
   * Core's resolver over the declared plus generated libraries.
   *
   * @param array<string, array<string, mixed>> $definitions
   *   Every apex_patterns library, keyed by name.
   */
  private function resolver(array $definitions): LibraryDependencyResolver {
    $discovery = $this->createStub(LibraryDiscoveryInterface::class);
    $discovery->method('getLibraryByName')->willReturnCallback(
      static fn (string $extension, string $name): array|false => $extension === PatternLibraryHooks::EXTENSION && isset($definitions[$name])
        ? $definitions[$name]
        : FALSE,
    );
    return new LibraryDependencyResolver($discovery);
  }

  /**
   * The load order core gives one attached set.
   *
   * The same sequence as AssetResolver::getLibrariesToLoad() with nothing
   * already loaded (core 11.5.0, AssetResolver.php:132-149).
   *
   * @param \Drupal\Core\Asset\LibraryDependencyResolver $resolver
   *   Core's resolver.
   * @param list<string> $attached
   *   Attached libraries, with the extension prefix.
   *
   * @return list<string>
   *   The libraries in load order.
   */
  private function loadOrder(LibraryDependencyResolver $resolver, array $attached): array {
    $libraries = $resolver->getLibrariesWithDependencies($attached);
    sort($libraries);
    $minimum = $resolver->getMinimalRepresentativeSubset($libraries);
    return array_values($resolver->getLibrariesWithDependencies($minimum));
  }

  /**
   * The tier of a library of one family, or NULL when it is not the family's.
   *
   * Reads the tier from the name, the same source the builder reads from the
   * file name: `pb-sl-F` is 1, `pb-sl-F.tK` is K, `pb-sl-F--V` is 2 and
   * `pb-sl-F--V.tK` is K.
   */
  private function tier(string $library, string $global): ?int {
    $prefix = PatternLibraryHooks::EXTENSION . '/' . $global;
    if ($library === $prefix) {
      return 1;
    }
    if (preg_match('/^' . preg_quote($prefix, '/') . '(--[a-z0-9-]+)?(?:\.t(\d+))?$/', $library, $match) !== 1) {
      return NULL;
    }
    if (isset($match[2]) && $match[2] !== '') {
      return (int) $match[2];
    }
    return ($match[1] ?? '') !== '' ? 2 : NULL;
  }

  /**
   * Checks every page set of every family; returns the number of pair checks.
   *
   * Page sets per family, as the attach hook builds them (base, every family
   * tier, every tier of each variant shown): the family alone, each variant,
   * each pair of variants, all variants.
   *
   * @param array<string, array<string, mixed>> $generated
   *   The generated libraries.
   * @param array<string, array<string, mixed>> $declared
   *   The libraries apex_patterns.libraries.yml declares.
   *
   * @return int
   *   The number of ordered pairs compared.
   */
  private function assertTierOrder(array $generated, array $declared): int {
    $resolver = $this->resolver($generated + $declared);
    $base = PatternLibraryHooks::EXTENSION . '/' . PatternLibraryHooks::BASE_LIBRARY;

    // Per family: its family-tier libraries and, per variant, its libraries.
    $families = [];
    foreach (array_keys($generated) as $name) {
      $variant = explode('.t', $name, 2)[0];
      $global = explode('--', $variant, 2)[0];
      $families[$global]['family'] ??= isset($declared[$global]) ? [PatternLibraryHooks::EXTENSION . '/' . $global] : [];
      if ($variant === $global) {
        $families[$global]['family'][] = PatternLibraryHooks::EXTENSION . '/' . $name;
      }
      else {
        $families[$global]['variants'][$variant][] = PatternLibraryHooks::EXTENSION . '/' . $name;
      }
    }
    ksort($families);

    $checks = 0;
    foreach ($families as $global => $parts) {
      $variantSets = $parts['variants'] ?? [];
      ksort($variantSets);
      $names = array_keys($variantSets);
      $pages = [[]];
      foreach ($names as $index => $variant) {
        $pages[] = [$variant];
        foreach (array_slice($names, $index + 1) as $other) {
          $pages[] = [$variant, $other];
        }
      }
      if (count($names) > 2) {
        $pages[] = $names;
      }
      foreach ($pages as $shown) {
        $attached = array_merge([$base], $parts['family']);
        foreach ($shown as $variant) {
          $attached = array_merge($attached, $variantSets[$variant]);
        }
        $order = $this->loadOrder($resolver, array_values(array_unique($attached)));
        foreach ($attached as $library) {
          $this->assertContains($library, $order, "$global: $library was attached but not loaded.");
        }
        $tiers = [];
        foreach ($order as $library) {
          $tier = $this->tier($library, $global);
          if ($tier !== NULL) {
            $tiers[] = [$library, $tier];
          }
        }
        $page = $shown === [] ? $global : implode(' + ', $shown);
        foreach ($tiers as $i => [$earlier, $earlierTier]) {
          foreach (array_slice($tiers, $i + 1) as [$later, $laterTier]) {
            $this->assertLessThanOrEqual($laterTier, $earlierTier,
              "Page $page: $earlier (tier $earlierTier) loads before $later (tier $laterTier).");
            $checks++;
          }
        }
      }
    }
    return $checks;
  }

  /**
   * The real tree: every family's tiers load in order on every page set.
   */
  #[DataProvider('coreBranches')]
  public function testRealTreeLoadsTiersInOrder(string $coreVersion, bool $needsAfter): void {
    $this->requireCore($needsAfter);
    $registry = json_decode((string) file_get_contents($this->moduleDirectory() . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($registry);
    $declared = Yaml::decode((string) file_get_contents($this->moduleDirectory() . '/apex_patterns.libraries.yml'));
    $this->assertIsArray($declared);
    $generated = $this->build($registry['patterns'], $this->moduleDirectory(), $coreVersion);

    $checks = $this->assertTierOrder($generated, $declared);
    if ($generated !== []) {
      $this->assertGreaterThan(0, $checks, 'Generated libraries exist, so pairs must be compared.');
    }
    else {
      // No family is moved yet (PatternCssPerPatternDriftTest::NOT_YET_MOVED).
      $this->addToAssertionCount(1);
    }
  }

  /**
   * A fixture with tiers 1 to 6, a gap and two variants loads in order.
   *
   * Keeps the order check meaningful before any family is moved.
   */
  #[DataProvider('coreBranches')]
  public function testFixtureTiersLoadInOrder(string $coreVersion, bool $needsAfter): void {
    $this->requireCore($needsAfter);
    $root = sys_get_temp_dir() . '/apex-patterns-order-' . bin2hex(random_bytes(6));
    $files = [
      'css/pb-sl-cards.css',
      'css/pb-sl-cards.t5.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t4.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t6.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--trio.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--trio.t4.css',
    ];
    foreach ($files as $path) {
      if (!is_dir(dirname($root . '/' . $path))) {
        mkdir(dirname($root . '/' . $path), 0777, TRUE);
      }
      file_put_contents($root . '/' . $path, '');
    }
    try {
      $generated = $this->build([
        ['classes' => ['global' => 'pb-sl-cards', 'variant' => ['pb-sl-cards--spine']]],
        ['classes' => ['global' => 'pb-sl-cards', 'variant' => ['pb-sl-cards--trio']]],
      ], $root, $coreVersion);
      $declared = [
        PatternLibraryHooks::BASE_LIBRARY => ['css' => []],
        'pb-sl-cards' => [
          'css' => [],
          'dependencies' => [PatternLibraryHooks::EXTENSION . '/' . PatternLibraryHooks::BASE_LIBRARY],
        ],
      ];
      // Six generated: spine (tiers 2, 4, 6), trio (2, 4) and cards tier 5.
      // Cards tier 1 is declared in the YAML, not generated.
      $this->assertCount(6, $generated);
      $this->assertGreaterThan(0, $this->assertTierOrder($generated, $declared));
    }
    finally {
      foreach (array_reverse($files) as $path) {
        unlink($root . '/' . $path);
      }
      rmdir($root . '/css/patterns/pb-sl-cards');
      rmdir($root . '/css/patterns');
      rmdir($root . '/css');
      rmdir($root);
    }
  }

}
