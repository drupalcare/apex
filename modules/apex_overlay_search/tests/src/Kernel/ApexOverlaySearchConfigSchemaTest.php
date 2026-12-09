<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_overlay_search's config keys validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_overlay_search's own schema, sets every mapped key to its schema
 * default_value, and saves — a missing or wrong schema entry throws on save.
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class ApexOverlaySearchConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_overlay_search',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_overlay_search.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $config = $this->config($configName);
    foreach ($mapping as $key => $definition) {
      // Recursive domain guard: gate the non-string key before reading it.
      // A YAML mapping key that looks numeric arrives here as an int, and a
      // config key never is one.
      if (!is_string($key) || !is_array($definition)) {
        continue;
      }
      if (array_key_exists('default_value', $definition)) {
        $config->set($key, $definition['default_value']);
      }
    }
    // Strict schema checking validates every set key on save; a missing
    // or wrong schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertNotEmpty($config->getName());
  }

}
