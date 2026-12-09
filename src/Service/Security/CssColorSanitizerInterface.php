<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Validates and sanitizes CSS color values before they reach a style sheet.
 *
 * The single canonical guard for any config- or user-supplied color that is
 * emitted into inline CSS (`<style>` / inline `style` custom properties). It
 * rejects CSS-injection payloads (`;`, `{`, `}`, `url()`, `expression()`,
 * `javascript:`, `data:`, control characters) and accepts only known color
 * formats: hex (3/6/8-digit), the safe keyword set, CSS system colors, and the
 * `rgb()/hsl()/color-mix()` functions (gradients opt-in).
 *
 * Hex validation delegates to core `\Drupal\Component\Utility\Color` — APEX
 * only adds the 8-digit `#rrggbbaa` form core does not cover.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CssColorSanitizerInterface {

  /**
   * Validates and sanitizes a CSS color value.
   *
   * @param string $value
   *   The raw color value.
   * @param bool $allowGradients
   *   Whether CSS gradient functions are permitted.
   *
   * @return string|null
   *   The sanitized value, or NULL if it is not a safe, known color.
   */
  public function sanitize(
    string $value,
    bool $allowGradients = FALSE,
  ): ?string;

  /**
   * Checks whether a value is a safe, valid CSS color.
   *
   * @param string $value
   *   The value to check.
   * @param bool $allowGradients
   *   Whether CSS gradient functions are permitted.
   *
   * @return bool
   *   TRUE if valid.
   */
  public function isValid(
    string $value,
    bool $allowGradients = FALSE,
  ): bool;

}
