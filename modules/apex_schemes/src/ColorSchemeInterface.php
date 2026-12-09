<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface for color scheme entities.
 *
 * Color schemes store color configurations for all regions in the
 * APEX theme. These can be created manually, generated via AI,
 * or imported from other sources.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeInterface extends ConfigEntityInterface {

  /**
   * Gets the scheme description.
   *
   * @return string|null
   *   The description, or NULL if not set.
   */
  public function getDescription(): ?string;

  /**
   * Sets the scheme description.
   *
   * @param string $description
   *   The description.
   *
   * @return $this
   */
  public function setDescription(string $description): self;

  /**
   * Gets the scheme weight.
   *
   * @return int
   *   The weight for sorting purposes.
   */
  public function getWeight(): int;

  /**
   * Sets the scheme weight.
   *
   * @param int $weight
   *   The weight.
   *
   * @return $this
   */
  public function setWeight(int $weight): self;

  /**
   * Gets the created timestamp.
   *
   * @return int
   *   The Unix timestamp when the scheme was created.
   */
  public function getCreatedTime(): int;

  /**
   * Gets the changed timestamp.
   *
   * @return int
   *   The Unix timestamp when the scheme was last changed.
   */
  public function getChangedTime(): int;

  /**
   * Sets the changed timestamp.
   *
   * @param int $timestamp
   *   The Unix timestamp.
   *
   * @return $this
   */
  public function setChangedTime(int $timestamp): self;

  /**
   * Gets all region colors.
   *
   * @return array<int|string, mixed>
   *   An associative array of region IDs to color arrays.
   */
  public function getRegions(): array;

  /**
   * Sets all region colors.
   *
   * @param array<int|string, mixed> $regions
   *   An associative array of region IDs to color arrays.
   *
   * @return $this
   */
  public function setRegions(array $regions): self;

  /**
   * Gets colors for a specific region.
   *
   * @param string $regionId
   *   The region machine name.
   *
   * @return array<string, string>|null
   *   The color array for the region, or NULL if not set.
   */
  public function getRegionColors(string $regionId): ?array;

  /**
   * Sets colors for a specific region.
   *
   * @param string $regionId
   *   The region machine name.
   * @param array<string, string> $colors
   *   The color array with 15 CSS variable values.
   *
   * @return $this
   */
  public function setRegionColors(string $regionId, array $colors): self;

  /**
   * Gets a specific color value from a region.
   *
   * @param string $regionId
   *   The region machine name.
   * @param string $colorKey
   *   The color key (e.g., 'background', 'text', 'link').
   *
   * @return string|null
   *   The color value, or NULL if not set.
   */
  public function getColorValue(
    string $regionId,
    string $colorKey,
  ): ?string;

  /**
   * Sets a specific color value for a region.
   *
   * @param string $regionId
   *   The region machine name.
   * @param string $colorKey
   *   The color CSS variable key.
   * @param string $value
   *   The color value.
   *
   * @return $this
   */
  public function setColorValue(
    string $regionId,
    string $colorKey,
    string $value,
  ): self;

  /**
   * Checks if the scheme has any colors defined.
   *
   * @return bool
   *   TRUE if at least one color is defined.
   */
  public function hasColors(): bool;

  /**
   * Gets the URI for the generated CSS file.
   *
   * @return string
   *   The public file URI for this scheme's CSS.
   */
  public function getCssFileUri(): string;

  /**
   * Gets the generation method used to create this scheme.
   *
   * @return string
   *   The generation method: 'scheme_engine' or 'ai'.
   */
  public function getGenerationMethod(): string;

  /**
   * Sets the generation method.
   *
   * @param string $method
   *   The generation method: 'scheme_engine' or 'ai'.
   *
   * @return $this
   */
  public function setGenerationMethod(string $method): self;

  /**
   * Gets the AI provider used if scheme was AI-generated.
   *
   * @return string|null
   *   The AI provider ('claude' or 'openai'), or NULL.
   */
  public function getAiProvider(): ?string;

  /**
   * Sets the AI provider.
   *
   * @param string|null $provider
   *   The AI provider, or NULL.
   *
   * @return $this
   */
  public function setAiProvider(?string $provider): self;

  /**
   * Gets the color harmony type.
   *
   * @return string|null
   *   The harmony type, or NULL.
   */
  public function getHarmonyType(): ?string;

  /**
   * Sets the color harmony type.
   *
   * @param string|null $type
   *   The harmony type, or NULL.
   *
   * @return $this
   */
  public function setHarmonyType(?string $type): self;

  /**
   * Gets the v3 scheme engine palette.
   *
   * @return array<string, string>
   *   Map of palette role to hex. Keys: primary, secondary, accent,
   *   ink_light, ink_dark. Empty when scheme_engine is unused.
   */
  public function getEnginePalette(): array;

  /**
   * Sets the v3 scheme engine palette.
   *
   * @param array<string, string> $palette
   *   Five-key palette map.
   *
   * @return $this
   */
  public function setEnginePalette(array $palette): self;

  /**
   * Gets the page mode.
   *
   * A property of the scheme, read by every generation method.
   *
   * @return string
   *   One of light, dark, mixed.
   */
  public function getSchemeMode(): string;

  /**
   * Sets the page mode.
   *
   * @param string $mode
   *   One of light, dark, mixed.
   *
   * @return $this
   */
  public function setSchemeMode(string $mode): self;

  /**
   * Gets the ground set: how much hue the 32 backgrounds carry.
   *
   * Orthogonal to the mode: mode picks the band each region reads from, this
   * picks the ground set supplying the color.
   *
   * @return \Drupal\apex_schemes\GroundSet
   *   Neutral (the published reference), tinted (from this scheme's primary
   *   hue), or random (left to the generation method).
   */
  public function getGroundSet(): GroundSet;

  /**
   * Sets the ground set.
   *
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The ground set to store.
   *
   * @return $this
   */
  public function setGroundSet(GroundSet $set): self;

}
