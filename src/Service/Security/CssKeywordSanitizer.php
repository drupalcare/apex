<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Allowlists a CSS keyword read from untrusted config.
 *
 * @see \Drupal\apex\Service\Security\CssKeywordSanitizerInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CssKeywordSanitizer implements CssKeywordSanitizerInterface {

  /**
   * {@inheritdoc}
   */
  public function sanitize(mixed $value, array $allowed, string $fallback): string {
    // Strict comparison is the whole guard: without it PHP's loose rules make
    // '0' match 0 and any leading-numeric string match a numeric keyword.
    return in_array($value, $allowed, TRUE) ? (string) $value : $fallback;
  }

}
