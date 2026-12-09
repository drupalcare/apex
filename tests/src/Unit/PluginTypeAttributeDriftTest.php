<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A plugin type this suite defines must ship an Attribute class.
 *
 * Drupal 12 removes support for plugin types whose manager provides no
 * Attribute class (drupal.org/node/3522776). Annotations on plugin
 * implementations are a separate, later deadline (they survive for BC until
 * D13, drupal.org/project/drupal/issues/3396165), so the two are tested
 * separately.
 *
 * The population is currently empty: APEX defines no plugin manager (its
 * extension point is the tagged service `apex.feature_provider`) and no plugin
 * implementation uses annotations. A scan over an empty set passes while
 * measuring nothing, so the detector is a pure function exercised against
 * synthetic known-positive and known-negative inputs, which fail if it stops
 * detecting whatever the trees contain.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class PluginTypeAttributeDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The trees this suite owns, relative to the repository root.
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path to the repository root.
   */
  private static function root(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Whether a file declares a plugin manager.
   *
   * @param string $php
   *   The file contents.
   *
   * @return bool
   *   TRUE when the class extends Drupal's DefaultPluginManager.
   */
  private static function isPluginManager(string $php): bool {
    return (bool) preg_match('/extends\s+DefaultPluginManager\b/', $php);
  }

  /**
   * Whether a plugin manager names an Attribute class.
   *
   * The attribute is passed to `parent::__construct()` as an FQCN, so the
   * marker is the `\Attribute\` namespace segment. An annotation-only manager
   * carries `\Annotation\` there instead.
   *
   * @param string $php
   *   The file contents.
   *
   * @return bool
   *   TRUE when an Attribute class is referenced.
   */
  private static function namesAnAttributeClass(string $php): bool {
    return str_contains($php, '\\Attribute\\');
  }

  /**
   * Every PHP file in the owned trees.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private static function phpFiles(): array {
    $found = [];
    foreach (self::TREES as $tree) {
      $dir = self::root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($it as $file) {
        $path = (string) $file;
        if (!str_ends_with($path, '.php')) {
          continue;
        }
        if (str_contains($path, '/node_modules/') || str_contains($path, '/vendor/')) {
          continue;
        }
        $found[] = $path;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * CONTROL: the detector flags an annotation-only manager.
   *
   * Without this, the real assertion below is a loop over an empty list that
   * reports success. This control fails the moment the detector stops
   * detecting, regardless of what the trees hold.
   */
  public function testTheDetectorFlagsAnAnnotationOnlyManager(): void {
    $annotationOnly = <<<'SRC'
    <?php
    final class ThingManager extends DefaultPluginManager {
      public function __construct() {
        parent::__construct('Plugin/Thing', $ns, $mh,
          'Drupal\thing\ThingInterface',
          'Drupal\thing\Annotation\Thing');
      }
    }
    SRC;

    $this->assertTrue(self::isPluginManager($annotationOnly),
      'The detector no longer recognizes a plugin manager at all, so every '
      . 'assertion in this file now passes on an empty set.',
    );
    $this->assertFalse(self::namesAnAttributeClass($annotationOnly),
      'The detector accepts an annotation-only manager as compliant, so it '
      . 'would not catch the one thing Drupal 12 removes.',
    );
  }

  /**
   * CONTROL: the detector accepts a manager that does ship an Attribute.
   *
   * The negative control's partner. A detector that flagged everything would
   * pass the test above and still be useless.
   */
  public function testTheDetectorAcceptsAnAttributeManager(): void {
    $withAttribute = <<<'SRC'
    <?php
    final class ThingManager extends DefaultPluginManager {
      public function __construct() {
        parent::__construct('Plugin/Thing', $ns, $mh,
          'Drupal\thing\ThingInterface',
          'Drupal\thing\Attribute\Thing');
      }
    }
    SRC;

    $this->assertTrue(self::isPluginManager($withAttribute));
    $this->assertTrue(self::namesAnAttributeClass($withAttribute),
      'A compliant manager is being reported as non-compliant, which would '
      . 'make this test fail the moment APEX legitimately adds a plugin type.',
    );
  }

  /**
   * CONTROL: the walk reaches real files.
   *
   * An empty file list would make both real assertions vacuous.
   */
  public function testTheWalkReachesTheTrees(): void {
    $files = self::phpFiles();

    $this->assertGreaterThan(500, count($files), sprintf(
      'Only %d PHP files were found across %s. The walk is broken or a tree '
      . 'moved, and both assertions below would pass on nothing.',
      count($files),
      implode(', ', self::TREES),
    ));
  }

  /**
   * D12: no plugin manager without an Attribute class.
   *
   * Today APEX defines none. This fails the day one is added the old way.
   */
  public function testEveryPluginManagerShipsAnAttributeClass(): void {
    $offenders = [];
    foreach (self::phpFiles() as $path) {
      $php = (string) file_get_contents($path);
      if (!self::isPluginManager($php)) {
        continue;
      }
      if (!self::namesAnAttributeClass($php)) {
        $offenders[] = str_replace(self::root() . '/', '', $path);
      }
    }

    $this->assertSame([], $offenders, sprintf(
      "These plugin managers name no Attribute class:\n  %s\n"
      . 'Drupal 12.0 removed support for plugin types that do not provide '
      . 'one (drupal.org/node/3522776), so the plugin type will not be '
      . 'discovered at all. Add src/Attribute/<Name>.php and pass its FQCN '
      . 'to parent::__construct().',
      implode("\n  ", $offenders),
    ));
  }

  /**
   * D13: no plugin implementation still using an annotation docblock.
   *
   * Not yet fatal — annotations on implementations are supported for BC until
   * Drupal 13 — so this is the early-warning half, kept separate from the D12
   * assertion above on purpose.
   */
  public function testNoPluginImplementationUsesAnAnnotation(): void {
    $offenders = [];
    foreach (self::phpFiles() as $path) {
      if (!str_contains($path, '/Plugin/')) {
        continue;
      }
      $php = (string) file_get_contents($path);
      if (preg_match('/^\s*\*\s*@([A-Z][A-Za-z0-9_]*)\s*\(/m', $php, $m)) {
        $offenders[] = str_replace(self::root() . '/', '', $path)
          . ' (@' . $m[1] . ')';
      }
    }

    $this->assertSame([], $offenders, sprintf(
      "These plugins still use annotation docblocks:\n  %s\n"
      . 'Supported until Drupal 13, then removed. Convert to a PHP attribute.',
      implode("\n  ", $offenders),
    ));
  }

}
