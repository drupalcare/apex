<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit;

use Drupal\apex_table\Service\Table\TableStyleBuilder;
use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the CSS custom-property names apex_table PRODUCES to the ones CSS READS.
 *
 * The owner is `TableStyleBuilder::COLOR_VARIABLE_MAP` (four setting suffixes
 * mapped to four `--apex-table-*` names, written into a `<style>` tag). The
 * copies are every `var(--apex-table-*)` in `apex_table/css/**` and the base
 * theme's `apex_theme/css/**`.
 *
 * Scanning and the two-direction assertion live in `CssVariableContractTrait`;
 * this class supplies its owner, prefix and stylesheet roots. The emitter
 * roster is owned by `SOURCE-OF-TRUTH.md` and derived by
 * `CssVariableEmitterRosterDriftTest`.
 *
 * No other gate catches a rename: no lint compares a PHP literal to a CSS
 * identifier, an unmatched `var()` is not a CSS error, and the module's own
 * tests read the same constant the code reads.
 *
 * A property DECLARED in CSS counts as owned (six of the ten here). One merely
 * used with an inline fallback does not: a fallback is a second copy of a
 * default.
 *
 * @see \Drupal\Tests\apex\Traits\CssVariableContractTrait
 * @see \Drupal\Tests\apex_table\Unit\ApexTableDefaultsDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_table')]
final class TableCssVariableContractDriftTest extends UnitTestCase {

  use CssVariableContractTrait;

  /**
   * Stylesheet trees that consume this module's custom properties.
   *
   * The theme is the second party to this contract.
   *
   * @var list<string>
   */
  private const CSS_ROOTS = [
    'modules/apex/modules/apex_table/css',
    'themes/apex_theme/css',
  ];

  /**
   * The property prefix this module owns.
   */
  private const PREFIX = '--apex-table-';

  /**
   * A property known to be both emitted and read — the scanner's control.
   */
  private const KNOWN_CONSUMED = '--apex-table-bg-odd';

  /**
   * Returns the property names the builder emits, read from its owner.
   *
   * Read by reflection, not restated.
   *
   * @return list<string>
   *   Sorted property names.
   */
  private function emittedProperties(): array {
    $map = new \ReflectionClassConstant(
      TableStyleBuilder::class,
      'COLOR_VARIABLE_MAP',
    );
    /** @var array<string, string> $value */
    $value = $map->getValue();
    $produced = array_values($value);
    sort($produced);
    return $produced;
  }

  /**
   * The contract holds in both directions, and the scan can prove itself.
   */
  public function testThePropertyNameContractHolds(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    $this->assertPropertyContract(
      $this->emittedProperties(),
      $this->consumedProperties($css, self::PREFIX),
      $this->declaredProperties($css, self::PREFIX),
      self::KNOWN_CONSUMED,
    );
  }

  /**
   * The two sets differ in size, so the contract check is not a tautology.
   *
   * Four properties are emitted and ten are read; the asymmetry is stated so
   * a change collapsing them is visible.
   */
  public function testTheEmittedAndReadSetsAreDeliberatelyDifferentSizes(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    self::assertNotSame(
      count($this->emittedProperties()),
      count($this->consumedProperties($css, self::PREFIX)),
      'The emitted and read sets are the same size, so the contract test may '
      . 'have degenerated into comparing a set with itself.',
    );
  }

}
