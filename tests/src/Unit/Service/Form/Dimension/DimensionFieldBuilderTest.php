<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form\Dimension;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Tests the shared px/rem dimension field builder.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(DimensionFieldBuilder::class)]
#[CoversClass(DimensionFieldRange::class)]
#[Group('apex')]
final class DimensionFieldBuilderTest extends UnitTestCase {

  /**
   * The builder under test.
   */
  private DimensionFieldBuilder $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The real sanitizer: its clamp is the behavior under test.
    $this->builder = new DimensionFieldBuilder(
      $this->getStringTranslationStub(),
      new CssDimensionSanitizer($this->createMock(LoggerInterface::class)),
    );
  }

  /**
   * The range attributes always mirror the module-owned numbers.
   */
  public function testEmitsRangeDataAttributes(): void {
    $range = new DimensionFieldRange(0, 2560, 0.0, 160.0);
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      1400,
      'px',
      $range,
    );

    $attributes = $field['#attributes'];
    $this->assertSame(0, $attributes['data-apex-dim-min-px']);
    $this->assertSame(2560, $attributes['data-apex-dim-max-px']);
    $this->assertSame(0.0, $attributes['data-apex-dim-min-rem']);
    $this->assertSame(160.0, $attributes['data-apex-dim-max-rem']);
    // The conversion root derives from the single owner, not a magic number.
    $this->assertSame(
      FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      $attributes['data-apex-dim-root'],
    );
    // No step attributes unless the range declares them.
    $this->assertArrayNotHasKey('data-apex-dim-step-px', $attributes);
    $this->assertArrayNotHasKey('data-apex-dim-step-rem', $attributes);
  }

  /**
   * An unbounded range emits no ceiling anywhere it would become a limit.
   *
   * The two data attributes the shared JS clamps against and the input's
   * "#max" must be absent, not a stand-in: a large number is the same
   * arbitrary limit, and "#max" => NULL renders max="" which marks every
   * value invalid and blocks the whole form.
   */
  public function testUnboundedRangeEmitsNoCeiling(): void {
    $range = DimensionFieldRange::fromPx(0, NULL);
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      5120,
      'px',
      $range,
    );

    $attributes = $field['#attributes'];
    $this->assertArrayNotHasKey('data-apex-dim-max-px', $attributes);
    $this->assertArrayNotHasKey('data-apex-dim-max-rem', $attributes);
    // The floor is not optional and still travels.
    $this->assertSame(0, $attributes['data-apex-dim-min-px']);

    $value = $field['inputs']['width__global_value'];
    $this->assertArrayNotHasKey('#max', $value);
    $this->assertSame(0, $value['#min']);
    // The clamp is a no-op upwards, so a 5K width survives it intact.
    $this->assertSame(5120.0, $value['#default_value']);
  }

  /**
   * An unbounded range still clamps the half that is genuinely invalid.
   *
   * A negative CSS length is invalid, so it still comes back at the floor.
   */
  public function testUnboundedRangeStillClampsBelowTheFloor(): void {
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      -800,
      'px',
      DimensionFieldRange::fromPx(0, NULL),
    );

    $this->assertSame(
      0.0,
      $field['inputs']['width__global_value']['#default_value'],
    );
  }

  /**
   * The px unit selects the px color class and px server-side bounds.
   */
  public function testPxUnitState(): void {
    $range = new DimensionFieldRange(0, 200, 0.0, 12.0);
    $field = $this->builder->build(
      'width__region_spacing',
      'Spacing',
      'Region spacing.',
      24,
      'px',
      $range,
    );

    $this->assertContains(
      'apex-admin-dim--unit-px',
      $field['#attributes']['class'],
    );
    $value = $field['inputs']['width__region_spacing_value'];
    $this->assertSame(0, $value['#min']);
    $this->assertSame(200, $value['#max']);
    // An in-range value keeps its magnitude; dimensions are floats.
    $this->assertSame(24.0, $value['#default_value']);
    $this->assertSame('px', $field['inputs']['width__region_spacing_unit']['#default_value']);
  }

  /**
   * The rem unit selects the rem color class and rem server-side bounds.
   */
  public function testRemUnitState(): void {
    $range = new DimensionFieldRange(0, 2560, 0.0, 160.0);
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      87.5,
      'rem',
      $range,
    );

    $this->assertContains(
      'apex-admin-dim--unit-rem',
      $field['#attributes']['class'],
    );
    $value = $field['inputs']['width__global_value'];
    $this->assertSame(0.0, $value['#min']);
    $this->assertSame(160.0, $value['#max']);
    $this->assertSame(87.5, $value['#default_value']);
  }

  /**
   * Optional per-unit steps are emitted only when the range declares them.
   */
  public function testOptionalStepsEmitted(): void {
    $range = new DimensionFieldRange(0, 96, 0.0, 6.0, 1, 0.125);
    $field = $this->builder->build(
      'typography__base',
      'Base size',
      'Base font size.',
      16,
      'px',
      $range,
    );

    $this->assertSame(1, $field['#attributes']['data-apex-dim-step-px']);
    $this->assertSame(0.125, $field['#attributes']['data-apex-dim-step-rem']);
  }

  /**
   * A declared step never becomes the input's step, in either unit.
   *
   * The step is an increment applied by the shared JS, not a validity grid:
   * HTML's step attribute also decides which typed values are valid, so a rem
   * step of 0.1 would refuse "1.1875rem" and block the whole theme-settings
   * form. Both units are asserted so they do not diverge.
   *
   * @param string $unit
   *   The active unit.
   */
  #[DataProvider('providerUnits')]
  public function testDeclaredStepIsNeverValidityGate(string $unit): void {
    $range = DimensionFieldRange::fromPx(8, 32);
    $field = $this->builder->build(
      'typography__base_size',
      'Base font size',
      'Body text size.',
      $unit === 'rem' ? 1.125 : 18,
      $unit,
      $range,
    );

    // The range does declare a step, and the container relays it for the JS.
    $this->assertSame(0.1, $range->stepRem);
    $this->assertSame(
      0.1,
      $field['#attributes']['data-apex-dim-step-rem'],
    );
    // The input still accepts any typed decimal.
    $this->assertSame(
      'any',
      $field['inputs']['typography__base_size_value']['#step'],
    );
  }

  /**
   * Data provider: the two units a dimension field offers.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by unit.
   */
  public static function providerUnits(): array {
    return [
      'px' => ['px'],
      'rem' => ['rem'],
    ];
  }

  /**
   * Caller value properties merge into the value element and win on conflict.
   */
  public function testValuePropertiesOverride(): void {
    $range = new DimensionFieldRange(0, 2560, 0.0, 160.0);
    $validate = [['SomeClass', 'validate']];
    $field = $this->builder->build(
      'width__type_article',
      'Article',
      'Per-type width.',
      720,
      'px',
      $range,
      [
        '#element_validate' => $validate,
        '#apex_dimension_category' => 'width',
        '#step' => '0.5',
      ],
    );

    $value = $field['inputs']['width__type_article_value'];
    $this->assertSame($validate, $value['#element_validate']);
    $this->assertSame('width', $value['#apex_dimension_category']);
    // Caller '#step' wins over the builder default of 'any'.
    $this->assertSame('0.5', $value['#step']);
    // Untouched builder defaults remain.
    $this->assertSame('number', $value['#type']);
  }

  /**
   * Wrapper attributes add module hooks without clobbering the contract.
   */
  public function testWrapperAttributesAddButDoNotClobber(): void {
    $range = new DimensionFieldRange(0, 2560, 0.0, 160.0);
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      1400,
      'px',
      $range,
      [],
      [
        'data-apex-width-field' => 'width__global',
        // An attempt to override the contract must be ignored.
        'data-apex-dim-max-px' => 999,
      ],
    );

    $attributes = $field['#attributes'];
    $this->assertSame('width__global', $attributes['data-apex-width-field']);
    // The container contract wins over any wrapper attribute of the same name.
    $this->assertSame(2560, $attributes['data-apex-dim-max-px']);
  }

  /**
   * The canonical field keys and structural classes are stable.
   */
  public function testCanonicalStructure(): void {
    $range = new DimensionFieldRange(0, 2560, 0.0, 160.0);
    $field = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      1400,
      'px',
      $range,
    );

    $this->assertSame('container', $field['#type']);
    $this->assertContains('apex-admin-dim', $field['#attributes']['class']);
    $this->assertArrayHasKey('width__global_value', $field['inputs']);
    $this->assertArrayHasKey('width__global_unit', $field['inputs']);
    $this->assertSame(
      ['apex-admin-dim__value'],
      $field['inputs']['width__global_value']['#attributes']['class'],
    );
    $this->assertSame(
      ['px' => 'px', 'rem' => 'rem'],
      array_map(
        static fn ($label): string => (string) $label,
        $field['inputs']['width__global_unit']['#options'],
      ),
    );
  }

  /**
   * Each input says which setting it belongs to, not just "Value" or "Unit".
   */
  public function testInputsAreNamedAfterTheSetting(): void {
    $range = DimensionFieldRange::fromPx(0, 200);
    $single = $this->builder->build('gap', 'Gap', 'Help.', 8, 'px', $range);
    $this->assertSame('Gap', $single['inputs']['gap_value']['#title']);
    $this->assertSame('invisible', $single['inputs']['gap_value']['#title_display']);
    $this->assertArrayNotHasKey('role', $single['#attributes']);

    $values = [
      'small' => ['label' => 'Small', 'value' => 8],
      'large' => ['label' => 'Large', 'value' => 16],
    ];
    $group = $this->builder->buildGroup('Title size', 'Help.', $values, 'title_unit', 'px', $range);
    $this->assertSame('group', $group['#attributes']['role']);
    $this->assertSame('Title size', $group['#attributes']['aria-label']);

    // The form builder gives the ids; the callback then links the label.
    $single['label']['#id'] = 'edit-label';
    $single['inputs']['gap_value']['#id'] = 'edit-gap-value';
    $linked = DimensionFieldBuilder::linkLabel($single);
    $this->assertSame('edit-gap-value', $linked['label']['#for']);
    $this->assertSame('none', $linked['inputs']['gap_value']['#title_display']);
    $group['label']['#id'] = 'edit-label--2';
    $linked = DimensionFieldBuilder::linkLabel($group);
    $this->assertNull($linked['label']['#id']);
    $this->assertArrayNotHasKey('#for', $linked['label']);
  }

  /**
   * A group applies one unit and one range to every value it holds.
   *
   * Typography settings store two screen sizes against one unit key, so both
   * inputs must carry the same bounds and color class.
   */
  public function testGroupSharesOneUnitAndRangeAcrossValues(): void {
    $field = $this->builder->buildGroup(
      'Site name font size',
      'Small and large screen sizes.',
      [
        'typography__site_name_font_size_sm' => [
          'label' => 'Small',
          'value' => 1.5,
        ],
        'typography__site_name_font_size_lg' => [
          'label' => 'Large',
          'value' => 2.0,
        ],
      ],
      'typography__site_name_unit',
      'rem',
      DimensionFieldRange::fromPx(8, 200),
    );

    $inputs = $field['inputs'];
    // Render order is preserved and the shared unit select comes last.
    $this->assertSame(
      [
        '#type',
        '#attributes',
        'typography__site_name_font_size_sm',
        'typography__site_name_font_size_lg',
        'typography__site_name_unit',
      ],
      array_keys($inputs),
    );

    foreach (['sm' => 1.5, 'lg' => 2.0] as $screen => $expectedValue) {
      $input = $inputs['typography__site_name_font_size_' . $screen];
      $this->assertSame(0.5, $input['#min']);
      $this->assertSame(12.5, $input['#max']);
      $this->assertSame($expectedValue, $input['#default_value']);
      // The shared JS finds every value by this class.
      $this->assertSame(
        ['apex-admin-dim__value'],
        $input['#attributes']['class'],
      );
    }

    $this->assertSame(
      'rem',
      $inputs['typography__site_name_unit']['#default_value'],
    );
    $this->assertContains(
      'apex-admin-dim--unit-rem',
      $field['#attributes']['class'],
    );
  }

  /**
   * Per-value properties override the builder defaults, per value.
   */
  public function testGroupValuePropertiesOverride(): void {
    $validate = [['SomeClass', 'validate']];
    $field = $this->builder->buildGroup(
      'Title font size',
      'Small and large screen sizes.',
      [
        'small' => [
          'label' => 'Small',
          'value' => 28,
          'properties' => ['#element_validate' => $validate],
        ],
        'large' => ['label' => 'Large', 'value' => 42],
      ],
      'title_unit',
      'px',
      DimensionFieldRange::fromPx(8, 200),
    );

    $this->assertSame(
      $validate,
      $field['inputs']['small']['#element_validate'],
    );
    $this->assertArrayNotHasKey(
      '#element_validate',
      $field['inputs']['large'],
    );
    // The label supplied per value becomes the visible input title.
    $this->assertSame('Large', $field['inputs']['large']['#title']);
  }

  /**
   * Build() is exactly the single-value case of buildGroup().
   *
   * A field built either way must carry the same container contract.
   */
  public function testBuildIsTheSingleValueCaseOfGroup(): void {
    $range = DimensionFieldRange::fromPx(0, 2560);
    $validate = ['#element_validate' => [['SomeClass', 'validate']]];

    $built = $this->builder->build(
      'width__global',
      'Site width',
      'The maximum width.',
      1400,
      'px',
      $range,
      $validate,
      ['data-apex-width-field' => 'width__global'],
    );

    $group = $this->builder->buildGroup(
      'Site width',
      'The maximum width.',
      [
        'width__global_value' => [
          'label' => 'Site width',
          'value' => 1400,
          'properties' => $validate + ['#title_display' => 'invisible'],
        ],
      ],
      'width__global_unit',
      'px',
      $range,
      ['data-apex-width-field' => 'width__global'],
    );

    // Markup objects render to the same strings; compare on those so the
    // assertion is about structure, not object identity.
    $this->assertSame(self::flatten($group), self::flatten($built));
  }

  /**
   * Renders every markup object in a render array to a string.
   *
   * Only stringable objects are normalized; the DimensionFieldRange the
   * element carries has no string form and is left as the shared instance.
   *
   * @param array<string|int, mixed> $element
   *   The render array to normalize.
   *
   * @return array<string|int, mixed>
   *   The same array with markup objects replaced by their string form.
   */
  private static function flatten(array $element): array {
    foreach ($element as $key => $value) {
      if (is_array($value)) {
        $element[$key] = self::flatten($value);
      }
      elseif ($value instanceof \Stringable) {
        $element[$key] = (string) $value;
      }
    }

    return $element;
  }

  /**
   * FromPx() derives the rem bounds instead of taking a second declaration.
   */
  public function testFromPxDerivesRemBounds(): void {
    $range = DimensionFieldRange::fromPx(0, 10);

    $this->assertSame(0, $range->minPx);
    $this->assertSame(10, $range->maxPx);
    $this->assertSame(0.0, $range->minRem);
    $this->assertSame(0.625, $range->maxRem);
    $this->assertSame(
      FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      $range->rootPx,
    );
  }

  /**
   * The rem step is a round tenth, not one px worth of rem.
   *
   * With no step the input spins by 1, useless in rem. A derived stepPx /
   * rootPx (0.0625) is awkward to hold an arrow on; a round tenth matches
   * Gutenberg's UnitControl and Chrome DevTools.
   */
  public function testFromPxDerivesUsableRemStep(): void {
    $range = DimensionFieldRange::fromPx(0, 10);

    $this->assertSame(1, $range->stepPx);
    $this->assertSame(DimensionFieldRange::DEFAULT_STEP_REM, $range->stepRem);
    $this->assertSame(0.1, $range->stepRem);

    // Deliberately not one px worth of rem.
    $this->assertNotSame(
      (float) $range->stepPx,
      $range->stepRem * $range->rootPx,
    );
  }

  /**
   * A derived step is emitted for the JS to apply on unit change.
   */
  public function testEmitsStepDataAttributes(): void {
    $field = $this->builder->build(
      'form__border_width',
      'Border width',
      'Width of the border.',
      1,
      'px',
      DimensionFieldRange::fromPx(0, 10),
    );

    $this->assertSame(1, $field['#attributes']['data-apex-dim-step-px']);
    $this->assertSame(
      0.1,
      $field['#attributes']['data-apex-dim-step-rem'],
    );
  }

  /**
   * A derived range makes the px->rem->px round trip lossless.
   *
   * The unit toggle clamps to the new unit's cap, so a hand-typed rem cap
   * below maxPx/root would shrink the value on every flip; deriving makes the
   * caps agree by construction.
   *
   * @param int $maxPx
   *   The px cap under test.
   */
  #[DataProvider('providerCaps')]
  public function testDerivedCapsRoundTripLosslessly(int $maxPx): void {
    $range = DimensionFieldRange::fromPx(0, $maxPx);

    $asRem = (float) $maxPx / $range->rootPx;
    $clampedRem = min($range->maxRem, $asRem);
    $backToPx = $clampedRem * $range->rootPx;

    $this->assertSame((float) $maxPx, (float) $backToPx);
  }

  /**
   * Provides px caps drawn from the real modules.
   *
   * @return array<string, array{int}>
   *   Test cases keyed by field description.
   */
  public static function providerCaps(): array {
    return [
      'form border width' => [10],
      'form border radius' => [50],
      'form padding' => [60],
      'width spacing' => [200],
      'site width' => [2560],
    ];
  }

  /**
   * An out-of-range stored value is clamped, never emitted as-is.
   *
   * A number element outside its own #min/#max makes HTML5 validation refuse
   * to submit the whole theme-settings form (silently, if hidden by #states).
   * Stored config can land out of range through tighter bounds, import or bad
   * earlier writes.
   *
   * @param float|int $stored
   *   The value as stored in config.
   * @param string $unit
   *   The stored unit.
   * @param float $expected
   *   The value the field must emit.
   */
  #[DataProvider('providerOutOfRange')]
  public function testClampsOutOfRangeDefaultValue(float|int $stored, string $unit, float $expected): void {
    // The apex_typography base font size: px 8-32, rem derived to 0.5-2.
    $field = $this->builder->build(
      'typography__base_size',
      'Base font size',
      'Body text size.',
      $stored,
      $unit,
      DimensionFieldRange::fromPx(8, 32),
    );

    $value = $field['inputs']['typography__base_size_value'];
    $this->assertSame($expected, $value['#default_value']);
    // The emitted value is always submittable against its own bounds.
    $this->assertGreaterThanOrEqual($value['#min'], $value['#default_value']);
    $this->assertLessThanOrEqual($value['#max'], $value['#default_value']);
  }

  /**
   * Provides out-of-range stored values per unit.
   *
   * @return array<string, array{float|int, string, float}>
   *   Test cases keyed by scenario.
   */
  public static function providerOutOfRange(): array {
    return [
      'above the px ceiling' => [90, 'px', 32.0],
      'below the px floor' => [4, 'px', 8.0],
      // A rem value is measured against the rem bound, not the px one.
      'above the rem ceiling' => [32.0, 'rem', 2.0],
      'below the rem floor' => [0.25, 'rem', 0.5],
      'in range is untouched' => [18, 'px', 18.0],
      'a boundary value is in range' => [32, 'px', 32.0],
    ];
  }

  /**
   * Every value in a group is clamped, not just the first.
   *
   * The group exists because one unit governs several numbers, so a single
   * unclamped member is enough to make the form unsubmittable.
   */
  public function testClampsEveryValueInGroup(): void {
    $field = $this->builder->buildGroup(
      'Site name font size',
      'Small and large screen sizes.',
      [
        'sm' => ['label' => 'Small', 'value' => 2000],
        'lg' => ['label' => 'Large', 'value' => 1],
      ],
      'typography__site_name_unit',
      'px',
      DimensionFieldRange::fromPx(8, 200),
    );

    $this->assertSame(200.0, $field['inputs']['sm']['#default_value']);
    $this->assertSame(8.0, $field['inputs']['lg']['#default_value']);
  }

}
