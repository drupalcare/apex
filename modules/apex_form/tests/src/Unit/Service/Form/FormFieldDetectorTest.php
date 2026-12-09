<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit\Service\Form;

use Drupal\apex_form\Service\Form\FormFieldDetector;
use Drupal\apex_form\Service\Form\FormFieldDetectorInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The form-field detector.
 *
 * The class builder derives its classes from this service's answers. It is
 * recursion over an untrusted-shaped array with the only depth cap, and three
 * public methods differ only by the key they look for.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class FormFieldDetectorTest extends TestCase {

  /**
   * The depth cap truncates, and it is the reason the recursion is safe.
   *
   * Guards against infinite recursion on circular form references. Asserted
   * with a depth the cap excludes and one it admits, since a cap excluding
   * everything would satisfy a one-sided assertion.
   */
  public function testRecursionStopsAtTheDepthCap(): void {
    $detector = new FormFieldDetector();

    // A chain of nested children, each one level deeper, with a distinctly
    // typed element at the bottom.
    $form = $this->nest(5, ['#type' => 'deep_marker']);

    // Admitted: a cap deeper than the marker sees it.
    $this->assertArrayHasKey(
      'deep_marker',
      $detector->detectFieldTypes($form, 10),
      'A marker within the depth cap was not detected, so the assertion below '
      . 'would be proving the recursion is broken rather than capped.',
    );

    // Excluded: a cap shallower than the marker does not.
    $this->assertArrayNotHasKey(
      'deep_marker',
      $detector->detectFieldTypes($form, 2),
      'The depth cap did not truncate. Without it a circular form reference '
      . 'recurses until PHP dies.',
    );
  }

  /**
   * The shipped default cap is the interface constant, not a local literal.
   */
  public function testTheDefaultCapIsTheOneTheInterfaceDeclares(): void {
    $detector = new FormFieldDetector();
    $withinDefault = $this->nest(
      FormFieldDetectorInterface::MAX_DEPTH - 2,
      ['#type' => 'marker'],
    );
    $beyondDefault = $this->nest(
      FormFieldDetectorInterface::MAX_DEPTH + 5,
      ['#type' => 'marker'],
    );

    $this->assertArrayHasKey('marker', $detector->detectFieldTypes($withinDefault));
    $this->assertArrayNotHasKey('marker', $detector->detectFieldTypes($beyondDefault));
  }

  /**
   * Keys prefixed `#` are properties, not children, and never descended.
   *
   * The service delegates to core's `Element::children()`; a `#type` on the
   * element itself is not counted, only types on its children.
   */
  public function testElementPropertiesAreNotMistakenForChildren(): void {
    $detector = new FormFieldDetector();

    $types = $detector->detectFieldTypes([
      '#type' => 'form',
      'real_child' => ['#type' => 'textfield'],
    ]);

    $this->assertArrayHasKey('textfield', $types);
    $this->assertArrayNotHasKey(
      'form',
      $types,
      "The element's own #type was counted as if it were a child's, which "
      . 'would put a `form` class on every rendered form.',
    );
  }

  /**
   * A date RANGE is deliberately not reported as a plain date field.
   *
   * `hasDateFields()` is `isset(date) && !isset(date-range-field)`; the two
   * get different CSS, so the exclusion must stay.
   */
  public function testADateRangeIsNotAlsoReportedAsAPlainDateField(): void {
    $detector = new FormFieldDetector();

    $rangeForm = [
      'when' => [
        '#type' => 'date',
        'min' => ['#type' => 'date'],
        'max' => ['#type' => 'date'],
      ],
    ];
    $plainForm = ['when' => ['#type' => 'date']];

    $this->assertTrue($detector->hasDateRangeFields($rangeForm));
    $this->assertFalse(
      $detector->hasDateFields($rangeForm),
      'A date range was ALSO reported as a plain date field, so both class '
      . 'sets land on the same element.',
    );

    // Control: a plain date must still report as one.
    $this->assertTrue($detector->hasDateFields($plainForm));
    $this->assertFalse($detector->hasDateRangeFields($plainForm));
  }

  /**
   * Fieldsets are detected both by `#type` and by the `wrapper` key.
   */
  public function testFieldsetsAreDetectedByTypeAndByWrapperKey(): void {
    $detector = new FormFieldDetector();

    $this->assertTrue($detector->hasFieldsets(['g' => ['#type' => 'fieldset']]));
    $this->assertTrue($detector->hasFieldsets(['wrapper' => ['#type' => 'container']]));
    $this->assertFalse($detector->hasFieldsets(['g' => ['#type' => 'textfield']]));
  }

  /**
   * Builds a render array nesting `$leaf` `$depth` levels down.
   *
   * @param int $depth
   *   How many child levels to create above the leaf.
   * @param array<string, mixed> $leaf
   *   The element to place at the bottom.
   *
   * @return array<string, mixed>
   *   The nested render array.
   */
  private function nest(int $depth, array $leaf): array {
    $node = $leaf;
    for ($i = 0; $i < $depth; $i++) {
      $node = ['child' => $node];
    }

    return $node;
  }

}
