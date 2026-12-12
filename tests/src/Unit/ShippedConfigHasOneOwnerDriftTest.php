<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No config object is shipped by two extensions.
 *
 * Two copies of one config object (for example `core.date_format.apex_date_l`
 * shipped by both `apex_typography/config/optional/` and
 * `apex_theme/config/optional/`) are a silent duplication even when
 * byte-identical: `ConfigInstaller` writes whichever extension installs first
 * and skips the second, so the files can drift and the site shows one
 * depending on install order.
 *
 * Keyed by config object file name (the id plus `.yml`), which is what Drupal
 * collides on, in both `config/install` and `config/optional` since an object
 * shipped as install in one extension and optional in another collides too.
 *
 * @see \Drupal\Tests\apex\Unit\ShippedConfigCleanlinessDriftTest
 */
#[Group('apex')]
final class ShippedConfigHasOneOwnerDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees whose extensions ship config, relative to the repository root.
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Where config directories sit, relative to a tree, as glob patterns.
   *
   * `%s` is the tree. Three shapes exist in this repository: a suite parent's
   * own config, its sub-modules' config, and a theme's config -- the last
   * being why `themes` needs the single-star form the parents do not use.
   */
  private const SHAPES = [
    '%s/config/%s/*.yml',
    '%s/modules/*/config/%s/*.yml',
    '%s/*/config/%s/*.yml',
    '%s/*/*/config/%s/*.yml',
  ];

  /**
   * Files this project genuinely ships, used to prove the scan can see them.
   *
   * One per shape, since a single suite-parent control cannot show that a
   * whole layer is missing.
   */
  private const KNOWN_PRESENT = [
    // Suite parent's own config.
    'apex.regions.yml' => 'modules/apex/config/install/apex.regions.yml',
    // A sub-module.
    'apex_ai_gateway.settings.yml' =>
      'modules/apex/modules/apex_ai_gateway/config/install/apex_ai_gateway.settings.yml',
    // A theme.
    'block.block.apex_theme_content.yml' =>
      'themes/apex_theme/config/optional/block.block.apex_theme_content.yml',
    // The starter subtheme nested inside apex_theme.
    'apex_theme_subtheme.settings.yml' =>
      'themes/apex_theme/apex_theme_subtheme/config/install/'
        . 'apex_theme_subtheme.settings.yml',
  ];

  /**
   * Every shipped config object is shipped by exactly one extension.
   */
  public function testNoConfigObjectHasTwoOwners(): void {
    $owners = $this->owners();

    $collisions = array_filter(
      $owners,
      static fn(array $paths): bool => count($paths) > 1,
    );
    ksort($collisions);

    $lines = [];
    foreach ($collisions as $id => $paths) {
      sort($paths);
      $lines[] = $id . ' <- ' . implode(', ', $paths);
    }

    self::assertSame([], $lines, sprintf(
      "%d config object(s) are shipped by more than one extension. Two "
      . "independently editable copies of one fact is the duplication itself: "
      . "ConfigInstaller writes whichever extension installs first and "
      . "silently skips the rest, so the copies can drift and the site shows "
      . "one of them with no indication the other exists. Give the object ONE "
      . "owner and delete the others.\n  %s",
      count($lines),
      implode("\n  ", $lines),
    ));
  }

  /**
   * The scan finds a file that is known to be present.
   *
   * A broken path or renamed tree yields an empty scan, which cannot produce
   * a collision.
   */
  public function testTheScanFindsAFileThatIsKnownToBePresent(): void {
    $owners = $this->owners();

    foreach (self::KNOWN_PRESENT as $file => $where) {
      self::assertArrayHasKey($file, $owners, sprintf(
        'The scan did not find %s, which this project ships at %s. A whole '
        . 'layer of the tree is therefore invisible to it, and every '
        . 'assertion in this file proves nothing for that layer. Check '
        . 'self::SHAPES against the repository layout.',
        $file,
        $where,
      ));
    }

    self::assertGreaterThan(500, count($owners), sprintf(
      'The scan found only %d config object(s) across %s. This project ships '
      . 'well over 500, so the scan is not reaching most of the tree.',
      count($owners),
      implode(', ', self::TREES),
    ));
  }

  /**
   * Every shipped config file, keyed by config object id.
   *
   * @return array<string, array<int, string>>
   *   File name (the config id plus `.yml`) => repo-relative paths shipping it.
   */
  private function owners(): array {
    $root = self::requireMonorepoRoot();
    $owners = [];

    foreach (self::TREES as $tree) {
      foreach (['install', 'optional'] as $kind) {
        foreach (self::SHAPES as $shape) {
          $pattern = $root . '/' . sprintf($shape, $tree, $kind);
          foreach (glob($pattern) ?: [] as $file) {
            $relative = str_replace($root . '/', '', $file);
            if (!in_array($relative, $owners[basename($file)] ?? [], TRUE)) {
              $owners[basename($file)][] = $relative;
            }
          }
        }
      }
    }

    return $owners;
  }

}
