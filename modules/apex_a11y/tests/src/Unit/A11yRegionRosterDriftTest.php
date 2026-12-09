<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the region ids this module hardcodes against the region registry.
 *
 * Region ids, labels and selectors are owned by
 * `modules/apex/config/install/apex.regions.yml` via
 * `RegionsProviderInterface`; a module that lists regions must equal its
 * output. This module hardcodes six ids in `ThemeSettingsSubscriber`: the keys
 * of the standalone-landmark and nav-label maps (`hero`, `highlight`,
 * `nav_primary`, `nav_footer`, `nav_offcanvas`) and the explicit
 * `'region' => '...'` entries of the skip-link map. Template variable names
 * and `ApexFormLocation` cases are not region ids, and render-array children
 * such as `'content'` must not be picked up by pattern.
 *
 * Nothing fails at runtime when the registry and this module disagree: block
 * placement resolves against the theme's own region list, so this test is the
 * only thing that reports it. The roster is restated here as the independent
 * second source, because a test that derives its expectation from the file it
 * guards cannot fail when that file changes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
final class A11yRegionRosterDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Every region id this module names, from its settings subscriber.
   *
   * @var list<string>
   */
  private const REGIONS_THIS_MODULE_NAMES = [
    // Array keys of the standalone-landmark map.
    'hero',
    'highlight',
    // Array keys of the nav aria-label map.
    'nav_primary',
    'nav_footer',
    'nav_offcanvas',
    // Explicit 'region' entries of the skip-link map.
    'main_container',
  ];

  /**
   * Every region this module names exists in the registry.
   */
  public function testEveryRegionThisModuleNamesExists(): void {
    $registry = $this->registryRegions();

    // Control: a registry that parsed to nothing would make the diff below
    // vacuously empty.
    self::assertNotEmpty($registry, 'apex.regions.yml declares no regions.');
    self::assertContains('hero', $registry, sprintf(
      'The registry parse did not find "hero", which is known to be there '
      . '(apex.regions.yml). The parse is broken, so the comparison below is '
      . 'meaningless rather than green. Parsed %d regions.',
      count($registry),
    ));

    $missing = array_values(array_diff(
      self::REGIONS_THIS_MODULE_NAMES,
      $registry,
    ));
    self::assertSame([], $missing, sprintf(
      'apex_a11y builds settings for regions the registry does not declare: '
      . '%s. Nothing fails at runtime when these disagree — measured, by '
      . 'renaming a region and watching both Functional classes stay green — '
      . 'so this test is the only thing that reports it.',
      implode(', ', $missing),
    ));
  }

  /**
   * The constant equals what the module's source actually names.
   *
   * Without this the pin is one-directional: the test above diffs a
   * hand-written constant against the registry, so it catches a registry
   * rename but not a module that starts naming a region that does not exist.
   *
   * The module side is derived from the source: the top-level keys of the two
   * literal region maps plus every explicit `'region' => '...'`. Intersecting
   * all quoted strings with the registry ids would wrongly pick up the
   * render-array child `'content'`, which is also a real region id.
   */
  public function testTheConstantMatchesWhatTheSourceNames(): void {
    $file = $this->apexModuleRoot()
      . '/modules/apex_a11y/src/EventSubscriber/ThemeSettingsSubscriber.php';
    self::assertFileExists($file);
    $source = (string) file_get_contents($file);

    $named = [];
    foreach (['$regions = [', '$navRegions = ['] as $opener) {
      foreach ($this->topLevelKeys($source, $opener) as $key) {
        $named[] = $key;
      }
    }
    preg_match_all("/'region' => '([a-z_]+)'/", $source, $matches);
    foreach ($matches[1] as $key) {
      $named[] = $key;
    }

    $named = array_values(array_unique($named));
    sort($named);
    $expected = self::REGIONS_THIS_MODULE_NAMES;
    sort($expected);

    // The control: the scan must find a key it is known to contain, or an
    // empty result would compare nothing against nothing.
    self::assertContains('hero', $named, sprintf(
      'The source scan did not find "hero", which is a top-level key of the '
      . 'standalone map. The scan is broken, so the comparison below is '
      . 'meaningless rather than green. Found: %s.',
      implode(', ', $named) ?: 'nothing',
    ));

    self::assertSame($expected, $named, sprintf(
      'The module names region ids this roster does not list, or lists ids '
      . 'it no longer names. Source only: %s. Constant only: %s.',
      implode(', ', array_diff($named, $expected)) ?: 'none',
      implode(', ', array_diff($expected, $named)) ?: 'none',
    ));
  }

  /**
   * Top-level array keys of a bracketed literal opened by `$opener`.
   *
   * @param string $source
   *   The PHP source.
   * @param string $opener
   *   The assignment that opens the literal, e.g. `$regions = [`.
   *
   * @return list<string>
   *   The keys at depth 1.
   */
  private function topLevelKeys(string $source, string $opener): array {
    $start = strpos($source, $opener);
    if ($start === FALSE) {
      self::fail(sprintf(
        'The settings subscriber no longer contains "%s". This scan would '
        . 'otherwise silently contribute no keys.',
        $opener,
      ));
    }

    $i = $start + strlen($opener);
    $depth = 1;
    $keys = [];
    $length = strlen($source);

    while ($i < $length && $depth > 0) {
      $character = $source[$i];
      if ($character === '[') {
        $depth++;
      }
      elseif ($character === ']') {
        $depth--;
      }
      elseif ($depth === 1 && $character === "'") {
        $close = strpos($source, "'", $i + 1);
        if ($close === FALSE) {
          break;
        }
        $key = substr($source, $i + 1, $close - $i - 1);
        $after = ltrim(substr($source, $close + 1, 4));
        if (str_starts_with($after, '=>') && preg_match('/^[a-z_]+$/', $key)) {
          $keys[] = $key;
        }
        $i = $close;
      }
      $i++;
    }

    return $keys;
  }

  /**
   * Absolute path to the parent `apex` module.
   *
   * Resolved by MonorepoRootTrait rather than by counting `dirname()`
   * levels, whose correct depth differs per consumer; outside the monorepo
   * the test skips.
   *
   * @return string
   *   Absolute path to modules/apex.
   */
  private function apexModuleRoot(): string {
    return self::requireMonorepoRoot() . '/modules/apex';
  }

  /**
   * The region ids the registry declares.
   *
   * @return list<string>
   *   Region machine names.
   */
  private function registryRegions(): array {
    $file = $this->apexModuleRoot()
      . '/config/install/apex.regions.yml';
    self::assertFileExists($file, sprintf(
      'The region registry is not at %s. A moved path would otherwise make '
      . 'every assertion here pass by comparing against nothing.',
      $file,
    ));

    $parsed = Yaml::parseFile($file, Yaml::PARSE_CUSTOM_TAGS);
    $regions = $parsed['regions'] ?? NULL;

    // One parse path, and it fails loudly.
    self::assertIsArray($regions, sprintf(
      'The region registry at %s has no top-level "regions" mapping. The '
      . 'shape changed, and guessing at it is how a test starts measuring '
      . 'something other than the fact it names.',
      $file,
    ));
    self::assertNotEmpty($regions, 'The registry declares no regions.');

    return array_values(array_filter(array_keys($regions), 'is_string'));
  }

}
