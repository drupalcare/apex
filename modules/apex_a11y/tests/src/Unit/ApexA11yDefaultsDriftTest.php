<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Unit;

use Drupal\apex_a11y\ApexA11yDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Guards apex_a11y skip-link defaults against schema drift.
 *
 * The runtime hook and the settings form both derive each skip link's
 * unset-fallback from ApexA11yDefaults::SKIP_LINK_DEFAULTS. This test binds
 * that map to config/schema/apex_a11y.schema.yml's default_value so the two
 * can never disagree (e.g. skip-to-main on at runtime but off in the schema).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexA11yDefaults::class)]
#[Group('apex_a11y')]
final class ApexA11yDefaultsDriftTest extends TestCase {

  /**
   * Every skip-link default equals the schema default_value.
   */
  public function testSkipLinkDefaultsMatchSchema(): void {
    $mapping = $this->schemaMapping();

    foreach (ApexA11yDefaults::SKIP_LINK_DEFAULTS as $key => $default) {
      self::assertArrayHasKey($key, $mapping, "Schema missing $key.");
      self::assertSame(
        $default,
        $mapping[$key]['default_value'] ?? NULL,
        "Skip-link default for $key drifted from the schema.",
      );
    }
  }

  /**
   * Every gated default is the value the schema restores it to.
   *
   * The reset submit handler writes these literals back when a toggle is
   * unchecked. If the schema default moved and this map did not, "reset"
   * would quietly mean "set to something else".
   */
  public function testGatedDefaultsMatchSchema(): void {
    $mapping = $this->schemaMapping();
    $gated = ApexA11yDefaults::gatedSettings();

    self::assertCount(14, $gated, 'The audit measured fourteen gated pairs.');

    foreach ($gated as $toggle => $settings) {
      self::assertArrayHasKey($toggle, $mapping, "Schema missing $toggle.");
      self::assertSame(
        'boolean',
        $mapping[$toggle]['type'] ?? NULL,
        "Gating key $toggle is not a boolean toggle.",
      );

      foreach ($settings as $key => $default) {
        self::assertArrayHasKey($key, $mapping, "Schema missing $key.");
        self::assertSame(
          $default,
          $mapping[$key]['default_value'] ?? NULL,
          "Gated default for $key drifted from the schema.",
        );
      }
    }
  }

  /**
   * Every gated text field's schema bound equals the form's `#maxlength`.
   *
   * Core enforces `#maxlength` server-side, so a schema bound above it would
   * lock the whole theme settings form on the next save. The form reads
   * TEXT_MAXLENGTH; this binds the schema to the same number: every gated
   * string declares a Length constraint, and every such constraint is the
   * constant.
   */
  public function testGatedTextBoundsMatchSchema(): void {
    $mapping = $this->schemaMapping();
    $checked = 0;

    foreach (ApexA11yDefaults::gatedSettings() as $settings) {
      foreach (array_keys($settings) as $key) {
        self::assertArrayHasKey($key, $mapping, "Schema missing $key.");
        self::assertSame(
          ApexA11yDefaults::TEXT_MAXLENGTH,
          $mapping[$key]['constraints']['Length']['max'] ?? NULL,
          "Length bound for $key drifted from TEXT_MAXLENGTH.",
        );
        $checked++;
      }
    }

    self::assertSame(14, $checked, 'All fourteen gated strings were checked.');
  }

  /**
   * No string in the schema declares a bound other than the constant.
   *
   * The check above walks the gated map, so a string key added to the schema
   * but never gated would escape it. This walks the schema instead — the
   * direction that catches a second bound appearing rather than an existing
   * one moving.
   */
  public function testNoSchemaStringDeclaresAnotherBound(): void {
    foreach ($this->schemaMapping() as $key => $declaration) {
      $max = $declaration['constraints']['Length']['max'] ?? NULL;

      if ($max === NULL) {
        continue;
      }

      self::assertSame(
        ApexA11yDefaults::TEXT_MAXLENGTH,
        $max,
        "Schema key $key declares a Length bound of its own.",
      );
    }
  }

  /**
   * Every string the schema declares is gated by exactly one toggle.
   *
   * Catches a stored text field that no toggle resets: a label added to the
   * schema but not to `gatedSettings()` would outlive its checkbox and
   * reappear when the box is re-ticked, and the count assertion above would
   * not notice. Every string this module stores is an optional override, so
   * "gated by a toggle" holds for all of them by design.
   */
  public function testEverySchemaStringIsGatedByAToggle(): void {
    $strings = [];
    foreach ($this->schemaMapping() as $key => $declaration) {
      if (in_array($declaration['type'] ?? NULL, ['string', 'label', 'text'], TRUE)) {
        $strings[] = $key;
      }
    }

    $gated = [];
    foreach (ApexA11yDefaults::gatedSettings() as $settings) {
      foreach (array_keys($settings) as $key) {
        $gated[] = $key;
      }
    }

    // Control: two empty lists compare equal and measure nothing.
    self::assertNotEmpty($strings, 'The schema declares no string keys.');
    self::assertSame(
      count($gated),
      count(array_unique($gated)),
      'A setting is gated by more than one toggle, so unchecking either one '
      . 'would clear a value the other still claims.',
    );

    sort($strings);
    sort($gated);
    self::assertSame($strings, $gated, sprintf(
      'Stored strings that no toggle resets: %s. Gated keys the schema does '
      . 'not declare: %s.',
      implode(', ', array_diff($strings, $gated)) ?: 'none',
      implode(', ', array_diff($gated, $strings)) ?: 'none',
    ));
  }

  /**
   * The two maps never claim the same key.
   *
   * A skip-link toggle gates nothing, so listing one as a gating key would ask
   * the reset to restore a setting that does not exist.
   */
  public function testSkipLinksAreNotGatingToggles(): void {
    self::assertSame(
      [],
      array_intersect_key(
        ApexA11yDefaults::gatedSettings(),
        ApexA11yDefaults::SKIP_LINK_DEFAULTS,
      ),
    );
  }

  /**
   * The parsed theme-settings mapping from the module's schema file.
   *
   * @return array<string, array<string, mixed>>
   *   Setting key => its schema declaration.
   */
  private function schemaMapping(): array {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_a11y.schema.yml';
    $schema = Yaml::parseFile($schemaFile, Yaml::PARSE_CUSTOM_TAGS);

    return $schema['apex_apex_a11y.theme_settings']['mapping'] ?? [];
  }

}
