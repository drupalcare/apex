<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_typography's config keys validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_typography's own schema, sets every mapped key to its schema
 * default_value, and saves — a missing or wrong schema entry throws on save.
 */
#[Group('apex_typography')]
#[RunTestsInSeparateProcesses]
final class ApexTypographyConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_typography',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_typography.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $config = $this->config($configName);
    $seeded = 0;
    foreach ($mapping as $key => $definition) {
      if (!is_string($key)) {
        continue;
      }
      if (is_array($definition)
        && array_key_exists('default_value', $definition)) {
        $config->set($key, $definition['default_value']);
        $seeded++;
      }
    }
    // Strict schema checking validates every set key on save; a missing
    // or wrong schema entry would throw a SchemaIncompleteException.
    $config->save();

    // The save() above is the assertion, and it only asserts over the keys
    // that were actually written -- so seeding NOTHING would validate nothing
    // and still pass. `assertNotEmpty($config->getName())` cannot see that:
    // it is true of every config object that has ever existed. Count the
    // writes instead, so the scalar gate above cannot silently swallow the
    // whole roster if a key type ever changes.
    $this->assertGreaterThan(
      0,
      $seeded,
      'No default_value reached the config object, so save() validated '
      . 'nothing and this test asserted nothing.',
    );
  }

}
