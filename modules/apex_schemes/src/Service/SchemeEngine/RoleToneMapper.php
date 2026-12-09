<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Resolves YAML role/tone rules against per-color tonal ramps.
 *
 * `OklchTonalRampBuilder` expands each of a template's 5 hex values into a
 * lightness ramp; the 5 ramps are passed here.
 *
 * Resolution order per region (later overrides earlier):
 *
 *   1. `{areaTone}.default` — baseline for any region.
 *   2. `{areaTone}.{role}` — overrides shared by a behavioral role.
 *   3. `{areaTone}.region_overrides.{regionId}` — per-region overrides that
 *      satisfy the "every background distinct" rule.
 *
 * Field values reference palettes by name + tone key, for example
 * `background: { palette: primary, tone: T20 }`, looked up as
 * `$palettes[primary][T20]`. Palette names are validated up front via
 * {@see RoleToneMapper::assertPalettesShape()}.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RoleToneMapper implements RoleToneMapperInterface {

  /**
   * Cached decoded mappings (top keys: light, dark).
   *
   * @var array<string, mixed>
   */
  private readonly array $mappings;

  /**
   * Constructs a RoleToneMapper.
   *
   * @param \Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface $fieldDefinitionProvider
   *   Field IDs for the 15 APEX color attributes.
   * @param array<string, mixed> $mappings
   *   Decoded role/tone mappings, keyed by area tone ('light', 'dark').
   */
  public function __construct(
    private readonly ColorFieldDefinitionProviderInterface $fieldDefinitionProvider,
    array $mappings,
  ) {
    $this->mappings = $mappings;
  }

  /**
   * Creates a mapper using packaged data/role_tone_mappings.yml.
   *
   * @param \Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface $fieldDefinitionProvider
   *   Field IDs for the 15 APEX color attributes.
   * @param string $appRoot
   *   Drupal application root (trailing slash stripped by join).
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Extension list to resolve the apex_schemes relative path.
   *
   * @return self
   *   Mapper with decoded YAML mappings.
   */
  public static function create(
    ColorFieldDefinitionProviderInterface $fieldDefinitionProvider,
    string $appRoot,
    ModuleExtensionList $moduleList,
  ): self {
    $relative = $moduleList->getPath('apex_schemes');
    $path = $appRoot . '/' . $relative . '/data/role_tone_mappings.yml';
    if (!is_readable($path)) {
      throw new \RuntimeException(sprintf('Role tone mappings file is not readable: %s', $path));
    }
    $raw = file_get_contents($path);
    if ($raw === FALSE) {
      throw new \RuntimeException(sprintf('Role tone mappings file could not be read: %s', $path));
    }
    /** @var array<string, mixed> $data */
    $data = Yaml::decode($raw);
    return new self($fieldDefinitionProvider, $data);
  }

  /**
   * {@inheritdoc}
   *
   * @param string $role
   *   Region role (e.g. branding, reading_area, navigation_bar).
   * @param string $areaTone
   *   Either 'light' or 'dark' (page area treatment).
   * @param array<string, mixed> $palettes
   *   Five tonal ramps, keyed by palette name.
   * @param string|null $regionId
   *   Optional region machine name.
   *
   * @return array<string, string>
   *   Field ID => hex color or the literal string 'transparent'.
   */
  public function mapToFields(
    string $role,
    string $areaTone,
    array $palettes,
    ?string $regionId = NULL,
  ): array {
    $areaTone = match ($areaTone) {
      'light', 'dark' => $areaTone,
      default => throw new \InvalidArgumentException(
        sprintf('areaTone must be "light" or "dark", got "%s".', $areaTone),
      ),
    };

    $this->assertPalettesShape($palettes);

    if (!isset($this->mappings[$areaTone]['default']) || !is_array($this->mappings[$areaTone]['default'])) {
      throw new \RuntimeException(sprintf('Missing %s.default in role tone mappings.', $areaTone));
    }

    /** @var array<string, mixed> $base */
    $base = $this->mappings[$areaTone]['default'];
    /** @var array<string, mixed> $roleOverride */
    $roleOverride = [];
    // Reserved keys inside {tone}: 'default' and 'region_overrides'. Role
    // keys are behavior categories from apex.regions.yml.
    if (
      $role !== 'default'
      && $role !== 'region_overrides'
      && isset($this->mappings[$areaTone][$role])
      && is_array($this->mappings[$areaTone][$role])
    ) {
      $roleOverride = $this->mappings[$areaTone][$role];
    }

    /** @var array<string, mixed> $regionOverride */
    $regionOverride = [];
    if ($regionId !== NULL && $regionId !== '') {
      $regionOverride = $this->readRegionOverride($areaTone, $regionId);
    }

    /** @var array<string, mixed> $merged */
    $merged = array_merge($base, $roleOverride, $regionOverride);

    return $this->resolveFields($merged, $palettes);
  }

  /**
   * Reads the per-region override block for one region.
   *
   * Returns an empty array when no override is defined so callers can
   * safely `array_merge` the result. Validates shape — the block must
   * be an array of field => spec entries.
   *
   * @param string $areaTone
   *   Either 'light' or 'dark'.
   * @param string $regionId
   *   The region machine name to look up.
   *
   * @return array<string, mixed>
   *   Field ID => palette/tone row, 'transparent', or 'inherit.*'.
   */
  private function readRegionOverride(
    string $areaTone,
    string $regionId,
  ): array {
    if (!isset($this->mappings[$areaTone]['region_overrides'])) {
      return [];
    }
    $block = $this->mappings[$areaTone]['region_overrides'];
    if (!is_array($block)) {
      return [];
    }
    if (!isset($block[$regionId]) || !is_array($block[$regionId])) {
      return [];
    }
    return $block[$regionId];
  }

  /**
   * Validates the 5 palette ramps required by v3 schemes.
   *
   * Each entry must be a tone-keyed array as produced by
   * `OklchTonalRampBuilder::build()`.
   *
   * @param array<string, mixed> $palettes
   *   Must include primary, secondary, accent, ink_light, and
   *   ink_dark — each one a ramp from the tonal ramp builder.
   */
  private function assertPalettesShape(array $palettes): void {
    foreach (PaletteRole::keys() as $name) {
      if (!isset($palettes[$name]) || !is_array($palettes[$name])) {
        throw new \InvalidArgumentException(
          sprintf(
            'Palettes must include a tonal ramp "%s" from OklchTonalRampBuilder; got: %s',
            $name,
            implode(', ', array_keys($palettes)),
          ),
        );
      }
    }
  }

  /**
   * Resolves merged YAML rows to hex or transparent for all defined fields.
   *
   * @param array<string, mixed> $merged
   *   Field ID => palette/tone row, transparent, or inherit.* string.
   * @param array<string, array<string, string>> $palettes
   *   Four palettes mapping tone keys to hex strings.
   *
   * @return array<string, string>
   *   Field ID => hex or 'transparent'.
   */
  private function resolveFields(array $merged, array $palettes): array {
    $fieldIds = array_keys($this->fieldDefinitionProvider->getFields());
    $resolved = [];

    foreach ($fieldIds as $fieldId) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fieldId)) {
        continue;
      }
      if (!array_key_exists($fieldId, $merged)) {
        throw new \RuntimeException(
          sprintf('Role tone mapping is missing field "%s".', $fieldId),
        );
      }
      $entry = $merged[$fieldId];
      if ($entry === 'transparent') {
        $resolved[$fieldId] = 'transparent';
        continue;
      }
      if (is_string($entry) && str_starts_with($entry, 'inherit.')) {
        continue;
      }
      $resolved[$fieldId] = $this->resolvePaletteTone($entry, $palettes, $fieldId);
    }

    foreach ($fieldIds as $fieldId) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fieldId)) {
        continue;
      }
      $entry = $merged[$fieldId];
      if (!is_string($entry) || !str_starts_with($entry, 'inherit.')) {
        continue;
      }
      $sourceField = substr($entry, strlen('inherit.'));
      if ($sourceField === '' || !isset($resolved[$sourceField])) {
        throw new \RuntimeException(
          sprintf('Invalid inherit target for field "%s": "%s".', $fieldId, $entry),
        );
      }
      $resolved[$fieldId] = $resolved[$sourceField];
    }

    return $resolved;
  }

  /**
   * Reads a hex from palettes using a palette + tone row.
   *
   * @param mixed $entry
   *   Expected: array{palette: string, tone: string}.
   * @param array<string, array<string, string>> $palettes
   *   Tonal palettes from the generator.
   * @param string $fieldId
   *   Field ID (for error messages).
   */
  private function resolvePaletteTone(
    mixed $entry,
    array $palettes,
    string $fieldId,
  ): string {
    if (!is_array($entry)) {
      throw new \RuntimeException(
        sprintf('Invalid mapping for field "%s": expected array or transparent/inherit.', $fieldId),
      );
    }
    if (!isset($entry['palette'], $entry['tone']) || !is_string($entry['palette']) || !is_string($entry['tone'])) {
      throw new \RuntimeException(
        sprintf('Invalid palette/tone mapping for field "%s".', $fieldId),
      );
    }
    $paletteName = $entry['palette'];
    $tone = $entry['tone'];
    if (!isset($palettes[$paletteName][$tone])) {
      throw new \InvalidArgumentException(
        sprintf(
          'Unknown palette tone %s.%s for field "%s".',
          $paletteName,
          $tone,
          $fieldId,
        ),
      );
    }
    return $palettes[$paletteName][$tone];
  }

}
