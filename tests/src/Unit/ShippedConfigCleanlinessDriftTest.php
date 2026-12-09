<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Shipped config carries no `uuid` and no `_core`.
 *
 * Both are assigned by the site, not the module. `uuid` identifies one config
 * object on one installation; `_core.default_config_hash` lets core tell
 * "unchanged from the module" from "the site edited it". A `uuid` baked into
 * `config/install/` or `config/optional/` is imported verbatim on every site,
 * so two installations claim the same identity and a later `drush cim` on a
 * site whose object has a different uuid fails the entity-import check.
 *
 * The keys arrive by accident, usually by copying a `drush config:export`
 * file into a module, and nothing in PHPCS, PHPStan or the config-schema
 * tests looks at them.
 *
 * @see https://www.drupal.org/docs/develop/creating-modules/defining-and-using-your-own-configuration-in-drupal
 */
#[Group('apex')]
final class ShippedConfigCleanlinessDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Keys a module may never ship, with the reason each one is forbidden.
   */
  private const FORBIDDEN = [
    'uuid' => 'identifies one config object on one installation; shipping it '
    . 'makes every site that installs this module claim the same identity, '
    . 'and a later `drush cim` fails instead of updating',
    '_core' => 'holds `default_config_hash`, which core computes per site to '
    . 'tell an untouched default from an edited one; a shipped value is a '
    . 'claim about a site the module has never seen',
  ];

  /**
   * No shipped config file carries a site-assigned key.
   */
  public function testShippedConfigCarriesNoSiteAssignedKeys(): void {
    $offenders = [];
    $scanned = 0;

    foreach ($this->shippedConfigFiles() as $file) {
      $scanned++;
      $relative = $this->relative($file);
      foreach (array_keys(self::FORBIDDEN) as $key) {
        // Top level only, which is where both keys live. A nested `uuid:` is
        // a legitimate reference to another entity -- a block's `uuid` inside
        // a layout section, for instance -- and must NOT be flagged.
        foreach (file($file) as $number => $line) {
          if (str_starts_with($line, $key . ':')) {
            $offenders[] = sprintf('%s:%d -> %s', $relative, $number + 1, $key);
          }
        }
      }
    }

    // Control: "no offenders" also passes on a scan that read nothing. The
    // floor leaves room for real removals.
    $this->assertGreaterThanOrEqual(
      250,
      $scanned,
      sprintf(
        'Only %d shipped config file(s) were scanned, and roughly 390 exist. '
        . 'The scan is looking in the wrong place, so a pass here is a '
        . 'statement about the search rather than about the tree.',
        $scanned,
      ),
    );

    $this->assertSame([], $offenders, sprintf(
      "%d shipped config file(s) carry a key the SITE assigns, not the "
      . "module:\n  %s\n\n%s\n\nStrip the line. It almost always arrives by "
      . "exporting an object from a working site and copying the file into "
      . "the module, which brings that site's values along with it.",
      count($offenders),
      implode("\n  ", $offenders),
      implode("\n", array_map(
        static fn (string $k, string $why): string => "  `$k` — $why",
        array_keys(self::FORBIDDEN),
        self::FORBIDDEN,
      )),
    ));
  }

  /**
   * The scan can see a top-level key, so an empty result means something.
   *
   * Every shipped config file carries `langcode`, so a search shaped like the
   * one above must find it in nearly all of them; a detector that stopped
   * matching would otherwise report a clean tree.
   */
  public function testTheDetectorFindsAKeyThatIsKnownToBePresent(): void {
    $withLangcode = 0;
    $scanned = 0;

    foreach ($this->shippedConfigFiles() as $file) {
      $scanned++;
      foreach (file($file) as $line) {
        if (str_starts_with($line, 'langcode:')) {
          $withLangcode++;
          break;
        }
      }
    }

    $this->assertGreaterThan(
      (int) ($scanned * 0.9),
      $withLangcode,
      sprintf(
        'The same top-level-key search that reports zero `uuid` found '
        . '`langcode` in only %d of %d files. Nearly all shipped config '
        . 'declares it, so the detector is broken and the clean result above '
        . 'proves nothing.',
        $withLangcode,
        $scanned,
      ),
    );
  }

  /**
   * Every shipped config file in the two module trees.
   *
   * `config/install/` and `config/optional/` only -- those are what a site
   * imports. `config/schema/` describes types and has no such keys by
   * definition.
   *
   * @return list<string>
   *   Absolute paths, sorted so failure messages are stable.
   */
  private function shippedConfigFiles(): array {
    $found = [];

    foreach (['apex', 'apex_builder'] as $tree) {
      $root = self::requireMonorepoRoot() . '/modules/' . $tree;
      if (!is_dir($root)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/node_modules/') || str_contains($path, '/tests/')) {
          continue;
        }
        if (!str_ends_with($path, '.yml')) {
          continue;
        }
        if (str_contains($path, '/config/install/')
          || str_contains($path, '/config/optional/')) {
          $found[] = $path;
        }
      }
    }
    sort($found);

    return $found;
  }

  /**
   * A path relative to the modules directory, for readable failures.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $file): string {
    return str_replace(self::requireMonorepoRoot() . '/modules/', '', $file);
  }

}
