<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Each field's label is stated exactly once in `apex_color.fields.yml`.
 *
 * `fields_by_category:` carries attribute ids only, so there is no second
 * label copy to drift; this test fails if a label ever returns. Nothing else
 * notices one: both readers take ids (`ColorFieldDefinitionProvider::
 * getFieldCategory()` matches on values, `ColorAttributeProvider::
 * getColorGroups()` collects them), so a re-added label would be read by
 * nothing and rot silently. That is why the test reads the shipped YAML
 * directly.
 *
 * @group apex_color
 */
#[Group('apex_color')]
final class FieldLabelDriftTest extends TestCase {

  /**
   * The `fields_by_category:` block carries ids, never labels.
   *
   * Entries must be a list (integer keys, string values): an `id: Label`
   * entry restores the duplication and hides the field from both readers.
   */
  public function testTheCategoryBlockCarriesIdsNotLabels(): void {
    [$fields, $byCategory] = $this->blocks();

    // Control: asserting over two empty maps proves nothing.
    $this->assertNotEmpty($fields, 'The fields: block is not empty.');
    $this->assertNotEmpty($byCategory, 'fields_by_category: is not empty.');

    $labels = array_map('strval', array_values($fields));
    $seen = 0;

    foreach ($byCategory as $category => $entries) {
      // Scalar gate on the key.
      if (!is_string($category)) {
        continue;
      }
      $this->assertIsArray($entries, "Category '" . $category . "' is a list.");
      $this->assertSame(
        range(0, count($entries) - 1),
        array_keys($entries),
        "Category '" . $category . "' must be a plain list of attribute ids. "
        . 'A string key means a label has been re-added beside the id, which '
        . 'restores the duplication this file exists to prevent and hides the '
        . 'field from both readers, which match on the VALUE.',
      );
      foreach ($entries as $id) {
        $this->assertIsString($id, "Category '" . $category . "' entry is an id.");
        $this->assertNotContains(
          $id,
          $labels,
          "'" . $id . "' is a label from fields:, not an attribute id. The "
          . 'label for every id is declared once, in fields:, and that is the '
          . "copy a site builder reads through apex_schemes' "
          . 'RegionColorFormBuilder.',
        );
        $seen++;
      }
    }

    // Second control: the loop must have inspected every field.
    $this->assertSame(
      count($fields),
      $seen,
      'Every field in fields: is grouped exactly once.',
    );
  }

  /**
   * Neither block declares a field the other has never heard of.
   *
   * Both directions: a one-way check passes while a category names a phantom
   * attribute.
   */
  public function testTheTwoBlocksNameTheSameFields(): void {
    [$fields, $byCategory] = $this->blocks();

    $grouped = [];
    foreach ($byCategory as $entries) {
      foreach ((array) $entries as $id) {
        if (is_string($id)) {
          $grouped[] = $id;
        }
      }
    }
    $declared = array_map('strval', array_keys($fields));

    $this->assertSame(
      [],
      array_values(array_diff($grouped, $declared)),
      'fields_by_category: names a field that fields: does not declare.',
    );
    $this->assertSame(
      [],
      array_values(array_diff($declared, $grouped)),
      'fields: declares a field that belongs to no category.',
    );
  }

  /**
   * Returns the two blocks from the shipped config.
   *
   * @return array{0: array<string, mixed>, 1: array<string, mixed>}
   *   The `fields` map and the `fields_by_category` map.
   */
  private function blocks(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex_color.fields.yml';
    // Fail on a moved file rather than compare two empty arrays.
    $this->assertFileExists($path, 'Expected the shipped config at ' . $path);

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertIsArray($decoded['fields'] ?? NULL);
    $this->assertIsArray($decoded['fields_by_category'] ?? NULL);

    return [$decoded['fields'], $decoded['fields_by_category']];
  }

}
