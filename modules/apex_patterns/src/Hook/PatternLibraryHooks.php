<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Declares one style library per pattern variant, from the registry and disk.
 *
 * Every pattern family keeps its shared rules in `css/pb-sl-<family>.css`
 * (library `apex_patterns/pb-sl-<family>`, declared in the YAML). The rules of
 * one variant class live in `css/patterns/<global>/<variant>.css`, so a page
 * downloads only the variants it shows. Where today's cascade needs a shared
 * rule to come AFTER a variant rule it competes with, that rule sits in a
 * later tier file. Odd tiers (1, 3, 5, ...) hold family-wide rules, even
 * tiers (2, 4, 6, ...) one variant's rules. One edge rule covers every
 * generated library of tier k >= 2 in family F: it depends on
 * `pb-sl-<family>` (or on base when the family has no shared file), and
 * loads `after:` every existing library of F whose tier is lower than k,
 * except the one it depends on. No other edge exists, and edges point only
 * to lower tiers, so the graph cannot cycle (plan 3.3).
 *
 * An `after:` edge acts only when the other library is on the page
 * (LibraryDependencyResolver::doProcessBeforeAfter(), core 11.5.0), so nothing
 * extra is downloaded. Core below 11.5 has no `after:` handling (measured:
 * its LibraryDependencyResolver has no such key, core 11.3.23), so there the
 * same lower-tier libraries are listed in `dependencies` instead: they load
 * before the library, which gives the same order, and the page also downloads
 * the family's other variants. A CSS file weight is deprecated in 11.5.0, so
 * neither branch uses it.
 *
 * One source of truth: the variants come from data/patterns.json, the tiers
 * from the files present. Nothing is typed twice. The builder runs inside
 * library discovery, so it never asks library discovery anything.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternLibraryHooks {

  /**
   * The extension that owns the generated libraries.
   */
  public const EXTENSION = 'apex_patterns';

  /**
   * The library every family and variant ultimately depends on.
   */
  public const BASE_LIBRARY = 'pb-sl-base';

  /**
   * The folder, relative to the module, that holds the variant files.
   */
  public const VARIANT_DIRECTORY = 'css/patterns';

  /**
   * The highest tier the builder looks for. A guard against a runaway loop.
   *
   * The measured need is tier 6 (carousel-3d, plan 5.3); 9 leaves room
   * without a scan of the folder.
   */
  public const MAX_TIER = 9;

  /**
   * The first core version that honours the library `after:` key.
   */
  public const AFTER_MINIMUM_CORE = '11.5.0';

  /**
   * The module directory the CSS paths are resolved against.
   */
  private readonly string $moduleDirectory;

  /**
   * The core version that decides between `after:` and `dependencies`.
   */
  private readonly string $coreVersion;

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped pattern registry: which variant classes exist.
   * @param string|null $moduleDirectory
   *   Absolute module directory. NULL derives it from this file's location,
   *   which is what production uses; a test passes a temporary tree.
   * @param string $coreVersion
   *   The core version, such as `11.3.2`. The default is the running core's
   *   constant, which is what production uses; a test passes one to reach
   *   either branch.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    ?string $moduleDirectory = NULL,
    // A constant, not a service: the sniff cannot tell the two apart.
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    string $coreVersion = \Drupal::VERSION,
  ) {
    $this->moduleDirectory = $moduleDirectory ?? dirname(__DIR__, 2);
    $this->coreVersion = $coreVersion;
  }

  /**
   * The file of a family tier, relative to the module.
   *
   * @param string $global
   *   The family's global class, such as `pb-sl-cards`.
   * @param int $tier
   *   The tier: 1 for the shared file, or an odd tier from 3.
   */
  public static function familyFile(string $global, int $tier): string {
    return 'css/' . $global . ($tier === 1 ? '' : '.t' . $tier) . '.css';
  }

  /**
   * The file of a variant tier, relative to the module.
   *
   * @param string $global
   *   The family's global class.
   * @param string $variant
   *   The variant class, such as `pb-sl-cards--spine`.
   * @param int $tier
   *   The tier: 2 for the variant's own file, or an even tier from 4.
   */
  public static function variantFile(string $global, string $variant, int $tier): string {
    return self::VARIANT_DIRECTORY . '/' . $global . '/' . $variant . ($tier === 2 ? '' : '.t' . $tier) . '.css';
  }

  /**
   * The library name of a family tier (without the extension prefix).
   */
  public static function familyLibrary(string $global, int $tier): string {
    return $global . ($tier === 1 ? '' : '.t' . $tier);
  }

  /**
   * The library name of a variant tier (without the extension prefix).
   */
  public static function variantLibrary(string $variant, int $tier): string {
    return $variant . ($tier === 2 ? '' : '.t' . $tier);
  }

  /**
   * Implements hook_library_info_build().
   *
   * @return array<string, array<string, mixed>>
   *   The generated libraries, keyed by name.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    // Family global class => its variant classes. A family with no variant
    // is kept, so its later family tiers are still declared.
    $families = [];
    foreach ($this->registry->patterns() as $pattern) {
      $global = $pattern['classes']['global'] ?? NULL;
      $variants = $pattern['classes']['variant'] ?? [];
      if (!is_string($global) || !is_array($variants)) {
        continue;
      }
      $families[$global] ??= [];
      foreach (array_filter($variants, 'is_string') as $variant) {
        $families[$global][$variant] = TRUE;
      }
    }
    ksort($families);

    $libraries = [];
    foreach (array_keys($families) as $global) {
      $variants = array_keys($families[$global]);
      sort($variants);
      $libraries += $this->familyLibraries($global, $variants);
    }
    return $libraries;
  }

  /**
   * Builds every generated library of one family.
   *
   * @param string $global
   *   The family's global class.
   * @param list<string> $variants
   *   The family's variant classes, sorted.
   *
   * @return array<string, array<string, mixed>>
   *   The family's generated libraries.
   */
  private function familyLibraries(string $global, array $variants): array {
    $familyRoot = $this->exists(self::familyFile($global, 1))
      ? self::EXTENSION . '/' . self::familyLibrary($global, 1)
      : self::EXTENSION . '/' . self::BASE_LIBRARY;

    // Every existing library of the family from tier 2 up, with its file and
    // tier. A missing tier is a gap, not an end: the next one may exist.
    $found = [];
    foreach ($variants as $variant) {
      for ($tier = 2; $tier <= self::MAX_TIER; $tier += 2) {
        $file = self::variantFile($global, $variant, $tier);
        if ($this->exists($file)) {
          $found[self::variantLibrary($variant, $tier)] = [$file, $tier];
        }
      }
    }
    for ($tier = 3; $tier <= self::MAX_TIER; $tier += 2) {
      $file = self::familyFile($global, $tier);
      if ($this->exists($file)) {
        $found[self::familyLibrary($global, $tier)] = [$file, $tier];
      }
    }

    // The one edge rule: depend on the family root, load after every library
    // of the family on a lower tier (tier 1 is the root, already a
    // dependency).
    $libraries = [];
    foreach ($found as $name => [$file, $tier]) {
      $library = $this->library($file, [$familyRoot]);
      $after = [];
      foreach ($found as $other => [, $otherTier]) {
        if ($otherTier < $tier) {
          $after[] = self::EXTENSION . '/' . $other;
        }
      }
      if ($after !== []) {
        sort($after);
        if (version_compare($this->coreVersion, self::AFTER_MINIMUM_CORE, '>=')) {
          $library['after'] = $after;
        }
        else {
          // No `after:` below core 11.5: a dependency loads first as well.
          $library['dependencies'] = array_merge($library['dependencies'], $after);
        }
      }
      $libraries[$name] = $library;
    }
    ksort($libraries);

    return $libraries;
  }

  /**
   * One library holding one component style sheet.
   *
   * @param string $file
   *   The style sheet, relative to the module.
   * @param list<string> $dependencies
   *   The libraries it depends on.
   *
   * @return array<string, mixed>
   *   The library definition.
   */
  private function library(string $file, array $dependencies): array {
    return [
      'css' => ['component' => [$file => []]],
      'dependencies' => $dependencies,
    ];
  }

  /**
   * Whether a module-relative file exists.
   */
  private function exists(string $relative): bool {
    return is_file($this->moduleDirectory . '/' . $relative);
  }

}
