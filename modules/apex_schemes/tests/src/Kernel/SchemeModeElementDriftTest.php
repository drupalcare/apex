<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the custom-scheme Page mode field to the shared element.
 *
 * `SchemeModeOptions::element()` owns the Page mode control: title, options,
 * help text and the coercion of the stored value. The theme-settings picker
 * and the custom-scheme form both use it, so the help text is one sentence
 * for both. This fails when the form's field differs from the shared element
 * in anything but `#weight`, which places it among its siblings.
 *
 * Kernel, not Unit: the form's `form()` reads about fifteen services, and a
 * mock of each would test the mocks. The real form is built here, unprocessed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeModeElementDriftTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * Stored modes, including one the entity must coerce.
   *
   * @return array<string, array{string}>
   *   The stored `scheme_mode` value.
   */
  public static function storedModes(): array {
    return [
      'light' => ['light'],
      'dark' => ['dark'],
      'mixed' => ['mixed'],
      'not a mode' => ['sepia'],
    ];
  }

  /**
   * The form's Page mode field is the shared element plus a weight.
   */
  #[DataProvider('storedModes')]
  public function testThePageModeFieldIsTheSharedElement(string $stored): void {
    $entity = ColorScheme::create([
      'id' => 'drift_probe',
      'label' => 'Drift probe',
      'scheme_mode' => $stored,
    ]);

    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('color_scheme', 'edit')
      ->setEntity($entity);
    $form = $formObject->buildForm([], new FormState());

    self::assertArrayHasKey('scheme_mode', $form['basic']);
    $field = $form['basic']['scheme_mode'];

    self::assertSame(
      20,
      $field['#weight'] ?? NULL,
      'The Page mode field lost its place among the basic fields.',
    );
    unset($field['#weight']);

    $expected = $this->container->get(SchemeModeOptionsInterface::class)
      ->element($entity->getSchemeMode());

    // Control: an empty shared element would make the comparison vacuous.
    self::assertNotSame('', (string) ($expected['#description'] ?? ''));
    self::assertCount(3, $expected['#options']);

    self::assertSame(
      self::flatten($expected),
      self::flatten($field),
      'The custom-scheme Page mode field was built by hand instead of from '
      . 'SchemeModeOptions::element().',
    );
  }

  /**
   * Casts translatable markup to strings, so two elements compare by value.
   *
   * @param array<array-key, mixed> $element
   *   A render element.
   *
   * @return array<array-key, mixed>
   *   The same element with every object cast to its string.
   */
  private static function flatten(array $element): array {
    $flat = [];
    foreach ($element as $key => $value) {
      $flat[$key] = match (TRUE) {
        is_array($value) => self::flatten($value),
        $value instanceof \Stringable => (string) $value,
        default => $value,
      };
    }
    ksort($flat);

    return $flat;
  }

}
