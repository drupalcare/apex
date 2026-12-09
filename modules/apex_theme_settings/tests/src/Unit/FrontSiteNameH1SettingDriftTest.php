<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the module half of `theme_settings__front_site_name_h1_on`.
 *
 * The key follows `theme_settings__header_logo_alt`: apex_theme_settings owns
 * its schema, its form field (global > Branding) and its feature entry, and
 * apex_theme reads it (ApexThemeHooks::brandingHeading()). A key the theme
 * ships with no schema here makes core's ThemeInstaller throw
 * SchemaIncompleteException, and a key with no form field cannot be switched.
 *
 * Source test: the form builder needs the whole APEX form pipeline to render.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_settings')]
final class FrontSiteNameH1SettingDriftTest extends UnitTestCase {

  /**
   * The setting under test.
   */
  private const SETTING = 'theme_settings__front_site_name_h1_on';

  /**
   * The module directory.
   */
  private static function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Reads a file in the module, failing loudly when it is missing.
   *
   * @param string $relative
   *   Path relative to the module directory.
   *
   * @return string
   *   The file contents.
   */
  private static function read(string $relative): string {
    $raw = @file_get_contents(self::moduleDir() . '/' . $relative);
    self::assertIsString($raw, $relative . ' could not be read.');
    return $raw;
  }

  /**
   * The schema declares the key as a boolean that defaults to on.
   */
  public function testSchemaDeclaresABooleanDefaultingToOn(): void {
    $schema = Yaml::decode(self::read('config/schema/apex_theme_settings.schema.yml'));
    $mapping = $schema['apex_theme.settings']['mapping'] ?? [];

    self::assertArrayHasKey('theme_settings__header_logo_alt', $mapping, 'Control: the schema parse did not find the logo alt key, so the mapping read is wrong.');
    self::assertArrayHasKey(self::SETTING, $mapping, 'apex_theme ships ' . self::SETTING . ' but the module schema does not declare it.');
    self::assertSame('boolean', $mapping[self::SETTING]['type'] ?? NULL);
    self::assertTrue($mapping[self::SETTING]['default_value'] ?? NULL, 'The default must be on: the front page h1 is the shipped behaviour.');
  }

  /**
   * The form renders a checkbox for the key in the Branding tab.
   */
  public function testFormHasABrandingCheckbox(): void {
    $code = self::read('src/Service/Settings/ThemeSettingsBuilder.php');

    self::assertStringContainsString(
      "\$form['apex_settings']['global']['branding']['theme_settings__header_logo_alt']",
      $code,
      'Control: the Branding tab anchor is missing, so this file is not the form builder it was.',
    );
    $pattern = '/\$form\[\'apex_settings\'\]\[\'global\'\]\[\'branding\'\]\[\''
      . self::SETTING . '\'\]\s*=\s*\[\s*\'#type\'\s*=>\s*\'checkbox\'/';
    self::assertMatchesRegularExpression($pattern, $code, 'No checkbox for ' . self::SETTING . ' in global > Branding.');
    self::assertStringContainsString(
      "getSetting('" . self::SETTING . "'",
      $code,
      'The checkbox does not read the stored value, so a saved "off" would show as on.',
    );
  }

  /**
   * The feature registry lists the key in both places it is declared.
   */
  public function testFeatureRegistryListsTheKey(): void {
    $features = Yaml::decode(self::read('apex_theme_settings.features.yml'));
    $listed = [];
    foreach ($features['features'] ?? [] as $feature) {
      foreach ($feature['settings'] ?? [] as $key) {
        $listed[] = $key;
      }
    }
    self::assertContains('theme_settings__header_logo_alt', $listed, 'Control: features.yml parse found no settings.');
    self::assertContains(self::SETTING, $listed);

    self::assertStringContainsString(
      "'" . self::SETTING . "'",
      self::read('src/Feature/ApexThemeSettingsFeatureProvider.php'),
      'ApexThemeSettingsFeatureProvider::getSettingsKeys() does not list the key.',
    );
  }

}
