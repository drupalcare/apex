<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\GroundSet;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The theme settings page answers the same two ground questions.
 *
 * The ground rules must reach the fifty shipped templates, not only schemes
 * created by hand, so "apply the rules to any generation" holds on both
 * surfaces.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ThemeSettingsGroundSetTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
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
   * The shipped default is a real ground set, and it is the enum's own.
   *
   * The site-wide default defers to GroundSet::DEFAULT instead of repeating
   * its value, so the per-scheme and per-site defaults cannot drift apart.
   */
  public function testTheShippedDefaultIsARealGroundSet(): void {
    self::assertSame(
      GroundSet::DEFAULT,
      GroundSet::tryFrom(ApexSchemesDefaults::GROUND_SET),
      'The site-wide default is not the enum default.',
    );
    self::assertSame(
      ApexSchemesDefaults::GROUND_SET,
      ApexSchemesDefaults::SCHEMA_DEFAULTS['schemes__ground_set'],
      'The schema default and the constant disagree.',
    );
  }

  /**
   * The theme-settings select offers exactly the ground sets, and no more.
   *
   * Derived from the enum, so a ground set added without being added here
   * fails instead of shipping a select that cannot express it. Picking a
   * predefined scheme and typing five colors are the same act, so both forms
   * offer the same options.
   */
  public function testTheSelectOffersExactlyTheGroundSets(): void {
    $section = $this->container
      ->get('apex_schemes.form_builder')
      ->buildColorSchemesSection(NULL, 'light', '');

    $control = $this->groundSetControl($section);
    $options = $control['#options'];

    self::assertSame(GroundSet::values(), array_keys($options));
  }

  /**
   * A stored value the select cannot express falls back to the default.
   *
   * Includes the empty string, which must resolve to a real treatment rather
   * than leave the select showing nothing.
   */
  public function testAnUnknownStoredValueFallsBackToTheDefault(): void {
    foreach (['', 'flat', 'nonsense', NULL] as $stored) {
      $section = $this->container
        ->get('apex_schemes.form_builder')
        ->buildColorSchemesSection(NULL, 'light', $stored);

      self::assertSame(
        ApexSchemesDefaults::GROUND_SET,
        $this->groundSetControl($section)['#default_value'],
        sprintf('Stored value %s did not fall back.', var_export($stored, TRUE)),
      );
    }
  }

  /**
   * A stored ground set survives the round trip to the select.
   */
  public function testAStoredGroundSetIsSelected(): void {
    foreach (GroundSet::cases() as $set) {
      $section = $this->container
        ->get('apex_schemes.form_builder')
        ->buildColorSchemesSection(NULL, 'light', $set->value);

      self::assertSame(
        $set->value,
        $this->groundSetControl($section)['#default_value'],
      );
    }
  }

  /**
   * The Region backgrounds control, wherever the section puts it.
   *
   * It lives in the picker's `#controls`, attached as real form children
   * (pinned by the second assertion). As a `#slots` entry it would render a
   * select that never submits: FormBuilder::doBuildForm() walks
   * Element::children(), which skips '#'-prefixed keys, so the element gets no
   * `#name` and the setting silently stops saving.
   *
   * @param array<string, mixed> $section
   *   The built section.
   *
   * @return array<string, mixed>
   *   The control's render array.
   */
  private function groundSetControl(array $section): array {
    self::assertArrayHasKey('schemes__active', $section);
    self::assertArrayHasKey(
      '#controls',
      $section['schemes__active'],
      'The picker carries no controls; the two dropdowns have no home.',
    );

    $controls = $section['schemes__active']['#controls'];
    self::assertArrayHasKey('schemes__ground_set', $controls);

    $control = $controls['schemes__ground_set'];
    // Rendered inside another element, it names its own top-level parent or
    // it would submit nested and be lost.
    self::assertSame(
      ['schemes__ground_set'],
      $control['#parents'] ?? NULL,
      'The control does not declare its top-level #parents.',
    );

    return $control;
  }

}
