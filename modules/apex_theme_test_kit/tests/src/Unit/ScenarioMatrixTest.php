<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Unit;

use Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Guards the scenario matrix against silent drift.
 *
 * The module's value is a specific set of fields, each standing for a bug
 * class named in docs/SCENARIO-MAP.md. A field dropped, renamed past Drupal's
 * length limit or given the wrong label display silently removes a scenario
 * from every sweep; `tk:build` succeeds with three label displays as with
 * four, and the missing one would be `visually_hidden`.
 *
 * This tier is pure (reads the constant, no database or kernel), so it runs
 * on every commit.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
final class ScenarioMatrixTest extends TestCase {

  /**
   * The label displays Drupal supports, and that the kit must demonstrate.
   *
   * @var list<string>
   */
  private const array LABEL_DISPLAYS = [
    'above',
    'inline',
    'hidden',
    'visually_hidden',
  ];

  /**
   * Drupal's hard limit on a field machine name.
   *
   * Exceeding it means the field cannot be created, failing at build time on
   * the target site.
   */
  private const int MAX_FIELD_NAME_LENGTH = 32;

  /**
   * Returns the field definitions from the builder's own constant.
   *
   * Read by reflection rather than duplicated, so the test cannot drift from
   * the thing it grades.
   *
   * @return list<array{0:string,1:string,2:int,3:string,4:string}>
   *   The field definitions.
   */
  private function fields(): array {
    $reflection = new \ReflectionClass(FixtureBuilder::class);

    return $reflection->getConstant('FIELDS');
  }

  /**
   * The matrix is not empty, so every assertion below grades something.
   *
   * A scan matching nothing passes every test built on it, so the floor is
   * asserted.
   */
  public function testTheMatrixIsPopulated(): void {
    $fields = $this->fields();

    $this->assertIsArray($fields);
    $this->assertGreaterThan(
      25,
      count($fields),
      'The scenario matrix has shrunk below its known size. Either scenarios '
      . 'were removed -- which must be deliberate and documented in '
      . 'docs/SCENARIO-MAP.md -- or the constant is no longer being read.'
    );
  }

  /**
   * Every field name is unique, prefixed, and short enough to exist.
   */
  public function testFieldNamesAreUsablePrefixedAndUnique(): void {
    $names = [];
    foreach ($this->fields() as $definition) {
      $name = $definition[0];

      $this->assertStringStartsWith('tk_', $name, sprintf(
        'Field "%s" is missing the tk_ prefix. The prefix is what keeps this '
        . 'kit from colliding with apex_*, pb_*, vvj* or solo_* on a shared '
        . 'site, and what tk:verify uses to find its own fields.',
        $name
      ));

      $this->assertLessThanOrEqual(
        self::MAX_FIELD_NAME_LENGTH,
        strlen($name),
        sprintf(
          'Field "%s" is %d characters. Drupal cannot create a field name '
          . 'longer than %d, so this would fail at build time on a real site '
          . 'rather than here.',
          $name,
          strlen($name),
          self::MAX_FIELD_NAME_LENGTH
        )
      );

      $this->assertArrayNotHasKey($name, $names, sprintf(
        'Field "%s" is defined twice. The second definition silently wins and '
        . 'the first scenario disappears.',
        $name
      ));
      $names[$name] = TRUE;
    }
  }

  /**
   * Every field declares a label display Drupal actually supports.
   */
  public function testEveryFieldDeclaresValidLabelDisplay(): void {
    foreach ($this->fields() as $definition) {
      [$name, , , , $labelDisplay] = $definition;

      $this->assertContains($labelDisplay, self::LABEL_DISPLAYS, sprintf(
        'Field "%s" declares label display "%s", which Drupal does not '
        . 'support. The display would be written and then ignored, so the '
        . 'field would silently render with the default.',
        $name,
        $labelDisplay
      ));
    }
  }

  /**
   * ALL FOUR label displays are demonstrated, not merely three.
   *
   * The scenario this module exists for. Drupal has four label displays and
   * the fourth is the one people forget.
   */
  public function testAllFourLabelDisplaysAreDemonstrated(): void {
    $used = [];
    foreach ($this->fields() as $definition) {
      $used[$definition[4]] = TRUE;
    }

    foreach (self::LABEL_DISPLAYS as $display) {
      $this->assertArrayHasKey($display, $used, sprintf(
        'No field demonstrates the "%s" label display.\n\n'
        . 'Drupal has FOUR, not three: above, inline, hidden and '
        . 'visually_hidden. A sweep run against a fixture missing one cannot '
        . 'find bugs in it, and "visually_hidden" is the one that breaks '
        . 'screen-reader output while looking perfectly correct on screen.',
        $display
      ));
    }
  }

  /**
   * Each of the three cardinalities is exercised.
   *
   * Single, a fixed multiple, and unlimited produce different markup -- delta
   * wrappers, separators, and list elements. A fixture carrying only single
   * values cannot reveal a broken multi-value separator.
   */
  public function testSingleFixedAndUnlimitedCardinalitiesAreAllPresent(): void {
    $single = FALSE;
    $fixedMultiple = FALSE;
    $unlimited = FALSE;

    foreach ($this->fields() as $definition) {
      $cardinality = $definition[2];
      $single = $single || $cardinality === 1;
      $fixedMultiple = $fixedMultiple || $cardinality > 1;
      $unlimited = $unlimited || $cardinality === -1;
    }

    $this->assertTrue($single, 'No single-value field in the matrix.');
    $this->assertTrue(
      $fixedMultiple,
      'No fixed-multiple field (cardinality > 1). Delta separators and '
      . 'ordering go unexercised without one.'
    );
    $this->assertTrue(
      $unlimited,
      'No unlimited field (cardinality -1). Unlimited fields render through a '
      . 'different path from a fixed multiple.'
    );
  }

  /**
   * The kit never names a field type Drupal 12 removed.
   *
   * `text_with_summary` is absent from Drupal 12's field type plugin manager.
   * The builder skips what does not exist, so naming it would only lose the
   * scenario, but a config/install file naming it would refuse to install;
   * this test stops the list drifting toward it.
   */
  public function testNoFieldTypeRemovedFromDrupal12IsNamed(): void {
    $removed = ['text_with_summary'];

    foreach ($this->fields() as $definition) {
      [$name, $type] = $definition;

      $this->assertNotContains($type, $removed, sprintf(
        'Field "%s" uses field type "%s", which does not exist on Drupal 12. '
        . 'Use text_long for a body field.',
        $name,
        $type
      ));
    }
  }

}
