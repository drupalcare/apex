<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

use Drupal\Component\Utility\Color;

/**
 * Validates and sanitizes CSS color values.
 *
 * Combines hex, named, functional and gradient validation with checks against
 * CSS-injection patterns. The one color guard for the suite: any module
 * emitting a config/user color into CSS goes through this service.
 *
 * Hex validation delegates to core `Color::validateHex()`; APEX only adds the
 * 8-digit `#rrggbbaa` alpha form, which core does not validate.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CssColorSanitizer implements CssColorSanitizerInterface {

  /**
   * Maximum allowed length for a CSS color value.
   */
  private const MAX_LENGTH = 500;

  /**
   * CSS keyword colors that are always accepted.
   *
   * @var array<int, string>
   */
  private const KEYWORD_COLORS = [
    'transparent',
    'currentcolor',
    'inherit',
  ];

  /**
   * CSS system colors (case-insensitive match).
   *
   * @var array<int, string>
   */
  private const SYSTEM_COLORS = [
    'canvas',
    'canvastext',
    'linktext',
    'highlight',
    'highlighttext',
    'buttonface',
    'buttontext',
  ];

  /**
   * Allowed CSS color function prefixes.
   *
   * @var array<int, string>
   */
  private const COLOR_FUNCTIONS = [
    'rgb(',
    'rgba(',
    'hsl(',
    'hsla(',
    'color-mix(',
  ];

  /**
   * Gradient function prefixes (only when allowed).
   *
   * @var array<int, string>
   */
  private const GRADIENT_FUNCTIONS = [
    'linear-gradient(',
    'radial-gradient(',
    'conic-gradient(',
    'repeating-linear-gradient(',
    'repeating-radial-gradient(',
  ];

  /**
   * Dangerous patterns that indicate CSS injection.
   *
   * @var array<int, string>
   */
  private const DANGEROUS_PATTERNS = [
    '/url\s*\(/i',
    '/expression\s*\(/i',
    '/javascript\s*:/i',
    '/data\s*:/i',
    '/behavior\s*:/i',
    '/binding\s*:/i',
    '/-moz-binding/i',
    // Markup and quote characters: no legal color contains one, and the
    // semicolon/brace check does not stop a `</style>` element breakout.
    // The backslash too: CSS decodes escapes before it tokenizes, so
    // `\75rl(` is `url(` and would pass every pattern above. A color never
    // needs an escape, so rejecting it is simpler and safer than decoding.
    '/[<>"\'\\\\]/',
  ];

  /**
   * {@inheritdoc}
   */
  public function sanitize(
    string $value,
    bool $allowGradients = FALSE,
  ): ?string {
    // Strip control characters (0x00-0x1F, 0x7F).
    $value = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $value);

    // Strip CSS comments.
    $value = (string) preg_replace('/\/\*.*?\*\//s', '', $value);

    $value = trim($value);

    // Reject empty or whitespace-only values.
    if ($value === '') {
      return NULL;
    }

    // Reject values exceeding max length.
    if (strlen($value) > self::MAX_LENGTH) {
      return NULL;
    }

    // Block semicolons and braces (rule/declaration break-out).
    if (preg_match('/[;{}]/', $value)) {
      return NULL;
    }

    // Block dangerous injection patterns.
    foreach (self::DANGEROUS_PATTERNS as $pattern) {
      if (preg_match($pattern, $value)) {
        return NULL;
      }
    }

    // Validate against known color formats.
    if ($this->matchesColorFormat($value, $allowGradients)) {
      return $value;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isValid(
    string $value,
    bool $allowGradients = FALSE,
  ): bool {
    return $this->sanitize($value, $allowGradients) !== NULL;
  }

  /**
   * Checks if a value matches a known CSS color format.
   *
   * @param string $value
   *   The pre-sanitized value (trimmed, injection-free).
   * @param bool $allowGradients
   *   Whether gradient functions are permitted.
   *
   * @return bool
   *   TRUE if the value matches a known format.
   */
  private function matchesColorFormat(
    string $value,
    bool $allowGradients,
  ): bool {
    // Hex colors. Delegate 3/6-digit validation to core; APEX additionally
    // accepts the 8-digit #rrggbbaa alpha form core's Color rejects.
    if (str_starts_with($value, '#')
      && (Color::validateHex($value)
        || preg_match('/^#[0-9a-fA-F]{8}$/', $value))) {
      return TRUE;
    }

    $lower = strtolower($value);

    // CSS keyword colors and system colors (case-insensitive).
    if (in_array($lower, self::KEYWORD_COLORS, TRUE)
      || in_array($lower, self::SYSTEM_COLORS, TRUE)) {
      return TRUE;
    }

    // CSS color functions. A prefix match alone is not enough; the call must
    // also be closed.
    foreach (self::COLOR_FUNCTIONS as $fn) {
      if (str_starts_with($lower, $fn)) {
        return $this->isClosedFunctionCall($value);
      }
    }

    // Gradient functions (only when allowed).
    if ($allowGradients) {
      foreach (self::GRADIENT_FUNCTIONS as $fn) {
        if (str_starts_with($lower, $fn)) {
          return $this->isClosedFunctionCall($value);
        }
      }
    }

    return FALSE;
  }

  /**
   * Checks that a function-form value is closed with balanced parentheses.
   *
   * Legal values nest (`color-mix(in srgb, var(--a) 50%, var(--b))`), so the
   * depth must return to zero exactly at the final character, never go
   * negative, and never reach zero early (which rejects trailing content).
   * An unclosed call matters even in a generated .css file: the parser
   * swallows the rules that follow.
   *
   * @param string $value
   *   The trimmed value, already known to start with an allowed function.
   *
   * @return bool
   *   TRUE when every parenthesis is matched and the value ends the call.
   */
  private function isClosedFunctionCall(string $value): bool {
    if (!str_ends_with($value, ')')) {
      return FALSE;
    }

    $depth = 0;
    $length = strlen($value);

    for ($i = 0; $i < $length; $i++) {
      if ($value[$i] === '(') {
        $depth++;
      }
      elseif ($value[$i] === ')') {
        $depth--;

        if ($depth < 0) {
          return FALSE;
        }

        if ($depth === 0 && $i !== $length - 1) {
          return FALSE;
        }
      }
    }

    return $depth === 0;
  }

}
