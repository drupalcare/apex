<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps apex_form's dimension numbers agreeing across all four layers.
 *
 * Guards against schema `Range` and form `#max` disagreeing: a value between
 * the two caps would validate, render, then be silently clamped the next time
 * the owner saved any form setting.
 *
 * @group apex_form
 */
#[CoversClass(ApexFormDefaults::class)]
#[Group('apex_form')]
final class ApexFormDefaultsDriftTest extends TestCase {

  /**
   * Returns the module's theme-settings schema mapping.
   *
   * @return array<string, mixed>
   *   The mapping, key => definition.
   */
  private function mapping(): array {
    $path = dirname(__DIR__, 3) . '/config/schema/apex_form.schema.yml';
    $this->assertFileExists($path, 'The module ships a config schema.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);

    foreach ($decoded as $type => $definition) {
      if (!is_string($type)) {
        continue;
      }
      if (str_contains((string) $type, 'theme_settings')) {
        $this->assertIsArray($definition['mapping'] ?? NULL);
        return $definition['mapping'];
      }
    }
    $this->fail('The module declares a theme_settings type.');
  }

  /**
   * The schema Range matches the declared px bounds, for every dimension.
   */
  public function testSchemaRangeMatchesTheDeclaredBounds(): void {
    $mapping = $this->mapping();

    foreach (ApexFormDefaults::PX_RANGES as $stem => $bounds) {
      $key = $stem . '_value';
      $this->assertArrayHasKey($key, $mapping, sprintf('%s is declared.', $key));

      $range = $mapping[$key]['constraints']['Range'] ?? NULL;
      $this->assertIsArray($range, sprintf('%s constrains its Range.', $key));

      $this->assertSame(
        $bounds['min'],
        $range['min'] ?? NULL,
        sprintf('%s min matches ApexFormDefaults.', $key)
      );
      $this->assertSame(
        $bounds['max'],
        $range['max'] ?? NULL,
        sprintf(
          '%s max matches ApexFormDefaults. A schema bound wider than the '
          . 'form can reach lets a value into config that the form then '
          . 'silently clamps away on the next save.',
          $key
        )
      );
    }
  }

  /**
   * The schema default matches the owner's default.
   *
   * Pinned so the halves cannot drift apart.
   */
  public function testSchemaDefaultsMatchTheOwner(): void {
    $mapping = $this->mapping();

    $expected = [
      'form__border_width_value' => ApexFormDefaults::BORDER_WIDTH,
      'form__border_radius_value' => ApexFormDefaults::BORDER_RADIUS,
      'form__padding_inline_value' => ApexFormDefaults::PADDING_INLINE,
      'form__padding_block_value' => ApexFormDefaults::PADDING_BLOCK,
    ];

    foreach ($expected as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertEqualsWithDelta(
        (float) $value,
        (float) ($mapping[$key]['default_value'] ?? -1),
        0.001,
        sprintf('%s default matches ApexFormDefaults.', $key)
      );
    }
  }

  /**
   * The interface constants derive from the owner rather than restating it.
   *
   * They stay constants for existing call sites but carry the owner's value.
   */
  public function testInterfaceConstantsDeriveFromTheOwner(): void {
    $this->assertSame(
      ApexFormDefaults::BORDER_WIDTH,
      FormElementsFormBuilderInterface::DEFAULT_BORDER_WIDTH
    );
    $this->assertSame(
      ApexFormDefaults::BORDER_RADIUS,
      FormElementsFormBuilderInterface::DEFAULT_BORDER_RADIUS
    );
    $this->assertSame(
      ApexFormDefaults::PADDING_INLINE,
      FormElementsFormBuilderInterface::DEFAULT_PADDING_X
    );
    $this->assertSame(
      ApexFormDefaults::PADDING_BLOCK,
      FormElementsFormBuilderInterface::DEFAULT_PADDING_Y
    );
    $this->assertSame(
      ApexFormDefaults::UNIT,
      FormElementsFormBuilderInterface::DEFAULT_BORDER_WIDTH_UNIT
    );
  }

  /**
   * Every default sits inside its own declared range.
   *
   * A default outside its bounds would be clamped on the first form save.
   */
  public function testEveryDefaultIsInsideItsOwnRange(): void {
    $defaults = [
      'form__border_width' => ApexFormDefaults::BORDER_WIDTH,
      'form__border_radius' => ApexFormDefaults::BORDER_RADIUS,
      'form__padding_inline' => ApexFormDefaults::PADDING_INLINE,
      'form__padding_block' => ApexFormDefaults::PADDING_BLOCK,
    ];

    foreach ($defaults as $stem => $value) {
      if (!is_string($stem)) {
        continue;
      }
      $bounds = ApexFormDefaults::rangeFor($stem);
      $this->assertGreaterThanOrEqual($bounds['min'], $value, $stem);
      $this->assertLessThanOrEqual($bounds['max'], $value, $stem);
    }
  }

  /**
   * Every declared minimum is zero, which the render path assumes.
   *
   * `sanitizeDimension()` builds its clamp with `fromPx(0, $max)`: the floor
   * is a literal 0 because the signature carries only a max. A nonzero min
   * would clamp to 0 at render while the form refused anything below it, so
   * raising a minimum must fail here.
   */
  public function testEveryDeclaredMinimumIsZero(): void {
    foreach (ApexFormDefaults::PX_RANGES as $stem => $bounds) {
      if (!is_string($stem)) {
        continue;
      }
      $this->assertSame(
        0,
        $bounds['min'],
        sprintf(
          '%s has a non-zero minimum. sanitizeDimension() hardcodes a floor '
          . 'of 0, so this bound must be threaded into the render path '
          . 'before it can be used.',
          $stem
        )
      );
    }
  }

  /**
   * Asking for an undeclared stem fails loudly rather than returning nothing.
   */
  public function testAnUndeclaredStemThrows(): void {
    $this->expectException(\InvalidArgumentException::class);
    ApexFormDefaults::rangeFor('form__not_a_real_setting');
  }

}
