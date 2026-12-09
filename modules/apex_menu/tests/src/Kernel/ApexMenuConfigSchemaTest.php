<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the APEX Menu block settings have complete config schema.
 *
 * Apex_menu ships schema under the wildcard key
 * block.settings.apex_menu_block:* (the ApexMenuBlock is a SystemMenuBlock
 * derivative, one instance per menu). This builds a settings array from the
 * schema mapping and validates it with the same checker Drupal runs on save
 * (SchemaCheckTrait): a missing or wrong schema entry fails the test.
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class ApexMenuConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_menu',
  ];

  /**
   * The menu block settings validate against the wildcard schema key.
   */
  public function testBlockSettingsHaveSchema(): void {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_menu.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema['block.settings.apex_menu_block:*']['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    // Build a schema-valid value for each mapped key from its declared type,
    // honoring a declared Choice (the three style dimension units allow only
    // px and rem) so the sample never contradicts the schema it is checked
    // against.
    $settings = [];
    foreach ($mapping as $key => $definition) {
      $settings[$key] = $this->sampleForDefinition($definition);
    }

    // The concrete name resolves to the wildcard schema key
    // block.settings.apex_menu_block:* via typed-config fallback.
    $result = $this->checkConfigSchema(
      $this->container->get('config.typed'),
      'block.settings.apex_menu_block:main',
      $settings,
    );

    $this->assertTrue(
      $result,
      is_array($result)
        ? 'Schema errors: ' . print_r($result, TRUE)
        : 'Block settings schema is incomplete.',
    );
  }

  /**
   * Returns a schema-valid sample value for one mapped key.
   *
   * @param array<string, mixed> $definition
   *   The schema definition for the key: its 'type' and any 'constraints'.
   *
   * @return string|int|float|bool
   *   A value valid for that definition.
   */
  private function sampleForDefinition(array $definition): string|int|float|bool {
    $choices = $definition['constraints']['Choice']['choices'] ?? NULL;
    if (is_array($choices) && $choices !== []) {
      return reset($choices);
    }

    return match ((string) $definition['type']) {
      'boolean' => FALSE,
      'integer' => 0,
      'float' => 0.0,
      default => '',
    };
  }

}
