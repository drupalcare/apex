<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_display's config keys all validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking, and this saves every
 * setting the module advertises so a missing or wrong schema entry throws.
 *
 * The roster comes from the FEATURE PROVIDER, not from the schema file. An
 * earlier version of this test read the key list out of the very file it was
 * guarding, which made it blind to a deleted key: the expectation moved with
 * the code. Measured 2026-08-20 - deleting a whole mapping block left it
 * `OK (1 test, 2 assertions)`. SettingsSchemaRosterTrait records the
 * measurement, the control that proves the mutation is detectable, and why
 * the provider is the right second source.
 */
#[Group('apex_display')]
#[RunTestsInSeparateProcesses]
final class ApexDisplayConfigSchemaTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_display',
  ];

  /**
   * Every advertised setting has a schema entry and validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_display');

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
