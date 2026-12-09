<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Value object for scheme generation results.
 *
 * Carries the resolved 32x15 color scheme, template metadata, WCAG
 * correction warnings, and style-rule constraint warnings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class SchemeGenerationResult {

  /**
   * Constructs a SchemeGenerationResult.
   *
   * @param bool $success
   *   Whether generation succeeded.
   * @param array<string, array<string, string>> $scheme
   *   Resolved scheme: region_id => [field_id => hex_value].
   * @param array<string, mixed> $metadata
   *   Template identity: id, label, category, description.
   * @param array<int, string> $warnings
   *   Non-fatal warnings (WCAG corrections, etc.).
   * @param array<int, string> $errors
   *   Fatal errors preventing generation.
   * @param array<int, string> $constraintWarnings
   *   Style-rule violations reported by SchemeStyleRulesValidator.
   *   Empty when the scheme satisfies every rule.
   */
  public function __construct(
    public bool $success,
    public array $scheme,
    public array $metadata,
    public array $warnings,
    public array $errors,
    public array $constraintWarnings = [],
  ) {}

  /**
   * Creates a successful result.
   *
   * @param array<string, array<string, string>> $scheme
   *   The resolved color scheme.
   * @param array<string, mixed> $metadata
   *   Template identity metadata.
   * @param array<int, string> $warnings
   *   Non-fatal warnings.
   * @param array<int, string> $constraintWarnings
   *   Style-rule violations, or empty.
   *
   * @return self
   *   A successful result.
   */
  public static function success(
    array $scheme,
    array $metadata,
    array $warnings = [],
    array $constraintWarnings = [],
  ): self {
    return new self(
      TRUE,
      $scheme,
      $metadata,
      $warnings,
      [],
      $constraintWarnings,
    );
  }

  /**
   * Creates a failed result.
   *
   * @param array<int, string> $errors
   *   Fatal error messages.
   *
   * @return self
   *   A failed result.
   */
  public static function failure(array $errors): self {
    return new self(FALSE, [], [], [], $errors, []);
  }

}
