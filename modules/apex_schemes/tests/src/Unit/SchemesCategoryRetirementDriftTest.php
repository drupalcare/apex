<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins `schemes__category` as a boundary marker with an END, both ways.
 *
 * The key is retired: nothing writes it and it has no reader. It survives
 * only because 13 themes still ship it in `config/install`, and a shipped
 * key with no schema fails config-schema validation; the schema entry and
 * `ApexSchemesDefaults::CATEGORY` stay until they drop it
 * (`docs/planning/APEX-HANDOFF-TO-THEME-LANE.md`).
 *
 * A test rather than a comment, so a dead schema entry does not ship: it is
 * red if code starts reading or writing the key again, and red once no theme
 * ships it.
 *
 * The scanner must find `schemes__active` in the same tree before an empty
 * result for `schemes__category` is trusted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SchemesCategoryRetirementDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The retired key.
   */
  private const RETIRED = 'schemes__category';

  /**
   * A live sibling key, used as the scanner's positive control.
   */
  private const CONTROL = 'schemes__active';

  /**
   * Files allowed to name the retired key: the boundary marker itself.
   *
   * Repo-relative, so a rename shows up as a failure rather than silently
   * widening the allowance.
   *
   * @var list<string>
   */
  private const MARKER_FILES = [
    'modules/apex/modules/apex_schemes/config/schema/apex_schemes.schema.yml',
    'modules/apex/modules/apex_schemes/src/ApexSchemesDefaults.php',
    'modules/apex/modules/apex_schemes/apex_schemes.module',
    'modules/apex/modules/apex_schemes/src/EventSubscriber/ThemeSettingsSubscriber.php',
  ];

  /**
   * No shipped file in `modules/apex/**` reads or writes the retired key.
   *
   * The MARKER_FILES may name it (three in a comment, one in the schema);
   * anything else naming it is a reader or writer coming back.
   */
  public function testNothingInTheModuleTreeUsesTheKey(): void {
    $control = $this->scan(self::CONTROL);
    self::assertNotEmpty($control, sprintf(
      'The scanner found no occurrence of %s, which is live and read by '
      . 'ThemeSettingsSubscriber. The scan is broken, not the tree: an empty '
      . 'result for %s below would prove nothing.',
      self::CONTROL,
      self::RETIRED,
    ));

    $hits = $this->scan(self::RETIRED);
    self::assertSame([], $hits, sprintf(
      "%s is retired and has no writer anywhere. These lines use it:\n%s\n"
      . 'If a category filter is genuinely wanted back, it needs a form '
      . 'control that WRITES the key first -- a reader alone reproduces the '
      . 'defect this pin was written for.',
      self::RETIRED,
      implode("\n", $hits),
    ));
  }

  /**
   * The marker expires the moment the last theme stops shipping the key.
   *
   * Skipped when `themes/` is absent (a packaged module tarball), where the
   * question cannot be asked.
   */
  public function testTheMarkerExpiresWhenNoThemeShipsTheKey(): void {
    $themes = $this->repoRoot() . '/themes';

    if (!is_dir($themes)) {
      self::markTestSkipped('No themes/ directory: nothing to expire against.');
    }

    $shipping = [];
    $pattern = $themes . '/*/config/install/*.settings.yml';

    foreach (glob($pattern) ?: [] as $file) {
      $decoded = Yaml::decode((string) file_get_contents($file));

      if (is_array($decoded) && array_key_exists(self::RETIRED, $decoded)) {
        $shipping[] = basename($file);
      }
    }

    self::assertNotEmpty($shipping, sprintf(
      'No theme ships %s any more, so the boundary marker has expired. '
      . 'Delete the schema entry in apex_schemes.schema.yml, delete '
      . 'ApexSchemesDefaults::CATEGORY and its SCHEMA_DEFAULTS row, drop the '
      . 'key from ApexThemeFourthCopyDriftTest, and delete this test class.',
      self::RETIRED,
    ));

    // While a theme still ships it, its schema entry must stay.
    self::assertArrayHasKey(
      self::RETIRED,
      ApexSchemesDefaults::SCHEMA_DEFAULTS,
      sprintf(
        '%d theme file(s) still ship %s (%s), so its schema entry cannot go '
        . 'yet: a shipped key with no schema fails config validation.',
        count($shipping),
        self::RETIRED,
        implode(', ', $shipping),
      ),
    );
  }

  /**
   * Every shipped file under `modules/apex/` naming a key, as `path:line`.
   *
   * Tests are excluded: they discuss the key by design, including this class.
   * MARKER_FILES are excluded because naming it is their whole job.
   *
   * @param string $key
   *   The config key to look for.
   *
   * @return list<string>
   *   Repo-relative `path:line` for each occurrence, empty when there is none.
   */
  private function scan(string $key): array {
    $root = $this->repoRoot();
    $tree = $root . '/modules/apex';
    $hits = [];

    $files = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($tree, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($files as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }

      $path = str_replace($root . '/', '', $file->getPathname());

      if (str_contains($path, '/tests/')) {
        continue;
      }

      if (in_array($path, self::MARKER_FILES, TRUE)) {
        continue;
      }

      $allowed = ['php', 'module', 'install', 'inc', 'js', 'twig', 'yml'];

      if (!in_array($file->getExtension(), $allowed, TRUE)) {
        continue;
      }

      $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];

      foreach ($lines as $number => $line) {
        if (str_contains($line, $key)) {
          $hits[] = $path . ':' . ($number + 1);
        }
      }
    }

    sort($hits);

    return $hits;
  }

  /**
   * The repository root this test file sits in.
   *
   * @return string
   *   An absolute path with no trailing slash.
   */
  private function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

}
