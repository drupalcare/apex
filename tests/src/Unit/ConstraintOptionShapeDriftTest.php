<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * No config schema passes `AtLeastOneOf` or `Choice` a bare list.
 *
 * `ConstraintFactory::createInstance()` turns the nested constraints of a
 * composite constraint into objects only when they sit under the composite's
 * own option key (`constraints:` for `AtLeastOneOf`). A bare list skips that
 * step, so Symfony receives plain arrays and validation throws
 * `ConstraintDefinitionException: The value "Array" is not an instance of
 * Constraint`. A bare `Choice` list still works today, but it is deprecated
 * in symfony/validator 7.4 and drupal:11.4.0 and is removed in Symfony 8 /
 * Drupal 12. Core's shapes are `AtLeastOneOf: { constraints: [...] }`
 * (core/config/schema/core.menu.schema.yml:28-29) and
 * `Choice: { choices: [...] }`
 * (core/config/schema/core.entity.schema.yml:338-339).
 *
 * Inside `AtLeastOneOf`, an option-less member must be written `{}`, not `~`:
 * the factory passes each member's options to `createInstance(array ...)`
 * (ConstraintFactory.php:37), so `- NotBlank: ~` throws a TypeError. Core
 * writes `- NotBlank: {}` (config_test.schema.yml:315). Top-level `~` is fine;
 * `ConstraintManager::create()` handles it.
 *
 * Core validates schema constraints only for tests under `core/`, so no APEX
 * Kernel test would notice; this reads the YAML directly.
 *
 * Controls: `testScannerFlagsABareList()` proves the scanner flags both bad
 * shapes and passes both good ones, and the count assertion proves the walk
 * reached real constraints.
 */
#[Group('apex')]
final class ConstraintOptionShapeDriftTest extends TestCase {

  /**
   * The constraint plugins whose options must be a keyed map.
   */
  private const KEYED_OPTION_CONSTRAINTS = ['AtLeastOneOf', 'Choice'];

  /**
   * Every APEX schema file keys its `AtLeastOneOf` and `Choice` options.
   */
  public function testNoSchemaPassesABareList(): void {
    $files = $this->schemaFiles();
    $this->assertGreaterThanOrEqual(
      20,
      count($files),
      'Expected at least 20 schema files; a smaller number means the walk is wrong.',
    );

    $seen = 0;
    $offenders = [];
    foreach ($files as $file) {
      $parsed = Yaml::parseFile($file);
      if (!is_array($parsed)) {
        continue;
      }
      foreach ($this->scan($parsed, $seen) as $path) {
        $offenders[] = $this->relative($file) . ': ' . $path;
      }
    }

    $this->assertGreaterThanOrEqual(
      30,
      $seen,
      'Expected at least 30 AtLeastOneOf/Choice constraints across the suite; '
      . 'a smaller number means the scanner is not reaching them.',
    );
    $this->assertSame([], $offenders, sprintf(
      "These constraints pass a bare list, or a NULL member inside "
      . "AtLeastOneOf. Nest the list under `constraints:` (AtLeastOneOf) or "
      . "`choices:` (Choice), and write an option-less member as `{}`, as "
      . "core does:\n%s",
      implode("\n", $offenders),
    ));
  }

  /**
   * The scanner flags each bad shape and accepts the keyed ones.
   */
  public function testScannerFlagsABareList(): void {
    $bad = Yaml::parse(<<<'YAML'
      probe:
        type: mapping
        mapping:
          color:
            type: string
            constraints:
              AtLeastOneOf:
                - IsNull: ~
                - Regex:
                    pattern: '/^#[0-9a-f]{6}$/'
          mode:
            type: string
            constraints:
              Choice:
                - light
                - dark
          hex:
            type: string
            constraints:
              AtLeastOneOf:
                constraints:
                  - IsNull: ~
                  - Regex:
                      pattern: '/^#[0-9a-f]{6}$/'
      YAML);
    $seen = 0;
    $this->assertSame([
      'probe.mapping.color.constraints.AtLeastOneOf',
      'probe.mapping.mode.constraints.Choice',
      'probe.mapping.hex.constraints.AtLeastOneOf.constraints.0.IsNull',
    ], $this->scan($bad, $seen));
    $this->assertSame(3, $seen);

    $good = Yaml::parse(<<<'YAML'
      probe:
        type: mapping
        mapping:
          color:
            type: string
            constraints:
              AtLeastOneOf:
                constraints:
                  - IsNull: {}
                  - Choice:
                      choices: [a, b]
          mode:
            type: string
            constraints:
              Choice:
                callback: 'Some\Class::values'
      YAML);
    $seen = 0;
    $this->assertSame([], $this->scan($good, $seen));
    $this->assertSame(3, $seen, 'The nested Choice inside AtLeastOneOf is reached too.');
  }

  /**
   * Finds every `AtLeastOneOf`/`Choice` with a bare list, or a NULL member.
   *
   * @param array<mixed> $node
   *   A parsed schema fragment.
   * @param int $seen
   *   Incremented once per AtLeastOneOf/Choice constraint found.
   * @param string $path
   *   The dotted path to `$node`.
   *
   * @return list<string>
   *   Dotted paths of the offending constraints or members.
   */
  private function scan(array $node, int &$seen, string $path = ''): array {
    $found = [];
    foreach ($node as $key => $value) {
      $here = $path === '' ? (string) $key : $path . '.' . $key;
      if (in_array($key, self::KEYED_OPTION_CONSTRAINTS, TRUE)) {
        $seen++;
        if (is_array($value) && $value !== [] && array_is_list($value)) {
          $found[] = $here;
        }
      }
      if ($key === 'AtLeastOneOf' && is_array($value['constraints'] ?? NULL)) {
        foreach ($value['constraints'] as $index => $member) {
          foreach (is_array($member) ? $member : [] as $plugin => $options) {
            if ($options === NULL) {
              $found[] = $here . '.constraints.' . $index . '.' . $plugin;
            }
          }
        }
      }
      if (is_array($value)) {
        array_push($found, ...$this->scan($value, $seen, $here));
      }
    }

    return $found;
  }

  /**
   * Every `*.schema.yml` under `modules/apex`, test fixtures included.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function schemaFiles(): array {
    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(dirname(__DIR__, 3), \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), '.schema.yml')) {
        $files[] = $file->getPathname();
      }
    }
    sort($files);

    return $files;
  }

  /**
   * A path relative to the suite root, for readable failure messages.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $file): string {
    return str_replace(dirname(__DIR__, 3) . '/', '', $file);
  }

}
