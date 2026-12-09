<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_back_to_top's config keys validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_back_to_top's own schema, sets every mapped key to its schema
 * default_value, and saves — a missing or wrong schema entry throws on save.
 */
#[Group('apex_back_to_top')]
#[RunTestsInSeparateProcesses]
final class ApexBackToTopConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_back_to_top',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_back_to_top.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $config = $this->config($configName);
    foreach ($mapping as $key => $definition) {
      // Rule 23: the mapping comes from YAML, so gate the key before using it
      // as a config name.
      if (!is_string($key)) {
        continue;
      }
      if (is_array($definition)
        && array_key_exists('default_value', $definition)) {
        $config->set($key, $definition['default_value']);
      }
    }
    // Strict schema checking validates every set key on save; a missing
    // or wrong schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertNotEmpty($config->getName());
  }

}
