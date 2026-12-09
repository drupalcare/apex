<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex_width\Entity\TypeWidth;
use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_width's config keys all validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_width's own schema, sets every mapped key to its schema default_value,
 * and saves — a missing or wrong schema entry throws on save.
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class ApexWidthConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_width.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $config = $this->config($configName);
    foreach ($mapping as $key => $definition) {
      // The recursive domain guard is a real guard here, not a formality: this
      // walks decoded YAML, where a bare numeric key is representable, and a
      // non-string key would reach Config::set() as an invalid config name.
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

  /**
   * A TypeWidth config entity validates against schema and round-trips.
   *
   * Under strict schema checking, saving the entity throws if the
   * apex_width.type_width.* schema entry is missing or wrong. Reloading it
   * confirms the value/unit persist through the config-entity storage.
   */
  public function testTypeWidthEntityValidatesAndRoundTrips(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width');

    $entity = $storage->create([
      'id' => 'article',
      'value' => 1200.0,
      'unit' => 'px',
    ]);
    $this->assertInstanceOf(TypeWidthInterface::class, $entity);
    // Strict schema checking validates the stored config on save.
    $entity->save();

    $reloaded = $storage->load('article');
    $this->assertInstanceOf(TypeWidth::class, $reloaded);
    $this->assertSame(1200.0, $reloaded->getWidthValue());
    $this->assertSame('px', $reloaded->getWidthUnit());
    $this->assertSame('1200px', $reloaded->getFormattedWidth());
  }

  /**
   * An invalid unit falls back to the default ('rem').
   */
  public function testTypeWidthEntityClampsInvalidUnit(): void {
    $entity = new TypeWidth([], 'apex_type_width');
    $entity->setWidthUnit('parsecs');
    $this->assertSame('rem', $entity->getWidthUnit());

    $entity->setWidthUnit('px');
    $this->assertSame('px', $entity->getWidthUnit());
  }

}
