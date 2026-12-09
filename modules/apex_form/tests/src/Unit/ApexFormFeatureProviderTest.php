<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex_form\Feature\ApexFormFeatureProvider;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins apex_form's feature declaration against what the module actually ships.
 *
 * `getLibraries()` and `getSettingsKeys()` are statements about the module
 * that nothing at runtime reads back, so they rot silently.
 *
 * `float-label` is shipped and deliberately not declared, so the declaration
 * is asserted to be a subset of what ships, not an exact match. The subset
 * still catches declaring a library that does not exist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexFormFeatureProvider::class)]
#[Group('apex_form')]
#[Group('apex')]
final class ApexFormFeatureProviderTest extends UnitTestCase {

  /**
   * Absolute path to modules/apex/modules/apex_form.
   *
   * @return string
   *   The module directory.
   */
  private function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Every declared library name resolves to a library the module ships.
   *
   * One array comparison rather than a loop, which would assert nothing over
   * an empty list.
   */
  public function testEveryDeclaredLibraryExists(): void {
    $file = $this->moduleDir() . '/apex_form.libraries.yml';
    $shipped = array_keys((array) Yaml::decode((string) file_get_contents($file)));

    // Control: the file was found and parsed; an unreadable path would make
    // "none is missing" vacuously true.
    $this->assertNotEmpty($shipped, 'No libraries parsed from ' . $file);

    $declared = (new ApexFormFeatureProvider())->getLibraries();
    $this->assertNotEmpty($declared, 'The provider declared no libraries.');

    $missing = [];
    foreach ($declared as $name) {
      [$extension, $library] = array_pad(explode('/', $name, 2), 2, '');
      if ($extension !== 'apex_form' || !in_array($library, $shipped, TRUE)) {
        $missing[] = $name;
      }
    }

    $this->assertSame(
      [],
      $missing,
      'The provider declares libraries this module does not ship.',
    );
  }

  /**
   * The declared settings keys are exactly the schema's, both directions.
   *
   * An undefined declared key offers a setting that cannot be stored; an
   * undeclared schema key is invisible to the registry.
   */
  public function testTheDeclaredSettingsKeysMatchTheSchema(): void {
    $file = $this->moduleDir() . '/config/schema/apex_form.schema.yml';
    $schema = (string) file_get_contents($file);

    $inSchema = [];
    if (preg_match_all('/^\s{4}(form__[a-z0-9_]+):/m', $schema, $m) > 0) {
      $inSchema = $m[1];
    }
    sort($inSchema);

    // Control: the pattern found real keys, not two empty lists.
    $this->assertNotEmpty($inSchema, 'No form__ keys parsed from ' . $file);

    $declared = (new ApexFormFeatureProvider())->getSettingsKeys();
    sort($declared);

    $this->assertSame(
      $inSchema,
      $declared,
      'The feature declaration and the config schema disagree about which '
      . 'settings this module owns.',
    );
  }

  /**
   * The identity fields are non-empty, since the registry renders them.
   */
  public function testTheModuleIdentifiesItself(): void {
    $provider = new ApexFormFeatureProvider();

    $this->assertSame('apex_form', $provider->getModuleName());
    $this->assertNotSame('', $provider->getLabel());
    $this->assertNotSame('', $provider->getDescription());
  }

}
