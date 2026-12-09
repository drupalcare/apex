<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Every config-schema file in the suite is parseable YAML.
 *
 * A schema file that does not parse (for example a duplicate `constraints:`
 * key, which the YAML parser rejects with `Duplicate key "constraints"
 * detected`) makes every config-entity save on a site that read it throw,
 * while the site still serves HTTP 200. The cause is the YAML parser, before
 * any merge in `ApexConfigSchemaInfo`, so it is caught by reading the files
 * with no Drupal at all; a Kernel test enabling several modules would not
 * catch it.
 *
 * The count assertion is the control: an empty glob would let this pass
 * having read nothing.
 */
#[Group('apex')]
final class ConfigSchemaFilesParseTest extends TestCase {

  /**
   * Every `config/schema/*.yml` under `modules/apex` parses.
   */
  public function testEveryConfigSchemaFileParses(): void {
    $files = $this->schemaFiles();

    $this->assertGreaterThanOrEqual(
      20,
      count($files),
      'Expected at least 20 schema files across the suite. A smaller number '
      . 'means the glob is wrong, not that the suite shrank — and a passing '
      . 'run over zero files would prove nothing at all.',
    );

    foreach ($files as $file) {
      try {
        $parsed = Yaml::parseFile($file);
      }
      catch (ParseException $e) {
        $this->fail(sprintf(
          "%s does not parse: %s\n\nA schema file that does not parse takes "
          . "EVERY config-entity save on any site with that module enabled "
          . "down with it, while the site goes on serving HTTP 200.",
          $this->relative($file),
          $e->getMessage(),
        ));
      }

      // A comment-only file is legitimate (apex_blueprint declares no
      // settings and says so): Symfony parses it to NULL, so NULL is
      // accepted only when nothing but comments remain.
      if ($parsed === NULL) {
        $this->assertSame(
          '',
          $this->withoutComments($file),
          $this->relative($file) . ' parses to NULL but is not comment-only.',
        );
        continue;
      }

      $this->assertIsArray(
        $parsed,
        $this->relative($file) . ' must parse to a mapping.',
      );
      $this->assertNotEmpty(
        $parsed,
        $this->relative($file) . ' is empty.',
      );
    }
  }

  /**
   * Every schema file's top-level entries declare a type.
   *
   * A top-level key with no `type` parses but is rejected by Drupal at
   * runtime.
   */
  public function testEveryTopLevelSchemaEntryDeclaresAType(): void {
    foreach ($this->schemaFiles() as $file) {
      $parsed = Yaml::parseFile($file);
      if (!is_array($parsed)) {
        continue;
      }

      foreach ($parsed as $type => $definition) {
        if (!is_string($type) || !is_array($definition)) {
          continue;
        }
        $this->assertArrayHasKey(
          'type',
          $definition,
          sprintf('%s: "%s" declares no type.', $this->relative($file), $type),
        );
      }
    }
  }

  /**
   * Every config-schema file shipped by the suite.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function schemaFiles(): array {
    $root = dirname(__DIR__, 3);
    $found = glob($root . '/{,modules/*/}config/schema/*.yml', GLOB_BRACE);

    return is_array($found) ? array_values($found) : [];
  }

  /**
   * A file's content with comments and blank lines removed.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   Everything that is not a comment or whitespace.
   */
  private function withoutComments(string $file): string {
    $lines = explode("\n", (string) file_get_contents($file));
    $kept = array_filter($lines, static function (string $line): bool {
      $trimmed = trim($line);
      return $trimmed !== '' && !str_starts_with($trimmed, '#');
    });

    return trim(implode('', $kept));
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
