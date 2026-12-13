<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Hook\PatternLibraryHooks;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * The generated per-variant libraries and their load order.
 *
 * WHY THIS TEST EXISTS. A variant file whose library is missing loads nowhere,
 * and a later-tier library without its `after:` key loads in graph order, which
 * can put a family rule BEFORE the variant rule it must beat (plan "one style
 * file per APEX pattern" 5.3). Both fail silently: the page renders, with the
 * wrong cascade. The edges follow one rule (plan 3.3): every generated library
 * depends on its family root only and loads after every existing lower-tier
 * library of its family, nothing else. The registry is a stub and the CSS
 * tree a temporary folder, so each case names exactly the files it has.
 */
#[Group('apex_patterns')]
final class PatternLibraryHooksTest extends UnitTestCase {

  use SourceTreeWalkerTrait;

  /**
   * The temporary module folder.
   */
  private string $moduleRoot;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->moduleRoot = sys_get_temp_dir() . '/apex-patterns-libs-' . bin2hex(random_bytes(6));
    mkdir($this->moduleRoot . '/css/patterns', 0777, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $walker = self::sourceTreeWalker($this->moduleRoot, NULL, \RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walker as $item) {
      $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($this->moduleRoot);
    parent::tearDown();
  }

  /**
   * Writes empty CSS files, module-relative.
   */
  private function files(string ...$relative): void {
    foreach ($relative as $path) {
      $full = $this->moduleRoot . '/' . $path;
      if (!is_dir(dirname($full))) {
        mkdir(dirname($full), 0777, TRUE);
      }
      file_put_contents($full, '');
    }
  }

  /**
   * Runs the builder over a registry holding the given patterns.
   *
   * @param array<string, list<string>> $patterns
   *   Variant classes per global class; a nested list is one pattern.
   * @param string $coreVersion
   *   The core version the builder decides on; 11.5.0 by default.
   *
   * @return array<string, array<string, mixed>>
   *   The built libraries.
   */
  private function build(array $patterns, string $coreVersion = '11.5.0'): array {
    $list = [];
    foreach ($patterns as $global => $variantSets) {
      foreach ($variantSets as $variants) {
        $list['p' . count($list)] = ['classes' => ['global' => $global, 'variant' => (array) $variants]];
      }
    }
    $registry = $this->createStub(PatternRegistryInterface::class);
    $registry->method('patterns')->willReturn($list);
    return (new PatternLibraryHooks($registry, $this->moduleRoot, $coreVersion))->libraryInfoBuild();
  }

  /**
   * A variant with a file gets a component library depending on its family.
   */
  public function testVariantLibraryDependsOnItsFamily(): void {
    $this->files('css/pb-sl-cards.css', 'css/patterns/pb-sl-cards/pb-sl-cards--spine.css');
    $libraries = $this->build(['pb-sl-cards' => [['pb-sl-cards--spine'], ['pb-sl-cards--trio']]]);

    $this->assertSame(['pb-sl-cards--spine'], array_keys($libraries),
      'No library for trio, which has no file (D5); none for the family, which the YAML declares.');
    $this->assertSame(
      ['component' => ['css/patterns/pb-sl-cards/pb-sl-cards--spine.css' => []]],
      $libraries['pb-sl-cards--spine']['css'],
    );
    $this->assertSame(['apex_patterns/pb-sl-cards'], $libraries['pb-sl-cards--spine']['dependencies']);
    $this->assertArrayNotHasKey('after', $libraries['pb-sl-cards--spine']);
  }

  /**
   * A family with no shared file hangs its variants on base.
   */
  public function testVariantOfFamilyWithoutSharedFileDependsOnBase(): void {
    $this->files('css/patterns/pb-sl-alert/pb-sl-alert--bulletin.css');
    $libraries = $this->build(['pb-sl-alert' => [['pb-sl-alert--bulletin']]]);
    $this->assertSame(['apex_patterns/pb-sl-base'], $libraries['pb-sl-alert--bulletin']['dependencies']);
  }

  /**
   * A file whose class is not in the registry gets no library.
   */
  public function testFileWithoutRegistryClassGetsNoLibrary(): void {
    $this->files('css/pb-sl-cards.css', 'css/patterns/pb-sl-cards/pb-sl-cards--ghost.css');
    $this->assertSame([], $this->build(['pb-sl-cards' => [['pb-sl-cards--spine']]]));
  }

  /**
   * Every generated library follows the one edge rule, over tiers 1 to 6.
   */
  public function testUniformEdgeRule(): void {
    $this->files(
      'css/pb-sl-cards.css',
      'css/pb-sl-cards.t3.css',
      'css/pb-sl-cards.t5.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t4.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t6.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--trio.css',
      // Another family: no edge may cross into it.
      'css/pb-sl-tabs.css',
      'css/pb-sl-tabs.t3.css',
      'css/patterns/pb-sl-tabs/pb-sl-tabs--icon.css',
    );
    $libraries = $this->build([
      'pb-sl-cards' => [['pb-sl-cards--spine'], ['pb-sl-cards--trio']],
      'pb-sl-tabs' => [['pb-sl-tabs--icon']],
    ]);

    $root = ['apex_patterns/pb-sl-cards'];
    $expected = [
      'pb-sl-cards--spine' => NULL,
      'pb-sl-cards--spine.t4' => [
        'apex_patterns/pb-sl-cards--spine',
        'apex_patterns/pb-sl-cards--trio',
        'apex_patterns/pb-sl-cards.t3',
      ],
      'pb-sl-cards--spine.t6' => [
        'apex_patterns/pb-sl-cards--spine',
        'apex_patterns/pb-sl-cards--spine.t4',
        'apex_patterns/pb-sl-cards--trio',
        'apex_patterns/pb-sl-cards.t3',
        'apex_patterns/pb-sl-cards.t5',
      ],
      'pb-sl-cards--trio' => NULL,
      'pb-sl-cards.t3' => ['apex_patterns/pb-sl-cards--spine', 'apex_patterns/pb-sl-cards--trio'],
      'pb-sl-cards.t5' => [
        'apex_patterns/pb-sl-cards--spine',
        'apex_patterns/pb-sl-cards--spine.t4',
        'apex_patterns/pb-sl-cards--trio',
        'apex_patterns/pb-sl-cards.t3',
      ],
    ];
    foreach ($expected as $name => $after) {
      $this->assertArrayHasKey($name, $libraries);
      $this->assertSame($root, $libraries[$name]['dependencies'], "$name: depends on the family root only.");
      if ($after === NULL) {
        $this->assertArrayNotHasKey('after', $libraries[$name], "$name: tier 2 has no lower generated tier.");
      }
      else {
        $this->assertSame($after, $libraries[$name]['after'], "$name: after every lower-tier library of the family.");
      }
    }

    $this->assertSame(['apex_patterns/pb-sl-tabs'], $libraries['pb-sl-tabs.t3']['dependencies']);
    $this->assertSame(['apex_patterns/pb-sl-tabs--icon'], $libraries['pb-sl-tabs.t3']['after']);
    foreach ($libraries as $name => $library) {
      $family = str_starts_with($name, 'pb-sl-tabs') ? 'pb-sl-tabs' : 'pb-sl-cards';
      foreach (array_merge($library['dependencies'], $library['after'] ?? []) as $edge) {
        $this->assertStringStartsWith('apex_patterns/' . $family, $edge, "$name: no edge to another family.");
      }
      $this->assertSame(['component'], array_keys($library['css']), "$name: CSS must stay in the component group.");
      foreach ($library['css']['component'] as $file => $options) {
        $this->assertSame([], $options, "$name: no weight or other option on $file.");
      }
    }
  }

  /**
   * A missing tier is a gap: the tiers above it are still built.
   */
  public function testTierAboveGapIsBuilt(): void {
    $this->files(
      'css/pb-sl-cards.css',
      'css/pb-sl-cards.t5.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t4.css',
    );
    $libraries = $this->build(['pb-sl-cards' => [['pb-sl-cards--spine']]]);

    $this->assertSame(['pb-sl-cards--spine.t4', 'pb-sl-cards.t5'], array_keys($libraries));
    $this->assertSame(['apex_patterns/pb-sl-cards'], $libraries['pb-sl-cards--spine.t4']['dependencies']);
    $this->assertArrayNotHasKey('after', $libraries['pb-sl-cards--spine.t4']);
    $this->assertSame(['apex_patterns/pb-sl-cards--spine.t4'], $libraries['pb-sl-cards.t5']['after']);
  }

  /**
   * Below core 11.5 the lower tiers are dependencies, never an `after:` key.
   *
   * Core 11.3 and 11.4 ignore `after:` (measured, 11.3.23), so the same
   * libraries are listed in `dependencies`, after the family root.
   */
  public function testBelowCore115ListsLowerTiersAsDependencies(): void {
    $this->files(
      'css/pb-sl-cards.css',
      'css/pb-sl-cards.t5.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.css',
      'css/patterns/pb-sl-cards/pb-sl-cards--spine.t4.css',
    );
    foreach (['11.3.0', '11.4.9', '11.4.9-dev'] as $version) {
      $libraries = $this->build(['pb-sl-cards' => [['pb-sl-cards--spine']]], $version);

      foreach ($libraries as $name => $library) {
        $this->assertArrayNotHasKey('after', $library, "$name on $version.");
      }
      $this->assertSame(['apex_patterns/pb-sl-cards'], $libraries['pb-sl-cards--spine']['dependencies']);
      $this->assertSame(
        ['apex_patterns/pb-sl-cards', 'apex_patterns/pb-sl-cards--spine'],
        $libraries['pb-sl-cards--spine.t4']['dependencies'],
      );
      $this->assertSame(
        ['apex_patterns/pb-sl-cards', 'apex_patterns/pb-sl-cards--spine', 'apex_patterns/pb-sl-cards--spine.t4'],
        $libraries['pb-sl-cards.t5']['dependencies'],
      );
    }
  }

  /**
   * From core 11.5.0 up, including a 12 core, the `after:` key is used.
   */
  public function testFromCore115UsesAfterKey(): void {
    $this->files('css/pb-sl-cards.css', 'css/patterns/pb-sl-cards/pb-sl-cards--spine.css', 'css/pb-sl-cards.t3.css');
    foreach (['11.5.0', '11.5.1', '12.0.0'] as $version) {
      $libraries = $this->build(['pb-sl-cards' => [['pb-sl-cards--spine']]], $version);

      $this->assertSame(['apex_patterns/pb-sl-cards'], $libraries['pb-sl-cards.t3']['dependencies'], $version);
      $this->assertSame(['apex_patterns/pb-sl-cards--spine'], $libraries['pb-sl-cards.t3']['after'], $version);
    }
  }

  /**
   * A family without a tier-1 file hangs every tier on base.
   */
  public function testTiersOfFamilyWithoutSharedFileDependOnBase(): void {
    $this->files(
      'css/pb-sl-alert.t3.css',
      'css/patterns/pb-sl-alert/pb-sl-alert--bulletin.css',
    );
    $libraries = $this->build(['pb-sl-alert' => [['pb-sl-alert--bulletin']]]);
    $this->assertSame(['apex_patterns/pb-sl-base'], $libraries['pb-sl-alert.t3']['dependencies']);
    $this->assertSame(['apex_patterns/pb-sl-alert--bulletin'], $libraries['pb-sl-alert.t3']['after'],
      'Base is the dependency, never an after: entry.');
  }

  /**
   * A two-class pattern gets no partner edge between its variants.
   *
   * Plan 3.3 and 11: the placement lifts a competing two-class rule to a
   * higher tier, so tier 2 libraries never point at each other.
   */
  public function testTwoClassPatternHasNoPartnerEdge(): void {
    $this->files(
      'css/pb-sl-tabs.css',
      'css/patterns/pb-sl-tabs/pb-sl-tabs--icon.css',
      'css/patterns/pb-sl-tabs/pb-sl-tabs--vertical.css',
    );
    $libraries = $this->build(['pb-sl-tabs' => [['pb-sl-tabs--vertical', 'pb-sl-tabs--icon']]]);
    $this->assertArrayNotHasKey('after', $libraries['pb-sl-tabs--vertical']);
    $this->assertArrayNotHasKey('after', $libraries['pb-sl-tabs--icon']);
  }

}
