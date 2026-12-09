<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form;

use Drupal\apex\Service\Form\FieldValueReporter;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\apex\Traits\FormStateErrorFlagResetTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Locks the server-side gate for every APEX color field.
 *
 * A color textfield's `pattern="^#[a-fA-F0-9]{6}$"` is client-side only, and
 * a theme-settings save never runs the config schema's `Regex` constraint
 * (`Config::save()` casts without validating), so a non-browser submit could
 * store a value the field's own schema rejects and lose the color at paint
 * time under a success message.
 *
 * `Color::validateHex()` is the validity authority and accepts four shapes
 * where every APEX color schema stores one:
 *
 * ```
 *   typed      validateHex()   normalizeHexLength()   /^#[0-9a-fA-F]{6}$/
 *   #aabbcc    TRUE            #aabbcc                passes
 *   #abc       TRUE            #aabbcc                passes only after
 *   abc        TRUE            #aabbcc                normalizing
 *   aabbcc     TRUE            #aabbcc
 *   #zzzzzz    FALSE           —                      rejected, correctly
 * ```
 *
 * Delegating to `validateHex()` alone leaves three of the four shapes stored
 * as typed. `Color::normalizeHexLength()` closes it: strict 6-digit hex at the
 * stored end, permissive at the typed end. Expanding is lossless (`#abc` and
 * `#aabbcc` are the same color) whereas shortening is not (`#aabbcd` has no
 * three-digit form), so it normalizes upward only.
 *
 * An empty value is deliberately not an error: clearing the field means "no
 * opinion", the render path falls back to the region color, and an unset value
 * omits its declaration.
 *
 * Case is preserved (`normalizeHexLength('#ABC')` returns `#AABBCC`, and every
 * schema pattern is `[0-9a-fA-F]`).
 *
 * @see \Drupal\apex\Service\Form\FieldValueReporter
 * @see \Drupal\Tests\apex\Unit\Service\Form\Dimension\DimensionValueValidatorTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FieldValueReporter::class)]
#[Group('apex')]
final class FieldValueReporterTest extends TestCase {

  use FormStateErrorFlagResetTrait;

  /**
   * The element key the validator reads and writes.
   */
  private const FIELD = 'region_border_color';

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
   * A six-digit hex passes through untouched.
   */
  public function testASixDigitHexIsAcceptedUnchanged(): void {
    [$errors, $stored] = $this->validate('#1a2b3c');

    self::assertSame([], $errors);
    self::assertSame('#1a2b3c', $stored);
  }

  /**
   * The three shorthand forms core accepts are NORMALIZED, not rejected.
   *
   * Each of these passes `validateHex()` but would fail the schema that owns
   * the key if stored as typed.
   */
  public function testEveryShorthandFormCoreAcceptsIsNormalized(): void {
    foreach (['#abc', 'abc', 'aabbcc'] as $typed) {
      [$errors, $stored] = $this->validate($typed);

      self::assertSame([], $errors, sprintf('%s must be accepted.', $typed));
      self::assertSame('#aabbcc', $stored, sprintf(
        '%s must be stored as its six-digit equivalent, not as typed.',
        $typed,
      ));
    }
  }

  /**
   * Normalizing preserves the case the builder typed.
   *
   * An `apex_back_to_top` Functional assertion expects ` #ABC ` to store as
   * `#AABBCC`, and every schema pattern accepts both cases.
   */
  public function testCaseIsPreservedWhileWhitespaceIsTrimmed(): void {
    [$errors, $stored] = $this->validate(' #ABC ');

    self::assertSame([], $errors);
    self::assertSame('#AABBCC', $stored);
  }

  /**
   * A value core rejects is refused, and the message names it.
   *
   * The arguments are inspected rather than the rendered sentence: casting a
   * TranslatableMarkup to a string asks the container for string_translation,
   * and a unit test has none.
   */
  public function testANonHexValueIsRefusedAndNamedInTheMessage(): void {
    [$errors, $stored] = $this->validate('#zzzzzz');

    self::assertCount(1, $errors);
    self::assertSame(
      '#zzzzzz',
      $this->firstErrorArguments($errors)['%value'] ?? NULL,
      'The message must name the value that was refused, so the builder can '
      . 'see which of several fields was wrong.',
    );
    self::assertNull(
      $stored,
      'A refused value must not be written back onto the element.',
    );
  }

  /**
   * A required field's message does not offer the empty option it lacks.
   *
   * Both halves are asserted, so a validator that always used one sentence
   * fails.
   */
  public function testARequiredFieldIsNotToldItMayBeLeftEmpty(): void {
    $optional = $this->firstErrorString($this->validate('red')[0]);
    $required = $this->firstErrorString($this->validate('red', TRUE)[0]);

    self::assertStringContainsString('left empty', $optional);
    self::assertStringNotContainsString(
      'left empty',
      $required,
      'A #required color has no empty option; the message must not offer one.',
    );
  }

  /**
   * An empty value is left alone, and that is deliberate.
   *
   * The counter-example: a validator that rejected everything would pass every
   * assertion above.
   */
  public function testAnEmptyValueIsLeftAlone(): void {
    foreach (['', '   '] as $typed) {
      [$errors, $stored] = $this->validate($typed);

      self::assertSame([], $errors, 'Empty means "use the region color".');
      self::assertNull(
        $stored,
        'Empty must pass through untouched rather than be normalized.',
      );
    }
  }

  /**
   * A non-string submission cannot reach the normalizer.
   */
  public function testANonStringValueIsIgnored(): void {
    $element = ['#parents' => [self::FIELD], '#title' => 'Color'];
    $element['#value'] = ['not', 'a', 'string'];
    $formState = new FormState();

    FieldValueReporter::validateHexColor($element, $formState);

    self::assertSame([], $formState->getErrors());
  }

  /**
   * Runs the validator and reports both halves of what it did.
   *
   * @param string $value
   *   The raw submitted value.
   * @param bool $required
   *   Whether the element is marked '#required'.
   *
   * @return array{0: array<string, mixed>, 1: string|null}
   *   The form errors, and the value the validator wrote back (NULL when it
   *   wrote nothing).
   */
  private function validate(string $value, bool $required = FALSE): array {
    $element = [
      '#parents' => [self::FIELD],
      '#title' => 'Color',
      '#value' => $value,
      '#required' => $required,
    ];
    $formState = new FormState();

    FieldValueReporter::validateHexColor($element, $formState);

    $stored = $formState->getValue(self::FIELD);

    return [
      $formState->getErrors(),
      is_string($stored) ? $stored : NULL,
    ];
  }

  /**
   * Reads the first error's placeholder arguments.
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

  /**
   * Reads the first error's untranslated message.
   *
   * @param array<string, mixed> $errors
   *   The form errors.
   *
   * @return string
   *   The source string of the first message.
   */
  private function firstErrorString(array $errors): string {
    $error = reset($errors);
    self::assertInstanceOf(TranslatableMarkup::class, $error);

    return $error->getUntranslatedString();
  }

}
