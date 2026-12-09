<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit\Service\Form;

use Drupal\apex_form\Service\Form\FieldDisplayClassBuilder;
use Drupal\apex_form\Service\Form\FieldDisplayClassBuilderInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The field-display class builder, which had no direct test.
 *
 * `detectLabelPosition()` has a priority: Drupal's `#label_display` wins, the
 * `field--label-*` CSS class is the fallback, and an unrecognized
 * `#label_display` falls through to the class. These orderings look identical
 * from a rendered page, so they are asserted here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class FieldDisplayClassBuilderTest extends TestCase {

  /**
   * The `#label_display` property wins over a disagreeing CSS class.
   *
   * The two sources conflict so the test can tell which was read.
   */
  public function testTheLabelDisplayPropertyBeatsTheCssClass(): void {
    $builder = new FieldDisplayClassBuilder();

    $position = $builder->detectLabelPosition([
      '#label_display' => FieldDisplayClassBuilderInterface::LABEL_HIDDEN,
      '#attributes' => ['class' => ['field--label-inline']],
    ]);

    $this->assertSame(
      FieldDisplayClassBuilderInterface::LABEL_HIDDEN,
      $position,
      'The CSS-class fallback overrode the explicit #label_display property.',
    );
  }

  /**
   * With no property, the Drupal class is read.
   */
  public function testTheCssClassIsUsedWhenThereIsNoProperty(): void {
    $builder = new FieldDisplayClassBuilder();

    $this->assertSame(
      FieldDisplayClassBuilderInterface::LABEL_INLINE,
      $builder->detectLabelPosition([
        '#attributes' => ['class' => ['field--label-inline']],
      ]),
    );
  }

  /**
   * An unrecognized property falls THROUGH to the class, not to the default.
   *
   * Returning early on any present `#label_display` would discard a good
   * class the renderer had already set.
   */
  public function testAnUnrecognizedPropertyFallsThroughToTheClass(): void {
    $builder = new FieldDisplayClassBuilder();

    $this->assertSame(
      FieldDisplayClassBuilderInterface::LABEL_INLINE,
      $builder->detectLabelPosition([
        '#label_display' => 'not_a_real_position',
        '#attributes' => ['class' => ['field--label-inline']],
      ]),
      'An unrecognized #label_display short-circuited instead of falling '
      . 'through to the CSS class.',
    );
  }

  /**
   * With neither signal, the documented default applies.
   */
  public function testTheDefaultIsAboveWhenNothingSaysOtherwise(): void {
    $builder = new FieldDisplayClassBuilder();

    $this->assertSame(
      FieldDisplayClassBuilderInterface::LABEL_ABOVE,
      $builder->detectLabelPosition([]),
    );
  }

  /**
   * The three allowlists are non-empty and contain their own constants.
   *
   * Not asserted against a config schema: these are per-field display
   * options with no `Choice` constraint, so there is no second list.
   */
  public function testTheAllowlistsContainTheirOwnConstants(): void {
    $builder = new FieldDisplayClassBuilder();

    $this->assertContains(
      FieldDisplayClassBuilderInterface::LABEL_ABOVE,
      $builder->getValidLabelPositions(),
    );
    $this->assertContains(
      FieldDisplayClassBuilderInterface::LABEL_VISUALLY_HIDDEN,
      $builder->getValidLabelPositions(),
    );
    $this->assertContains(
      FieldDisplayClassBuilderInterface::ITEMS_INLINE,
      $builder->getValidItemsDirections(),
    );
    $this->assertNotEmpty($builder->getValidSeparators());

    // Every position the allowlist offers must be one detectLabelPosition
    // will actually return, or the form offers a value the renderer ignores.
    foreach ($builder->getValidLabelPositions() as $position) {
      $this->assertSame(
        $position,
        $builder->detectLabelPosition(['#label_display' => $position]),
        sprintf('"%s" is an allowed label position that detection rejects.', $position),
      );
    }
  }

  /**
   * An unknown field type is inert rather than fatal.
   */
  public function testAnUnknownFieldTypeYieldsNoClassesAndNoError(): void {
    $builder = new FieldDisplayClassBuilder();

    $this->assertSame([], $builder->getFieldTypeClasses('no_such_field_type'));
    $this->assertFalse($builder->isTextFormattedField('no_such_field_type'));
  }

}
