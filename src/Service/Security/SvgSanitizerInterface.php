<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Interface for SVG sanitization service.
 *
 * Provides methods to sanitize SVG markup to prevent XSS attacks.
 * Uses an allowlist-based approach following OWASP recommendations.
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SvgSanitizerInterface {

  /**
   * Sanitizes SVG markup by removing dangerous elements and attributes.
   *
   * @param string $svg
   *   The raw SVG markup to sanitize.
   *
   * @return string
   *   The sanitized SVG markup, or empty string if unsafe.
   */
  public function sanitize(string $svg): string;

  /**
   * Validates if SVG markup is safe without modifying it.
   *
   * @param string $svg
   *   The SVG markup to validate.
   *
   * @return bool
   *   TRUE if the SVG is valid and safe, FALSE otherwise.
   */
  public function isValidSvg(string $svg): bool;

}
