<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_breadcrumb's config keys validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_breadcrumb's own schema, sets every mapped key to its schema
 * default_value, and saves — a missing or wrong schema entry throws on save.
 */
#[Group('apex_breadcrumb')]
#[RunTestsInSeparateProcesses]
final class ApexBreadcrumbConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_breadcrumb',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_breadcrumb.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $config = $this->config($configName);
    foreach ($mapping as $key => $definition) {
      // Keys come from decoded YAML, where a bare numeric key is possible.
      if (is_string($key)
        && is_array($definition)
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
