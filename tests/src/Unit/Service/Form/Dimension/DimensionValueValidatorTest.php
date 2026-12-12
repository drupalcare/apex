<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form\Dimension;

use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\apex\Traits\FormStateErrorFlagResetTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Locks the server-side gate for px/rem dimension fields.
 *
 * The defect this closes is the one a form cannot show you: a field renders
 * max="2000", a posted 9999 is accepted, the render path clamps it back on the
 * way out, and the site builder sees a number saved and nothing change. The
 * mirror-image defect is worse, because it would look like the validation
 * working: measuring a rem value against the px bounds rejects this suite's
 * own defaults the moment somebody flips the unit dropdown.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(DimensionValueValidator::class)]
#[Group('apex')]
final class DimensionValueValidatorTest extends TestCase {

  use FormStateErrorFlagResetTrait;

  /**
   * The bounds under test: 100-2000px, so 6.25-125rem.
   */
  private const MIN_PX = 100;

  /**
   * The upper px bound under test.
   */
  private const MAX_PX = 2000;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    // A refused value sets core's static "any form has errors" flag; clear it
    // so later tests in this process do not inherit it.
    self::resetFormStateErrorFlag();
    parent::tearDown();
  }

  /**
   * A value inside the px range passes.
   */
  public function testInRangePxValueIsAccepted(): void {
    self::assertSame([], $this->validate('1100', 'px'));
  }

  /**
   * A value above the px maximum is refused.
   *
   * This is the case the module's own Functional test pinned as BROKEN: core's
   * validateNumber never runs on a field that declares '#element_validate', so
   * nothing enforced the ceiling the form advertises.
   */
  public function testOverMaxPxValueIsRefused(): void {
    $errors = $this->validate('9999', 'px');

    self::assertCount(1, $errors);
    self::assertSame(
      ['@max' => 2000.0, '@unit' => 'px'],
      $this->firstErrorArguments($errors),
    );
  }

  /**
   * A value below the px minimum is refused.
   */
  public function testUnderMinPxValueIsRefused(): void {
    $errors = $this->validate('12', 'px');

    self::assertCount(1, $errors);
    self::assertSame(
      ['@min' => 100.0, '@unit' => 'px'],
      $this->firstErrorArguments($errors),
    );
  }

  /**
   * The same length expressed in rem passes, though it is below the px floor.
   *
   * 1100px is 68.75rem. Measured against the px minimum of 100 (what core
   * would do, since '#min' is built from the stored unit) this ordinary
   * default would be rejected, so the bound is resolved from the submitted
   * unit rather than the built one.
   */
  public function testARemValueIsMeasuredInRem(): void {
    self::assertSame([], $this->validate('68.75', 'rem'));
  }

  /**
   * A rem value above the rem ceiling is refused.
   */
  public function testOverMaxRemValueIsRefused(): void {
    $errors = $this->validate('200', 'rem');

    self::assertCount(1, $errors);
    self::assertSame(
      ['@max' => 125.0, '@unit' => 'rem'],
      $this->firstErrorArguments($errors),
    );
  }

  /**
   * A non-numeric submission is refused rather than cast to zero.
   *
   * Dropping core's validateNumber dropped its is_numeric check too, and
   * "(float) 'abc'" is 0.0 — a value nobody typed, stored without a word.
   */
  public function testANonNumericValueIsRefused(): void {
    self::assertCount(1, $this->validate('abc', 'px'));
  }

  /**
   * An empty submission is left to '#required' rather than range-checked.
   */
  public function testAnEmptyValueIsLeftAlone(): void {
    self::assertSame([], $this->validate('', 'px'));
  }

  /**
   * Zero is below the floor unless the field says zero means something.
   */
  public function testZeroIsRefusedUnlessTheFieldExemptsIt(): void {
    self::assertCount(1, $this->validate('0', 'px'));
    self::assertSame([], $this->validate('0', 'px', TRUE));
  }

  /**
   * A field carrying no range is left alone entirely.
   *
   * A hand-built element is not validated against bounds it never advertised;
   * the validator only governs fields DimensionFieldBuilder produced.
   */
  public function testAFieldWithoutARangeIsNotValidated(): void {
    $element = [
      '#parents' => ['thing_value'],
      '#value' => '9999',
    ];
    $formState = new FormState();
    $formState->setValue('thing_value', '9999');

    DimensionValueValidator::validateDimensionValue($element, $formState);

    self::assertSame([], $formState->getErrors());
  }

  /**
   * An unbounded field accepts any number above its floor.
   */
  public function testAnUnboundedFieldHasNoCeiling(): void {
    $element = $this->element(TRUE, DimensionFieldRange::fromPx(self::MIN_PX, NULL));
    $formState = new FormState();
    $formState->setValue('panel_value', '999999');
    $formState->setValue('panel_unit', 'px');

    DimensionValueValidator::validateDimensionValue($element, $formState);

    self::assertSame([], $formState->getErrors());
  }

  /**
   * A decimal survives the float cast as a float.
   */
  public function testPreserveFloatValueKeepsDecimals(): void {
    $element = ['#parents' => ['panel_value'], '#value' => '68.75'];
    $formState = new FormState();

    DimensionValueValidator::preserveFloatValue($element, $formState);

    self::assertSame(68.75, $formState->getValue('panel_value'));
  }

  /**
   * The float cast leaves a non-numeric submission for the range check to name.
   */
  public function testPreserveFloatValueDoesNotInventAZero(): void {
    $element = ['#parents' => ['panel_value'], '#value' => 'abc'];
    $formState = new FormState();
    $formState->setValue('panel_value', 'abc');

    DimensionValueValidator::preserveFloatValue($element, $formState);

    self::assertSame('abc', $formState->getValue('panel_value'));
  }

  /**
   * Runs the validator over one submitted value/unit pair.
   *
   * @param string $value
   *   The raw submitted value.
   * @param string $unit
   *   The submitted unit.
   * @param bool $allowZero
   *   Whether the field declares zero a meaning of its own.
   *
   * @return array<string, mixed>
   *   The resulting form errors, keyed by element name.
   */
  private function validate(string $value, string $unit, bool $allowZero = FALSE): array {
    $element = $this->element($allowZero);
    $formState = new FormState();
    $formState->setValue('panel_value', $value);
    $formState->setValue('panel_unit', $unit);

    DimensionValueValidator::validateDimensionValue($element, $formState);

    return $formState->getErrors();
  }

  /**
   * Builds an element shaped the way DimensionFieldBuilder emits one.
   *
   * @param bool $allowZero
   *   Whether the field declares zero a meaning of its own.
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldRange|null $range
   *   The bounds, defaulting to the 100-2000px pair used throughout.
   *
   * @return array<string, mixed>
   *   The form element.
   */
  private function element(bool $allowZero = FALSE, ?DimensionFieldRange $range = NULL): array {
    $element = [
      '#parents' => ['panel_value'],
      '#title' => 'Value',
      DimensionValueValidator::RANGE_PROPERTY => $range
        ?? DimensionFieldRange::fromPx(self::MIN_PX, self::MAX_PX),
      DimensionValueValidator::UNIT_KEY_PROPERTY => 'panel_unit',
    ];
    if ($allowZero) {
      $element[DimensionValueValidator::ALLOW_ZERO_PROPERTY] = TRUE;
    }

    return $element;
  }

  /**
   * Reads the first error's placeholder arguments.
   *
   * The message is inspected rather than rendered: casting a
   * TranslatableMarkup to a string asks the container for string_translation,
   * and a unit test has no container. The arguments also say more than the
   * rendered sentence — they are the bound the validator actually resolved.
   *
   * @param array<string, mixed> $errors
   *   The form errors.
   *
   * @return array<string, mixed>
   *   The placeholder arguments of the first message.
   */
  private function firstErrorArguments(array $errors): array {
    $error = reset($errors);
    self::assertInstanceOf(TranslatableMarkup::class, $error);

    return $error->getArguments();
  }

}
