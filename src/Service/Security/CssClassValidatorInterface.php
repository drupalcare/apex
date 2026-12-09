<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Interface for CSS class validation service.
 *
 * Provides methods to validate and sanitize CSS class strings
 * to prevent XSS and CSS injection attacks.
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CssClassValidatorInterface {

  /**
   * Validates and sanitizes a CSS class string.
   *
   * Removes any invalid characters or dangerous patterns from CSS classes.
   *
   * @param string $classes
   *   The raw CSS class string (space-separated).
   *
   * @return string
   *   The sanitized CSS class string with only valid classes.
   */
  public function sanitize(string $classes): string;

  /**
   * Checks if a CSS class string is valid.
   *
   * @param string $classes
   *   The CSS class string to validate.
   *
   * @return bool
   *   TRUE if all classes are valid, FALSE otherwise.
   */
  public function isValid(string $classes): bool;

  /**
   * Returns the tokens ::sanitize() would drop from the given string.
   *
   * Lets a settings form tell the builder what it discarded instead of
   * saving silently.
   *
   * @param string $classes
   *   The raw space-separated class string as typed.
   *
   * @return list<string>
   *   The rejected tokens, in the order they were typed, de-duplicated.
   *   Empty when every token survives.
   */
  public function getRejectedClasses(string $classes): array;

}
