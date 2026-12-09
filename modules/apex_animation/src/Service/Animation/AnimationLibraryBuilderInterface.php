<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

/**
 * Interface for Animation Library Builder service.
 *
 * Builds dynamic library definitions for animation CSS files.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AnimationLibraryBuilderInterface {

  /**
   * Builds all animation library definitions.
   *
   * Used by hook_library_info_build() to dynamically generate libraries.
   *
   * @return array<string, array<string, mixed>>
   *   Array of library definitions keyed by library name.
   */
  public function buildAllLibraries(): array;

  /**
   * Builds a gradient library definition.
   *
   * @param string $gradientId
   *   The gradient ID (e.g., 'aurora-wave').
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildGradientLibrary(string $gradientId): array;

  /**
   * Builds the text animation base library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildTextAnimationBaseLibrary(): array;

  /**
   * Builds the region border animation library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildRegionBorderLibrary(): array;

  /**
   * Builds the region hover animation library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildRegionHoverLibrary(): array;

  /**
   * Builds the page load animation library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildPageLoadLibrary(): array;

  /**
   * Builds the scroll opacity animation library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildScrollOpacityLibrary(): array;

  /**
   * Builds the view transitions library definition.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildViewTransitionsLibrary(): array;

  /**
   * Gets the assets path for this module.
   *
   * @return string
   *   The relative path to the assets directory.
   */
  public function getAssetsPath(): string;

}
