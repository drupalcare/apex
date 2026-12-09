<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex_form\ApexFormDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The message designs have one list: ApexFormDefaults::MSG_DESIGN_LIBRARIES.
 *
 * RED when a design exists in only one of: the constant map, the schema
 * Choice for form__msg_design_value, apex_form.libraries.yml (and its CSS
 * file); or when a schema default drifts from the constants.
 */
#[Group('apex_form')]
#[CoversClass(ApexFormDefaults::class)]
final class MessageDesignDriftTest extends TestCase {

  /**
   * The module root.
   */
  private const ROOT = __DIR__ . '/../../..';

  /**
   * The schema Choice and defaults equal the constants.
   */
  public function testSchemaMatchesDefaults(): void {
    $schema = Yaml::parseFile(self::ROOT . '/config/schema/apex_form.schema.yml');
    $mapping = $schema['apex_apex_form.theme_settings']['mapping'];

    $design = $mapping['form__msg_design_value'];
    $this->assertSame(array_keys(ApexFormDefaults::MSG_DESIGN_LIBRARIES), $design['constraints']['Choice']['choices']);
    $this->assertSame(ApexFormDefaults::MSG_DESIGN, $design['default_value']);
    $this->assertArrayHasKey(ApexFormDefaults::MSG_DESIGN, ApexFormDefaults::MSG_DESIGN_LIBRARIES);

    $this->assertSame(ApexFormDefaults::MSG_DARK_ON, $mapping['form__msg_dark_on']['default_value']);
    $this->assertSame([
      'form__msg_design_value' => ApexFormDefaults::MSG_DESIGN,
      'form__msg_dark_on' => ApexFormDefaults::MSG_DARK_ON,
    ], ApexFormDefaults::MSG_DESIGN_SETTINGS);
  }

  /**
   * Every design library is declared, on the shared base, with its file.
   */
  public function testLibrariesMatchDefaults(): void {
    $libraries = Yaml::parseFile(self::ROOT . '/apex_form.libraries.yml');
    $declared = array_map(
      static fn (string $key): string => 'apex_form/' . $key,
      array_values(array_filter(
        array_keys($libraries),
        static fn (string $key): bool => preg_match('/^messages-(?!dark$|design-admin$)/', $key) === 1,
      )),
    );
    $this->assertSame(array_values(ApexFormDefaults::MSG_DESIGN_LIBRARIES), $declared);

    $all = array_merge(array_values(ApexFormDefaults::MSG_DESIGN_LIBRARIES), [ApexFormDefaults::MSG_DARK_LIBRARY]);
    foreach ($all as $library) {
      $definition = $libraries[substr($library, strlen('apex_form/'))];
      $this->assertContains('apex_theme/messages', $definition['dependencies'], $library);
      foreach (array_keys($definition['css']['component']) as $file) {
        $this->assertFileExists(self::ROOT . '/' . $file, $library);
      }
    }
  }

}
