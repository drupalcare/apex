<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_a11y's config keys all validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking, and this saves every
 * setting the module advertises so a missing or wrong schema entry throws.
 *
 * The roster comes from the feature provider, not from the schema file:
 * reading the key list out of the file under test makes the test blind to a
 * deleted key, because the expectation moves with the code.
 * SettingsSchemaRosterTrait explains why the provider is the right second
 * source.
 */
#[Group('apex_a11y')]
#[RunTestsInSeparateProcesses]
final class ApexA11yConfigSchemaTest extends KernelTestBase {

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
    'apex_a11y',
  ];

  /**
   * The advertised roster equals the schema's, and every key saves.
   *
   * The name states both halves on purpose: the roster comparison and the
   * save.
   */
  public function testTheAdvertisedRosterMatchesTheSchemaAndSaves(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_a11y');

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

    // save() only validates the keys actually written, so count the writes to
    // keep the scalar gate above from silently swallowing the whole roster.
    $this->assertGreaterThan(
      0,
      $seeded,
      'No default_value reached the config object, so save() validated '
      . 'nothing and this test asserted nothing.',
    );
  }

}
