<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Kernel;

use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the bounds this module's GENERATED schema carries onto every region.
 *
 * This module declares no `config/schema/*.yml` for its region keys:
 * `ApexRegionBackgroundsConfigSchema` builds them at runtime in
 * `hook_config_schema_info_alter()` (18 regions x 12 properties). Bounded
 * properties carry a `Length` or `Range` the settings form also enforces;
 * without a constraint on the storage side a legal `drush cset` or config
 * import comes back as that field's `#default_value` and locks every later
 * save of the theme-settings form.
 *
 * The unconstrained properties are the control: a generator that stopped
 * emitting constraints satisfies an absence-only test, and one that bolted a
 * bound onto everything satisfies a presence-only test.
 */
#[Group('apex_region_backgrounds')]
#[RunTestsInSeparateProcesses]
final class GeneratedSchemaBoundDriftTest extends KernelTestBase {

  /**
   * The schema type the generator writes into.
   */
  private const TYPE = 'apex_theme.settings';

  /**
   * A representative region — the generator treats all 18 identically.
   */
  private const REGION = 'header';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_region_backgrounds',
  ];

  /**
   * The hex pattern both color properties carry.
   */
  private const HEX = '/^(#[0-9a-fA-F]{6})?$/';

  /**
   * The ten bounded properties carry exactly the bound the form enforces.
   *
   * The two hex properties carry the empty-allowing hex `Regex` every APEX hex
   * key carries, and the three enums carry `Choice` from the loader's own
   * ALLOWED_* lists.
   */
  public function testTheBoundedPropertiesCarryTheirConstraint(): void {
    $choice = static fn(array $choices): array => [
      'Choice' => ['choices' => $choices],
    ];
    $hex = ['Length' => ['max' => 7], 'Regex' => ['pattern' => self::HEX]];
    $expected = [
      'color_hex' => $hex,
      'color_opacity' => ['Range' => ['min' => 0, 'max' => 100]],
      'gradient_angle' => ['Range' => ['min' => 0, 'max' => 360]],
      'gradient_color_2' => $hex,
      'gradient_opacity_2' => ['Range' => ['min' => 0, 'max' => 100]],
      'image_position_x' => ['Range' => ['min' => 0, 'max' => 100]],
      'image_position_y' => ['Range' => ['min' => 0, 'max' => 100]],
      'image_size' => $choice(RegionBackgroundSettingsLoader::ALLOWED_SIZE),
      'image_repeat' => $choice(RegionBackgroundSettingsLoader::ALLOWED_REPEAT),
      'blend_mode' => $choice(
        RegionBackgroundSettingsLoader::ALLOWED_BLEND_MODE,
      ),
    ];

    $checked = 0;
    foreach ($expected as $property => $constraint) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($property)) {
        continue;
      }
      $this->assertSame(
        $constraint,
        $this->constraintFor($property),
        "region_backgrounds__" . self::REGION . "__{$property} must carry "
        . 'its bound in the generated schema, or a legal stored value locks '
        . 'the form.',
      );
      $checked++;
    }

    $this->assertSame(10, $checked, 'All ten bounded properties checked.');
  }

  /**
   * The other two properties carry no bound, which is deliberate.
   *
   * The control for the test above: it fails if the generator starts bolting
   * a constraint onto everything.
   */
  public function testTheUnboundedPropertiesStayUnbounded(): void {
    $properties = [
      'gradient_on',
      'image_file_uri',
    ];
    foreach ($properties as $property) {
      $this->assertSame(
        [],
        $this->constraintFor($property),
        "region_backgrounds__" . self::REGION
        . "__{$property} is deliberately unbounded.",
      );
    }

    // Control: the same reader still finds a real constraint.
    $this->assertNotSame([], $this->constraintFor('color_hex'));
  }

  /**
   * Every one of the 18 regions gets the same treatment, not just the first.
   */
  public function testEveryRegionIsGeneratedWithTheSameBounds(): void {
    $definition = \Drupal::service('config.typed')->getDefinition(self::TYPE);
    $mapping = $definition['mapping'] ?? [];

    $bounded = 0;
    foreach ($mapping as $key => $value) {
      if (!is_string($key) || !str_starts_with($key, 'region_backgrounds__')) {
        continue;
      }
      if (str_ends_with($key, '__color_hex')) {
        $this->assertSame(
          ['Length' => ['max' => 7], 'Regex' => ['pattern' => self::HEX]],
          $value['constraints'] ?? [],
          "{$key} must carry the same bound as every other region's.",
        );
        $bounded++;
      }
    }

    $this->assertGreaterThanOrEqual(
      18,
      $bounded,
      'Expected one color_hex per region; a smaller number means the '
      . 'generator skipped regions rather than that the bound is wrong.',
    );
  }

  /**
   * The constraint array the generated schema carries for one property.
   *
   * @param string $property
   *   The property suffix.
   *
   * @return array<string, mixed>
   *   The constraints, or an empty array when none are declared.
   */
  private function constraintFor(string $property): array {
    $definition = \Drupal::service('config.typed')->getDefinition(self::TYPE);
    $key = 'region_backgrounds__' . self::REGION . '__' . $property;
    $constraints = $definition['mapping'][$key]['constraints'] ?? [];

    return is_array($constraints) ? $constraints : [];
  }

}
