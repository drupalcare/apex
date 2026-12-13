<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex_layout_builder\ApexLayoutBuilderDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the breakpoint numbers to a single owner.
 *
 * The theme-level breakpoint keys need a `Range` and `default_value`
 * matching the per-section key and the plugin constants; otherwise an
 * out-of-domain breakpoint is accepted into config and only clamped at
 * render, so stored and rendered values disagree.
 *
 * @group apex_layout_builder
 */
#[CoversClass(ApexLayoutBuilderDefaults::class)]
#[Group('apex_layout_builder')]
final class ApexLayoutBuilderDefaultsTest extends TestCase {

  /**
   * Returns the decoded module schema.
   *
   * @return array<string, mixed>
   *   The parsed schema file.
   */
  private function schema(): array {
    $path = dirname(__DIR__, 3) . '/config/schema/apex_layout_builder.schema.yml';
    $this->assertFileExists($path, 'The module ships a config schema.');
    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    return $decoded;
  }

  /**
   * Every theme-level breakpoint key declares the owner's default and Range.
   */
  public function testThemeSettingKeysMatchTheDefaults(): void {
    $mapping = $this->schema()['apex_apex_layout_builder.theme_settings']['mapping'] ?? NULL;
    $this->assertIsArray($mapping, 'The theme_settings type declares a mapping.');

    foreach (ApexLayoutBuilderDefaults::breakpointKeys() as $columns => $key) {
      $this->assertArrayHasKey(
        $key,
        $mapping,
        sprintf('The %d-column breakpoint key is declared in schema.', $columns)
      );

      $definition = $mapping[$key];
      $this->assertSame(
        ApexLayoutBuilderDefaults::COLLAPSE_BREAKPOINT,
        $definition['default_value'] ?? NULL,
        sprintf('%s declares the shared default.', $key)
      );

      // The Range is the guard at the config boundary.
      $range = $definition['constraints']['Range'] ?? NULL;
      $this->assertIsArray($range, sprintf('%s constrains its Range.', $key));
      $this->assertSame(
        ApexLayoutBuilderDefaults::BREAKPOINT_MIN,
        $range['min'] ?? NULL,
        sprintf('%s uses the shared minimum.', $key)
      );
      $this->assertSame(
        ApexLayoutBuilderDefaults::BREAKPOINT_MAX,
        $range['max'] ?? NULL,
        sprintf('%s uses the shared maximum.', $key)
      );
    }
  }

  /**
   * The per-section key agrees with the theme-level keys it defaults from.
   *
   * A section inherits the theme-level value, so it must not accept a wider
   * range than the theme setting can produce.
   */
  public function testPerSectionKeyUsesTheSameRange(): void {
    $schema = $this->schema();

    $found = NULL;
    foreach ($schema as $definition) {
      if (isset($definition['mapping']['collapse_breakpoint'])) {
        $found = $definition['mapping']['collapse_breakpoint'];
        break;
      }
    }
    $this->assertIsArray($found, 'A per-section collapse_breakpoint is declared.');

    $range = $found['constraints']['Range'] ?? NULL;
    $this->assertIsArray($range, 'The per-section key constrains its Range.');
    $this->assertSame(ApexLayoutBuilderDefaults::BREAKPOINT_MIN, $range['min'] ?? NULL);
    $this->assertSame(ApexLayoutBuilderDefaults::BREAKPOINT_MAX, $range['max'] ?? NULL);
  }

  /**
   * The key names the plugin builds at runtime are the ones schema declares.
   *
   * ApexLayoutBase composes the key as
   * 'layout_builder__' . $columns . 'col_collapse_breakpoint', so a schema-only
   * rename would silently stop the setting applying.
   */
  public function testKeyNamesMatchTheRuntimeComposition(): void {
    foreach (ApexLayoutBuilderDefaults::breakpointKeys() as $columns => $key) {
      $this->assertSame(
        'layout_builder__' . $columns . 'col_collapse_breakpoint',
        $key,
        'The registry name matches what the plugin composes at runtime.'
      );
    }
  }

  /**
   * The bounds are the parent's fact, not this module's copy of it.
   *
   * `BREAKPOINT_MIN`/`MAX` are declared as
   * `SiteBreakpointServiceInterface::MIN_BREAKPOINT`/`MAX_BREAKPOINT`, so this
   * comparison is a tautology that fails only if someone replaces the
   * derivation with a literal `320`/`1400`.
   *
   * `COLLAPSE_BREAKPOINT` is deliberately not tied to the parent: 992 is this
   * module's own choice inside the shared domain.
   */
  public function testTheBoundsDeriveFromTheParent(): void {
    $this->assertSame(
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      ApexLayoutBuilderDefaults::BREAKPOINT_MIN,
      'The minimum must DERIVE from the parent, never restate it.'
    );
    $this->assertSame(
      SiteBreakpointServiceInterface::MAX_BREAKPOINT,
      ApexLayoutBuilderDefaults::BREAKPOINT_MAX,
      'The maximum must DERIVE from the parent, never restate it.'
    );

    // The module's own default has to sit inside the domain.
    $this->assertGreaterThanOrEqual(
      ApexLayoutBuilderDefaults::BREAKPOINT_MIN,
      ApexLayoutBuilderDefaults::COLLAPSE_BREAKPOINT
    );
    $this->assertLessThanOrEqual(
      ApexLayoutBuilderDefaults::BREAKPOINT_MAX,
      ApexLayoutBuilderDefaults::COLLAPSE_BREAKPOINT
    );
  }

}
