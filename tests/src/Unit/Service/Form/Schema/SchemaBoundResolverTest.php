<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form\Schema;

use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The schema, not the form, owns a string setting's length bound.
 *
 * See `SchemaBoundResolverInterface` for the defect this removes and why the
 * fix is a clamp rather than a constraint.
 *
 * @group apex
 */
#[CoversClass(SchemaBoundResolver::class)]
#[Group('apex')]
final class SchemaBoundResolverTest extends UnitTestCase {

  /**
   * A declared Length max is read back.
   */
  public function testADeclaredMaxIsRead(): void {
    self::assertSame(128, $this->resolver()->maxLength('a.type', 'bounded'));
  }

  /**
   * A key with no Length declares no bound, and NULL says so.
   *
   * With the assertion above this pair is the control: a NULL alone is
   * indistinguishable from a reader that always returns NULL.
   */
  public function testAKeyWithNoLengthReturnsNull(): void {
    self::assertNull($this->resolver()->maxLength('a.type', 'unbounded'));
  }

  /**
   * An unknown schema type declares nothing.
   */
  public function testAnUnknownTypeReturnsNull(): void {
    self::assertNull($this->resolver()->maxLength('no.such.type', 'bounded'));
  }

  /**
   * A non-numeric max is refused rather than cast.
   *
   * `(int) 'abc'` is 0, and a bound of zero would truncate every value to the
   * empty string — a schema authoring error turning into silent data loss.
   * "No bound" and "a bound of zero" have to stay distinguishable.
   */
  public function testANonNumericMaxIsRefused(): void {
    self::assertNull($this->resolver()->maxLength('a.type', 'broken'));
  }

  /**
   * An over-long stored value is truncated so the form can save.
   *
   * Without the clamp the 200-character value returns as `#default_value`,
   * exceeds the `#maxlength` Drupal enforces server-side, and every later save
   * of the form fails on a field the administrator never touched.
   */
  public function testAnOverlongDefaultIsClamped(): void {
    $element = $this->resolver()->applyStringBound(
      ['#type' => 'textfield', '#default_value' => str_repeat('x', 200)],
      'a.type',
      'bounded',
    );

    self::assertSame(128, $element['#maxlength']);
    self::assertSame(128, mb_strlen($element['#default_value']));
  }

  /**
   * A value already within the bound is left exactly as it was.
   *
   * The control for the clamp: a resolver that truncated everything to
   * nothing would pass the test above.
   */
  public function testAValueWithinTheBoundIsUntouched(): void {
    $element = $this->resolver()->applyStringBound(
      ['#type' => 'textfield', '#default_value' => 'promo-banner'],
      'a.type',
      'bounded',
    );

    self::assertSame('promo-banner', $element['#default_value']);
    self::assertSame(128, $element['#maxlength']);
  }

  /**
   * With no declared bound the element is returned untouched.
   *
   * Never invent a ceiling: an invented number is a second owner for the
   * bound.
   */
  public function testAnUnboundedKeyLeavesTheElementAlone(): void {
    $original = ['#type' => 'textfield', '#default_value' => str_repeat('x', 200)];
    $element = $this->resolver()->applyStringBound(
      $original,
      'a.type',
      'unbounded',
    );

    self::assertSame($original, $element);
  }

  /**
   * Multibyte values are clamped by CHARACTERS, not bytes.
   *
   * `#maxlength` counts characters, so a byte-based clamp would cut a
   * multibyte string short of the bound and could split a character.
   */
  public function testAMultibyteValueIsClampedByCharacters(): void {
    $element = $this->resolver()->applyStringBound(
      ['#default_value' => str_repeat('é', 200)],
      'a.type',
      'bounded',
    );

    self::assertSame(128, mb_strlen($element['#default_value']));
  }

  /**
   * A declared Range is read back.
   */
  public function testADeclaredRangeIsRead(): void {
    self::assertSame(
      ['min' => 0, 'max' => 100],
      $this->resolver()->range('a.type', 'ranged'),
    );
  }

  /**
   * A numeric key with no Range declares no bounds.
   *
   * Paired with the assertion above, which is what proves the reader is not
   * simply always-NULL.
   */
  public function testANumberWithNoRangeReturnsNulls(): void {
    self::assertSame(
      ['min' => NULL, 'max' => NULL],
      $this->resolver()->range('a.type', 'free_number'),
    );
  }

  /**
   * A stored value above the ceiling is clamped down.
   */
  public function testAValueAboveTheMaxIsClamped(): void {
    $element = $this->resolver()->applyNumericBound(
      ['#type' => 'number', '#default_value' => 9999],
      'a.type',
      'ranged',
    );

    self::assertSame(100, $element['#default_value']);
    self::assertSame(0, $element['#min']);
    self::assertSame(100, $element['#max']);
  }

  /**
   * A stored value below the floor is clamped up.
   */
  public function testAValueBelowTheMinIsClamped(): void {
    $element = $this->resolver()->applyNumericBound(
      ['#default_value' => -40],
      'a.type',
      'ranged',
    );

    self::assertSame(0, $element['#default_value']);
  }

  /**
   * A value already in range is returned exactly as it was.
   *
   * The control for the numeric clamp: a resolver that forced every value to
   * a bound would pass both tests above.
   */
  public function testAnInRangeValueIsUntouched(): void {
    $element = $this->resolver()->applyNumericBound(
      ['#default_value' => 42],
      'a.type',
      'ranged',
    );

    self::assertSame(42, $element['#default_value']);
  }

  /**
   * With no declared Range the element is returned untouched.
   */
  public function testAnUnboundedNumberLeavesTheElementAlone(): void {
    $original = ['#type' => 'number', '#default_value' => 9999];

    self::assertSame(
      $original,
      $this->resolver()->applyNumericBound($original, 'a.type', 'free_number'),
    );
  }

  /**
   * A resolver over a fixture definition.
   *
   * @return \Drupal\apex\Service\Form\Schema\SchemaBoundResolver
   *   The service under test.
   */
  private function resolver(): SchemaBoundResolver {
    $manager = $this->createMock(TypedConfigManagerInterface::class);
    $manager->method('hasDefinition')
      ->willReturnCallback(static fn(string $t): bool => $t === 'a.type');
    $manager->method('getDefinition')->willReturn([
      'type' => 'mapping',
      'mapping' => [
        'bounded' => [
          'type' => 'string',
          'constraints' => ['Length' => ['max' => 128]],
        ],
        'unbounded' => ['type' => 'string'],
        'broken' => [
          'type' => 'string',
          'constraints' => ['Length' => ['max' => 'abc']],
        ],
        'ranged' => [
          'type' => 'integer',
          'constraints' => ['Range' => ['min' => 0, 'max' => 100]],
        ],
        'free_number' => ['type' => 'integer'],
      ],
    ]);

    return new SchemaBoundResolver($manager);
  }

}
