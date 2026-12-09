<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

use Drupal\Core\Render\Element;

/**
 * Service to validate if regions have actual renderable content.
 *
 * Fixes Drupal bug where empty render arrays pass truthiness checks
 * but render nothing, causing empty wrapper divs to appear.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionValidatorService implements RegionValidatorServiceInterface {

  /**
   * Constructs a RegionValidatorService object.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function hasContent(string $regionName, array $pageArray): bool {
    // Only apply enhanced validation for APEX themes.
    if (!$this->themeDetection->isApexTheme()) {
      // Fallback to simple check for non-APEX themes.
      return !empty($pageArray[$regionName]);
    }

    // Region doesn't exist.
    if (!isset($pageArray[$regionName])) {
      return FALSE;
    }

    $region = $pageArray[$regionName];

    // Empty array.
    if (empty($region)) {
      return FALSE;
    }

    // Not a render array.
    if (!is_array($region)) {
      return FALSE;
    }

    // Check if region is explicitly marked as empty.
    if (isset($region['#printed']) && $region['#printed'] === TRUE) {
      return FALSE;
    }

    // Check if region has renderable children.
    $children = Element::children($region);
    if (empty($children)) {
      return FALSE;
    }

    // Check if any child has actual content.
    foreach ($children as $key) {
      if ($this->hasRenderableContent($region[$key])) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function checkMultiple(array $regionNames, array $pageArray): array {
    $results = [];
    foreach ($regionNames as $regionName) {
      $results[$regionName] = $this->hasContent($regionName, $pageArray);
    }
    return $results;
  }

  /**
   * Check if a render array element has actual renderable content.
   *
   * @param mixed $element
   *   The render array element to check.
   *
   * @return bool
   *   TRUE if element has renderable content.
   */
  private function hasRenderableContent(mixed $element): bool {
    // Not an array.
    if (!is_array($element)) {
      return !empty($element);
    }

    // Check for #access = FALSE.
    if (isset($element['#access']) && $element['#access'] === FALSE) {
      return FALSE;
    }

    // Check for #printed = TRUE.
    if (isset($element['#printed']) && $element['#printed'] === TRUE) {
      return FALSE;
    }

    // Has #markup.
    if (isset($element['#markup']) && $element['#markup'] !== '') {
      return TRUE;
    }

    // Has #plain_text.
    if (isset($element['#plain_text']) && $element['#plain_text'] !== '') {
      return TRUE;
    }

    // Has #children.
    if (isset($element['#children']) && $element['#children'] !== '') {
      return TRUE;
    }

    // Has renderable children.
    $children = Element::children($element);
    if (!empty($children)) {
      foreach ($children as $key) {
        if ($this->hasRenderableContent($element[$key])) {
          return TRUE;
        }
      }
    }

    // Has a theme hook (likely renderable)
    if (isset($element['#theme']) || isset($element['#type'])) {
      return TRUE;
    }

    return FALSE;
  }

}
