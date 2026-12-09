<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit\Service\Form;

use Drupal\apex_form\Service\Form\FormClassBuilder;
use Drupal\apex_form\Service\Form\FormClassBuilderInterface;
use Drupal\apex_form\Service\Form\FormFieldDetectorInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The class builder, which had no direct test.
 *
 * The single-date class is gated on the absence of a range, the same
 * exclusivity `FormFieldDetector::hasDateFields()` encodes; this pins the
 * class-side half. The detector is stubbed so a failure means the mapping is
 * wrong, not the detection (covered by FormFieldDetectorTest).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class FormClassBuilderTest extends TestCase {

  /**
   * A range gets the range class and NOT the single-date class.
   */
  public function testARangeSuppressesTheSingleDateClass(): void {
    $classes = $this->builderSeeing(['date' => 1, 'date-range-field' => 1])
      ->buildClasses([]);

    $this->assertContains(FormClassBuilderInterface::CLASS_DATE_RANGE, $classes);
    $this->assertNotContains(
      FormClassBuilderInterface::CLASS_SINGLE_DATE,
      $classes,
      'A date range also received the single-date class, so both layouts '
      . 'apply to one element.',
    );
  }

  /**
   * A plain date gets the single-date class — the control for the above.
   */
  public function testAPlainDateGetsTheSingleDateClass(): void {
    $classes = $this->builderSeeing(['date' => 1])->buildClasses([]);

    $this->assertContains(FormClassBuilderInterface::CLASS_SINGLE_DATE, $classes);
    $this->assertNotContains(FormClassBuilderInterface::CLASS_DATE_RANGE, $classes);
  }

  /**
   * Nothing detected means no classes, so no empty `class` array is emitted.
   */
  public function testNothingDetectedAddsNoAttributesAtAll(): void {
    $element = ['#type' => 'form'];
    $this->builderSeeing([])->applyClasses($element);

    $this->assertArrayNotHasKey(
      '#attributes',
      $element,
      'An element with nothing to class still grew an #attributes key, which '
      . 'puts an empty class attribute into the markup of every plain form.',
    );
  }

  /**
   * Applying twice does not duplicate a class.
   */
  public function testApplyingTwiceDoesNotDuplicateAClass(): void {
    $builder = $this->builderSeeing(['fieldset' => 1]);
    $element = [];

    $builder->applyClasses($element);
    $builder->applyClasses($element);

    $this->assertSame(
      [FormClassBuilderInterface::CLASS_HAS_FIELDSET],
      $element['#attributes']['class'],
    );
  }

  /**
   * Existing classes on the element survive.
   */
  public function testExistingClassesAreKept(): void {
    $element = ['#attributes' => ['class' => ['mine']]];
    $this->builderSeeing(['fieldset' => 1])->applyClasses($element);

    $this->assertSame(
      ['mine', FormClassBuilderInterface::CLASS_HAS_FIELDSET],
      $element['#attributes']['class'],
      'Applying APEX classes discarded a class the form already carried.',
    );
  }

  /**
   * Only fieldsets and containers are processed by the container pass.
   */
  public function testOnlyFieldsetsAndContainersAreTouched(): void {
    $builder = $this->builderSeeing(['fieldset' => 1]);
    $form = [
      'a_fieldset' => ['#type' => 'fieldset'],
      'a_container' => ['#type' => 'container'],
      'a_textfield' => ['#type' => 'textfield'],
      '#type' => 'form',
    ];

    $builder->applyClassesToContainers($form);

    $this->assertArrayHasKey('#attributes', $form['a_fieldset']);
    $this->assertArrayHasKey('#attributes', $form['a_container']);
    $this->assertArrayNotHasKey(
      '#attributes',
      $form['a_textfield'],
      'A plain field was given container classes.',
    );
  }

  /**
   * A builder whose detector reports exactly the given types.
   *
   * @param array<string, int> $types
   *   The detected-type map the stubbed detector should return.
   *
   * @return \Drupal\apex_form\Service\Form\FormClassBuilder
   *   The builder under test.
   */
  private function builderSeeing(array $types): FormClassBuilder {
    $detector = $this->createMock(FormFieldDetectorInterface::class);
    $detector->method('detectFieldTypes')->willReturn($types);

    return new FormClassBuilder($detector);
  }

}
