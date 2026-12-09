<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Color;

use Drupal\Component\Utility\Color;

/**
 * Default implementation of the APEX stored hex color contract.
 *
 * These two constants are the APEX stored-form patterns. Hex validity and
 * parsing elsewhere belong to core `Color`; alpha forms and the other stored
 * readers are named in `HexParsingDriftTest`.
 *
 * Validity and expansion delegate to core: `Color::validateHex()` decides what
 * a hex color is, `Color::normalizeHexLength()` how a shorthand grows. Core
 * has no notion of a stored form (it accepts four shapes), so the anchored
 * pattern is the thin APEX layer on top.
 *
 * @package Drupal\apex\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class HexColor implements HexColorInterface {

  /**
   * The APEX stored form: a leading '#' and exactly six hex digits.
   *
   * Anchored at both ends, so a gradient that merely contains a hex color
   * answers FALSE (unlike ::extractFirstHex()). The D modifier makes `$`
   * the true end: without it `$` also matches before a trailing newline, so
   * "#ff0000\n" was accepted.
   */
  private const STORED_PATTERN = '/^#[0-9a-fA-F]{6}$/D';

  /**
   * The same six digits, unanchored, for finding one inside a CSS value.
   */
  private const EMBEDDED_PATTERN = '/#[0-9a-fA-F]{6}/';

  /**
   * {@inheritdoc}
   */
  public function isStoredHex(mixed $value): bool {
    return is_string($value)
      && preg_match(self::STORED_PATTERN, $value) === 1;
  }

  /**
   * {@inheritdoc}
   */
  public function normalize(string $value): ?string {
    $value = trim($value);

    // Core owns hex validity.
    if ($value === '' || !Color::validateHex($value)) {
      return NULL;
    }

    return Color::normalizeHexLength($value);
  }

  /**
   * {@inheritdoc}
   */
  public function extractFirstHex(string $value, string $fallback): string {
    // A value already in the stored form is returned untouched.
    if ($this->isStoredHex($value)) {
      return $value;
    }

    if (preg_match(self::EMBEDDED_PATTERN, $value, $matches) === 1) {
      return $matches[0];
    }

    return $fallback;
  }

}
