<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_form\Traits\FormSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_form's config keys all validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking. This loads
 * apex_form's own schema, sets every mapped key to its schema default_value,
 * and saves — a missing or wrong schema entry throws on save.
 *
 * The schema is read through the shared trait rather than parsed here: three
 * classes in this module assert against the same file, and one reader means a
 * schema restructure breaks one place instead of leaving a class silently
 * iterating an empty array and passing.
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class ApexFormConfigSchemaTest extends KernelTestBase {

  use FormSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * Every schema-defined key with a default validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    $config = $this->config($this->formSchemaName());
    foreach ($this->formSchemaDefaults() as $key => $default) {
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $default);
    }
    // Strict schema checking validates every set key on save; a missing
    // or wrong schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertNotEmpty($config->getName());
  }

}
