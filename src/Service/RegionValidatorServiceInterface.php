<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

/**
 * Interface for Region Validator Service.
 *
 * Fixes Drupal bug where regions appear to have content but render empty.
 * Validates if a region actually has renderable content before printing
 * wrappers.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionValidatorServiceInterface {

  /**
   * Check if a region has actual renderable content.
   *
   * @param string $regionName
   *   The region machine name (e.g., 'title', 'sidebar_first').
   * @param array<string, mixed> $pageArray
   *   The page render array from Twig (typically the 'page' variable).
   *
   * @return bool
   *   TRUE if region has content, FALSE if empty or non-existent.
   */
  public function hasContent(string $regionName, array $pageArray): bool;

  /**
   * Check multiple regions at once.
   *
   * @param string[] $regionNames
   *   Array of region machine names to check.
   * @param array<string, mixed> $pageArray
   *   The page render array.
   *
   * @return array<string, bool>
   *   Associative array of region_name => bool.
   */
  public function checkMultiple(array $regionNames, array $pageArray): array;

}
