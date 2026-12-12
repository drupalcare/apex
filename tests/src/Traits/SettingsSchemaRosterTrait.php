<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins a sub-module's theme-setting roster against its config schema.
 *
 * A Kernel test that reads its own schema file, sets every key it declares
 * and saves is not a schema guard: deleting a key removes it from the
 * expectation and the schema together. The feature provider is the second
 * source: every sub-module declares its settings in
 * `config/schema/*.schema.yml` (YAML) and in
 * `ApexFeatureProviderInterface::getSettingsKeys()` (a PHP array, read by
 * the Feature Registry). Neither derives from the other, so comparing them
 * is a real drift test. The comparison is shared here so sub-module tests
 * supply only the module name and provider service.
 *
 * Not caught: a key whose declared `type:` is wrong (core's strict schema
 * checking on save does not reject a string stored against an integer
 * definition). It covers a missing key and a key with no `type:`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait SettingsSchemaRosterTrait {

  /**
   * Keys a schema still declares that no module owns any more.
   *
   * A retired key has no form control or consumer, but its schema entry
   * stays because themes still ship the value in `config/install` and a
   * shipped key with no schema fails validation. The roster yields to
   * SchemesCategoryRetirementDriftTest, which fails if any line in
   * `modules/apex/**` names the key.
   *
   * A key with a real form control belongs in the roster even if nothing has
   * stored it yet (`schemes__ground_set`, ColorSchemeFormBuilder.php:133).
   *
   * @var array<string, string>
   */
  private const RETIRED_SCHEMA_KEYS = [
    'schemes__category' => 'Retired 2026-09-01. Its form control and its last '
      . 'consumer (the category filter in apex_schemes/js/admin-schemes.js) are '
      . 'both gone; the schema entry survives only so the 13 themes still '
      . 'shipping the value pass config-schema validation. Pinned in both '
      . 'directions by SchemesCategoryRetirementDriftTest, which also goes red '
      . 'once no theme ships it, so this entry cannot outlive its reason.',
  ];

  /**
   * Asserts the schema mapping and the feature provider name the same keys.
   *
   * @param string $module
   *   The sub-module's machine name, e.g. 'apex_toast'.
   *
   * @return array{0: string, 1: array<string, mixed>}
   *   The schema's config name and its mapping, so the caller can drive a
   *   save loop from them.
   */
  protected function assertSchemaRosterMatchesFeatureProvider(
    string $module,
  ): array {
    $file = $this->apexModuleRoot($module)
      . '/config/schema/' . $module . '.schema.yml';
    $this->assertFileExists($file);

    $schema = Yaml::parse((string) file_get_contents($file));

    // The theme-settings object, not the file's first object: a schema file
    // may declare several top-level objects (block settings, responsive image
    // modes). Modules that keep settings in block plugin settings
    // (apex_copyright, apex_menu, apex_social, apex_overlay_login) or their
    // own config object (apex_ai_gateway, apex_color, apex_menu_badge,
    // apex_menu_icon) own no theme settings and assert
    // ::assertHasNoThemeSettings() instead.
    $configName = '';
    foreach (array_keys($schema ?? []) as $candidate) {
      // Two names: `apex_<module>.theme_settings`, and `apex_theme.settings`
      // for apex_theme_settings, which owns the settings object itself.
      if (str_ends_with((string) $candidate, '.theme_settings')
        || $candidate === 'apex_theme.settings') {
        $configName = (string) $candidate;
        break;
      }
    }

    $this->assertNotSame(
      '',
      $configName,
      $module . ' declares no *.theme_settings object, so it owns no theme '
      . 'settings. Assert that with ::assertHasNoThemeSettings() instead.',
    );

    $mapping = $schema[$configName]['mapping'] ?? [];

    // Control: comparing two empty lists succeeds and proves nothing.
    $this->assertNotEmpty($mapping, 'Schema defines no mapping.');

    $provider = $this->container->get($module . '.feature_provider');
    $this->assertInstanceOf(ApexFeatureProviderInterface::class, $provider);
    $advertised = $provider->getSettingsKeys();
    $this->assertNotEmpty(
      $advertised,
      'The feature provider advertises no settings.',
    );

    // Retired keys are declared by the schema but owned by nobody, so they
    // are subtracted before the comparison. See ::RETIRED_SCHEMA_KEYS.
    $declared = array_values(array_diff(
      array_keys($mapping),
      array_keys(self::RETIRED_SCHEMA_KEYS),
    ));
    sort($declared);
    sort($advertised);

    $this->assertSame(
      $advertised,
      $declared,
      sprintf(
        'The %s config schema and its feature provider disagree about which '
        . 'settings the module has. Schema only: %s. Provider only: %s.',
        $module,
        implode(', ', array_diff($declared, $advertised)) ?: 'none',
        implode(', ', array_diff($advertised, $declared)) ?: 'none',
      ),
    );

    return [$configName, $mapping];
  }

  /**
   * Asserts a module owns no theme settings, and advertises none.
   *
   * A module whose settings live in block plugin settings or its own config
   * object must advertise an empty key list, because
   * `SettingsOwnershipValidator` reads that list to decide which keys in
   * `<theme>.settings` are orphans.
   *
   * @param string $module
   *   The sub-module's machine name.
   */
  protected function assertHasNoThemeSettings(string $module): void {
    $provider = $this->container->get($module . '.feature_provider');
    $this->assertInstanceOf(ApexFeatureProviderInterface::class, $provider);

    $this->assertSame(
      [],
      $provider->getSettingsKeys(),
      $module . ' declares no *.theme_settings schema object, so it must not '
      . 'advertise settings keys — the ownership validator would treat them '
      . 'as orphans in <theme>.settings.',
    );
  }

  /**
   * Absolute path to a sub-module's directory.
   *
   * Walks up to `apex.info.yml` rather than counting `dirname()` levels (see
   * CssVariableContractTrait), so it holds for any checkout layout
   * (`modules/custom/apex`, symlinked installs). Sub-modules are always
   * `<apex>/modules/<module>`.
   *
   * @param string $module
   *   The sub-module's machine name.
   *
   * @return string
   *   The absolute path to the sub-module's directory.
   */
  private function apexModuleRoot(string $module): string {
    $dir = __DIR__;
    while ($dir !== '/' && $dir !== '') {
      if (is_file($dir . '/apex.info.yml')) {
        $path = $dir . '/modules/' . $module;
        if (is_dir($path)) {
          return $path;
        }
        $this->fail(
          'Found apex at ' . $dir . ' but it has no modules/' . $module . '.',
        );
      }
      $dir = dirname($dir);
    }
    $this->fail(
      'Could not locate apex.info.yml by walking up from ' . __DIR__ . '.',
    );
  }

}
