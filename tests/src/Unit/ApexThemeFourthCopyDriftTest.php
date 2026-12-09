<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the fourth copy of the module defaults that `apex_theme` ships.
 *
 * An APEX setting states a value in four files: the module's
 * `Apex<Module>Defaults` constant, its `config/schema/*.schema.yml`
 * `default_value`, the settings form, and, for `apex_theme` only,
 * `themes/apex_theme/config/install/apex_theme.settings.yml`. Each module's
 * `SchemaDefaultsDriftTest` binds the first three; this binds the fourth,
 * which wins: core's `ThemeSettingsProvider` merges `system.theme.global`
 * with `$theme.settings`, so the theme's installed value is what a site
 * builder sees.
 *
 * Drupal has no base-theme settings inheritance, so the 12 vertical sub-themes
 * get the module defaults instead.
 *
 * Known divergences are recorded in full (see
 * `docs/planning/DEFAULTS-FOURTH-COPY-SWEEP.md`): a new divergence is a red
 * test, and closing a recorded one is also red until the baseline shrinks.
 * The test only reads the theme's YAML.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class ApexThemeFourthCopyDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Theme keys whose value genuinely differs from the module default.
   *
   * Keyed by config key; each value is `[theme value, module default]`.
   * Grouped by owning module, in the order the sweep reports them.
   *
   * @var array<string, array{0: mixed, 1: mixed}>
   */
  private const ACCEPTED_VALUE_DIVERGENCES = [
    // apex_a11y: the theme ships the three skip links on.
    'a11y__skip_footer_on' => [TRUE, FALSE],
    'a11y__skip_header_on' => [TRUE, FALSE],
    'a11y__skip_navigation_on' => [TRUE, FALSE],
    // apex_breadcrumb.
    'breadcrumb__current_page_on' => [TRUE, FALSE],
    'breadcrumb__scroll_on' => [TRUE, FALSE],
    // apex_schemes: the module's own default is "none chosen"; only the
    // theme presets a scheme.
    'schemes__active' => ['enterprise-charcoal', ''],
    'schemes__category' => ['enterprise', 'none'],
  ];

  /**
   * Theme keys that state the same value in the wrong type.
   *
   * Harmless at runtime (`SchemaCheckTrait` accepts an int for a `float`, and
   * `''`/NULL are both "unset"), but recorded apart so they do not hide real
   * drift.
   *
   * @var array<string, array{0: mixed, 1: mixed}>
   */
  private const ACCEPTED_TYPE_ONLY_DIVERGENCES = [
    // apex_font: nullable strings installed as ''.
    'font__global' => ['', NULL],
    'font__heading' => ['', NULL],
    'font__import_url_1' => ['', NULL],
    'font__import_url_2' => ['', NULL],
    'font__import_url_3' => ['', NULL],
    'font__site_name' => ['', NULL],
    'font__special' => ['', NULL],
    'font__title' => ['', NULL],
  ];

  /**
   * Theme keys that no module schema declares a `default_value` for.
   *
   * Three are core theme keys. The rest are APEX keys whose schema entry has
   * no `default_value`. Pinned so a typo'd or orphaned theme key shows up as
   * a new entry.
   *
   * @var array<int, string>
   */
  private const THEME_KEYS_WITHOUT_A_SCHEMA_DEFAULT = [
    'color_editor__on',
    'favicon',
    'features',
    'form__inline_field_types_list',
    'logo',
    'theme_settings__header_logo_alt',
  ];

  /**
   * Every setting key is owned by exactly one module schema file.
   *
   * The premise of the comparison: two modules declaring a `default_value`
   * for one key would make "the module default" ambiguous.
   */
  public function testEveryKeyHasExactlyOneSchemaOwner(): void {
    $owners = [];
    foreach ($this->schemaFiles() as $file) {
      foreach ($this->schemaDefaults($file) as $key => $value) {
        $owners[$key][] = $file;
      }
    }

    $shared = array_filter($owners, static fn(array $f): bool => count($f) > 1);
    $this->assertSame(
      [],
      array_map(
        static fn(array $f): string => implode(' + ', $f),
        $shared,
      ),
      'A config key declares a schema default_value in more than one module.',
    );
  }

  /**
   * The theme's value divergences are exactly the recorded ones.
   *
   * Fails on a new divergence, on a changed value on either side, and on a
   * recorded divergence that has been closed without shrinking the baseline.
   */
  public function testValueDivergencesAreExactlyTheRecordedOnes(): void {
    ['value' => $found] = $this->compare();
    $expected = self::ACCEPTED_VALUE_DIVERGENCES;
    ksort($found);
    ksort($expected);

    $this->assertSame(
      $expected,
      $found,
      'apex_theme.settings.yml drifted from the module schema defaults. New: ['
      . implode(', ', array_keys(array_diff_key($found, $expected)))
      . ']. Closed but still recorded: ['
      . implode(', ', array_keys(array_diff_key($expected, $found)))
      . ']. See docs/planning/DEFAULTS-FOURTH-COPY-SWEEP.md.',
    );
  }

  /**
   * The theme's type-only divergences are exactly the recorded ones.
   */
  public function testTypeOnlyDivergencesAreExactlyTheRecordedOnes(): void {
    ['type' => $found] = $this->compare();
    $expected = self::ACCEPTED_TYPE_ONLY_DIVERGENCES;
    ksort($found);
    ksort($expected);

    $this->assertSame(
      $expected,
      $found,
      'apex_theme.settings.yml states a module default in the wrong type. '
      . 'New: [' . implode(', ', array_keys(array_diff_key($found, $expected)))
      . ']. Fixed but still recorded: ['
      . implode(', ', array_keys(array_diff_key($expected, $found))) . '].',
    );
  }

  /**
   * Every other theme key is backed by a module schema default.
   */
  public function testUnbackedThemeKeysAreExactlyTheRecordedOnes(): void {
    ['unbacked' => $found] = $this->compare();
    $expected = self::THEME_KEYS_WITHOUT_A_SCHEMA_DEFAULT;
    sort($found);

    $this->assertSame(
      $expected,
      $found,
      'apex_theme.settings.yml declares a key that no module schema gives a '
      . 'default_value for. New: ['
      . implode(', ', array_diff($found, $expected)) . '].',
    );
  }

  /**
   * Compares the theme install values against the module schema defaults.
   *
   * @return array{value: array<string, array{0: mixed, 1: mixed}>, type: array<string, array{0: mixed, 1: mixed}>, unbacked: array<int, string>}
   *   The real divergences, the type-only ones, and the theme keys that no
   *   module schema declares a default for.
   */
  private function compare(): array {
    $defaults = [];
    foreach ($this->schemaFiles() as $file) {
      $defaults += $this->schemaDefaults($file);
    }

    $result = ['value' => [], 'type' => [], 'unbacked' => []];
    foreach ($this->themeSettings() as $key => $themeValue) {
      if (!array_key_exists($key, $defaults)) {
        $result['unbacked'][] = $key;
        continue;
      }

      $moduleValue = $defaults[$key];
      if ($themeValue === $moduleValue) {
        continue;
      }

      $bucket = $this->isTypeOnly($themeValue, $moduleValue) ? 'type' : 'value';
      $result[$bucket][$key] = [$themeValue, $moduleValue];
    }

    return $result;
  }

  /**
   * Whether two unequal values differ only in type.
   *
   * Numerically equal (int for float) or both "unset" ('' for a nullable
   * string) — anything else is a real difference in what a site builder gets.
   *
   * @param mixed $theme
   *   The value the theme installs.
   * @param mixed $module
   *   The module's schema default.
   *
   * @return bool
   *   TRUE when the two state the same value in different types.
   */
  private function isTypeOnly(mixed $theme, mixed $module): bool {
    if (is_numeric($theme) && is_numeric($module)) {
      return (float) $theme === (float) $module;
    }

    return ($theme === '' || $theme === NULL)
      && ($module === '' || $module === NULL);
  }

  /**
   * Every in-lane APEX config schema file.
   *
   * Apex_builder is excluded: it is a separate product with its own lead, and
   * apex_theme does not install its keys.
   *
   * @return array<int, string>
   *   Absolute paths, parent module first.
   */
  private function schemaFiles(): array {
    $root = dirname(__DIR__, 3);
    $files = array_merge(
      glob($root . '/config/schema/*.schema.yml') ?: [],
      glob($root . '/modules/*/config/schema/*.schema.yml') ?: [],
    );

    return array_values(array_filter(
      $files,
      static fn(string $f): bool => !str_contains($f, '/apex_builder/'),
    ));
  }

  /**
   * Reads one schema file's declared defaults.
   *
   * @param string $file
   *   Absolute path to a `*.schema.yml` file.
   *
   * @return array<string, mixed>
   *   Config key => declared `default_value`. Empty for a comment-only
   *   placeholder file such as apex_blueprint's, which stores no settings.
   */
  private function schemaDefaults(string $file): array {
    $schema = Yaml::decode((string) file_get_contents($file));
    if (!is_array($schema)) {
      return [];
    }

    $defaults = [];
    foreach ($schema as $definition) {
      if (!is_array($definition) || !is_array($definition['mapping'] ?? NULL)) {
        continue;
      }
      foreach ($definition['mapping'] as $key => $spec) {
        if (is_array($spec) && array_key_exists('default_value', $spec)) {
          $defaults[$key] = $spec['default_value'];
        }
      }
    }

    return $defaults;
  }

  /**
   * Reads the values `apex_theme` installs.
   *
   * @return array<string, mixed>
   *   Config key => installed value.
   */
  private function themeSettings(): array {
    return Yaml::decode((string) file_get_contents(
      self::requireMonorepoRoot()
      . '/themes/apex_theme/config/install/apex_theme.settings.yml',
    ));
  }

}
