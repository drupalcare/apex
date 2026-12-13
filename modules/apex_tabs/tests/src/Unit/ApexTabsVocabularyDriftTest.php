<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_tabs\ApexTabsDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps the style and alignment vocabularies equal to the constant owning them.
 *
 * `ApexTabsDefaults::VOCABULARIES` is the owner; `ApexTabsHooks` and the
 * settings subscriber read it. Two copies cannot read a PHP constant and are
 * pinned here:
 *
 * - `config/schema/apex_tabs.schema.yml`: three `Choice` constraints
 * - `apex_tabs.libraries.yml`: one library per style
 *
 * The library copy matters most: `ApexTabsHooks::preprocessMenuLocalTasks()`
 * makes the keyword a CSS class and the theme's `menu-local-tasks.html.twig`
 * makes it an `attach_library('apex_tabs/<style>')` call, so a style missing
 * from `.libraries.yml` renders its class with no stylesheet behind it.
 * Nothing else compares those two files.
 *
 * @group apex_tabs
 */
#[CoversClass(ApexTabsDefaults::class)]
#[Group('apex_tabs')]
final class ApexTabsVocabularyDriftTest extends TestCase {

  /**
   * Every schema Choice list equals the vocabulary that owns it.
   */
  public function testTheSchemaChoicesEqualTheOwnedVocabularies(): void {
    $mapping = $this->schemaMapping();

    foreach (ApexTabsDefaults::VOCABULARIES as $key => $owned) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertArrayHasKey($key, $mapping, $key . ' is declared in the schema.');

      $choices = $mapping[$key]['constraints']['Choice']['choices'] ?? NULL;
      $this->assertIsArray(
        $choices,
        $key . ' carries a Choice constraint. Without one the schema accepts '
        . 'any string, and a config import can store a keyword that renders a '
        . 'class with no stylesheet.',
      );
      $this->assertSame(
        $owned,
        array_values($choices),
        $key . ': the schema Choice list disagrees with '
        . 'ApexTabsDefaults::VOCABULARIES.',
      );
    }
  }

  /**
   * Every schema default equals the constant that owns it, and is legal.
   */
  public function testTheSchemaDefaultsEqualTheOwnedDefaults(): void {
    $mapping = $this->schemaMapping();

    foreach (ApexTabsDefaults::SCHEMA_DEFAULTS as $key => $owned) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertSame(
        $owned,
        $mapping[$key]['default_value'] ?? NULL,
        $key . ': the schema default disagrees with '
        . 'ApexTabsDefaults::SCHEMA_DEFAULTS.',
      );
      $this->assertContains(
        $owned,
        ApexTabsDefaults::VOCABULARIES[$key],
        $key . ": the default '" . $owned . "' is not a member of its own "
        . 'vocabulary, so the form would open on an illegal value.',
      );
    }
  }

  /**
   * Every style has a library of the same name, and every style library a file.
   *
   * The pin that stops a working-looking select doing nothing. Also asserts
   * the CSS file each style library names actually exists on disk: a library
   * pointing at a missing stylesheet is the same silent failure one step later.
   */
  public function testEveryStyleHasALibraryAndEveryLibraryAFile(): void {
    $libraries = $this->libraries();
    $moduleDir = dirname(__DIR__, 3);

    foreach (ApexTabsDefaults::STYLES as $style) {
      $this->assertArrayHasKey(
        $style,
        $libraries,
        "The style '" . $style . "' has no library in apex_tabs.libraries.yml. "
        . 'The theme attaches apex_tabs/<style>, so this style would render '
        . 'its class with no stylesheet at all.',
      );

      $files = array_keys($libraries[$style]['css']['component'] ?? []);
      $this->assertNotEmpty(
        $files,
        "The library for '" . $style . "' declares no component CSS.",
      );
      foreach ($files as $file) {
        $this->assertFileExists(
          $moduleDir . '/' . $file,
          "The library for '" . $style . "' names a stylesheet that is not on "
          . 'disk.',
        );
      }
    }
  }

  /**
   * No style library exists that the owner does not know about.
   *
   * The reverse direction. `base` and `align` are shared libraries rather than
   * styles and are named here as the two deliberate exceptions — if a third
   * appears, this test asks for a decision instead of quietly allowing it.
   */
  public function testNoStyleLibraryIsUnowned(): void {
    $shared = ['base', 'align'];

    foreach (array_keys($this->libraries()) as $name) {
      if (!is_string($name) || in_array($name, $shared, TRUE)) {
        continue;
      }
      $this->assertContains(
        $name,
        ApexTabsDefaults::STYLES,
        "The library '" . $name . "' is neither a shared library nor a member "
        . 'of ApexTabsDefaults::STYLES. A style that exists only as a library '
        . 'can never be selected, because the schema and the form both refuse '
        . 'it.',
      );
    }
  }

  /**
   * Returns the module's theme-settings schema mapping.
   *
   * @return array<string, array<string, mixed>>
   *   The mapping, key => definition.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 3) . '/config/schema/apex_tabs.schema.yml';
    $this->assertFileExists($path, 'The module ships a config schema.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);

    $mapping = NULL;
    foreach ($decoded as $definition) {
      if (is_array($definition) && isset($definition['mapping'])) {
        $mapping = $definition['mapping'];
        break;
      }
    }

    $this->assertIsArray($mapping, 'The schema declares a settings mapping.');
    $this->assertNotEmpty($mapping, 'The schema mapping is not empty.');

    return $mapping;
  }

  /**
   * Returns the module's declared libraries.
   *
   * @return array<string, array<string, mixed>>
   *   The libraries, name => definition.
   */
  private function libraries(): array {
    $path = dirname(__DIR__, 3) . '/apex_tabs.libraries.yml';
    $this->assertFileExists($path, 'The module ships a libraries file.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertNotEmpty($decoded, 'The libraries file is not empty.');

    return $decoded;
  }

}
